/**
 * Advertising tags and conversion events (docs/media-buying/ARCHITECTURE.md).
 *
 * The IDs come from Marketing › Pixels and tags and reach the page as `window.cmTracking` (JSON written by
 * resources/views/app.blade.php). Nothing loads until the visitor accepts marketing cookies, unless the owner
 * switched consent off. Google gets Consent Mode v2 defaults ("denied") before any Google tag runs.
 *
 * Events:
 *   page view  → dataLayer cm_page_view · GA4 page_view · Meta PageView · TikTok page() · Snap PAGE_VIEW
 *   lead       → dataLayer generate_lead · GA4 generate_lead · Google Ads conversion · Meta Lead · TikTok SubmitForm · Snap SIGN_UP
 *   contact    → dataLayer contact · GA4 contact · Meta Contact · TikTok Contact
 * The lead's reference is the event ID, so browser and server (Conversions API) events are counted once.
 */

type Config = {
  gtm: string | null
  ga4: string | null
  googleAds: string | null
  googleAdsLeadLabel: string | null
  meta: string | null
  tiktok: string | null
  snap: string | null
  consentRequired: boolean
}

type Consent = 'granted' | 'denied'
type Fn = (...args: unknown[]) => void
type Queue = Fn & { queue?: unknown[]; callMethod?: Fn; push?: Fn; loaded?: boolean; version?: string; handleRequest?: Fn }
type TikTok = unknown[] & Record<string, unknown> & { page: Fn; track: Fn; load: Fn; grantConsent?: Fn }

declare global {
  interface Window {
    cmTracking?: Config
    dataLayer?: unknown[]
    gtag?: Fn
    fbq?: Queue
    _fbq?: Queue
    ttq?: TikTok
    TiktokAnalyticsObject?: string
    snaptr?: Queue
  }
}

export const CONSENT_COOKIE = 'cm_consent'
const CONSENT_EVENT = 'cm:consent'
const LEADS_SENT = 'cm-leads-sent'
const PENDING_LEAD = 'cm-pending-lead'

let started = false
let lastPath = ''

export function config(): Config | null {
  return typeof window === 'undefined' ? null : window.cmTracking ?? null
}

/** The visitor's stored choice, or null when they have not answered yet. */
export function consent(): Consent | null {
  const match = document.cookie.match(/(?:^|;\s*)cm_consent=(granted|denied)/)
  return match ? match[1] as Consent : null
}

/** True when the banner has to ask (tags are configured, consent is required and there is no answer yet). */
export function needsConsent(): boolean {
  const c = config()
  return !!c && c.consentRequired && consent() === null
}

export function setConsent(choice: Consent): void {
  const secure = location.protocol === 'https:' ? '; Secure' : ''
  document.cookie = `${CONSENT_COOKIE}=${choice}; Max-Age=${60 * 60 * 24 * 180}; Path=/; SameSite=Lax${secure}`
  window.dispatchEvent(new CustomEvent(CONSENT_EVENT, { detail: choice }))
  if (choice === 'granted') start()
  else {
    gtagConsent('denied')
    // Ad tags already running keep their own listeners (Meta and TikTok follow page changes on their own), so a
    // withdrawal reloads the page once: the fresh page loads no tag at all.
    if (started) location.reload()
  }
}

function allowed(): boolean {
  const c = config()
  return !!c && (!c.consentRequired || consent() === 'granted')
}

function script(src: string): void {
  const s = document.createElement('script')
  s.async = true
  s.src = src
  document.head.appendChild(s)
}

function dataLayerPush(data: Record<string, unknown>): void {
  window.dataLayer = window.dataLayer || []
  window.dataLayer.push(data)
}

function gtagConsent(state: Consent): void {
  window.gtag?.('consent', 'update', { ad_storage: state, ad_user_data: state, ad_personalization: state, analytics_storage: state })
}

function loadGoogle(c: Config): void {
  window.dataLayer = window.dataLayer || []
  // Consent Mode v2: defaults first, then the visitor's choice (which is "granted" when we get here).
  window.gtag = function gtag() { window.dataLayer!.push(arguments) } as Fn
  window.gtag('consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied', wait_for_update: 500 })
  gtagConsent('granted')
  if (c.gtm) {
    dataLayerPush({ 'gtm.start': Date.now(), event: 'gtm.js' })
    script(`https://www.googletagmanager.com/gtm.js?id=${encodeURIComponent(c.gtm)}`)
  }
  const direct = c.ga4 || c.googleAds
  if (direct) {
    script(`https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(direct)}`)
    window.gtag('js', new Date())
    if (c.ga4) window.gtag('config', c.ga4, { send_page_view: false })
    if (c.googleAds) window.gtag('config', c.googleAds)
  }
}

function loadMeta(id: string): void {
  if (window.fbq) return
  const n: Queue = function (...args: unknown[]) {
    if (n.callMethod) n.callMethod(...args)
    else n.queue!.push(args)
  } as Queue
  n.push = n
  n.loaded = true
  n.version = '2.0'
  n.queue = []
  window.fbq = n
  window._fbq = n
  script('https://connect.facebook.net/en_US/fbevents.js')
  n('init', id)
}

function loadTikTok(id: string): void {
  if (window.ttq) return
  window.TiktokAnalyticsObject = 'ttq'
  const ttq = [] as unknown as TikTok
  const methods = ['page', 'track', 'identify', 'instances', 'debug', 'on', 'off', 'once', 'ready', 'alias', 'group', 'enableCookie', 'disableCookie', 'holdConsent', 'revokeConsent', 'grantConsent']
  const defer = (target: Record<string, unknown>, method: string) => {
    target[method] = (...args: unknown[]) => { (target as unknown as unknown[]).push([method, ...args]) }
  }
  methods.forEach(m => defer(ttq, m))
  ttq.instance = (name: unknown) => {
    const inst = ((ttq._i as Record<string, unknown[]>)[String(name)] || []) as unknown as Record<string, unknown>
    methods.forEach(m => defer(inst, m))
    return inst
  }
  ttq.load = (...args: unknown[]) => {
    const sdk = String(args[0])
    const url = 'https://analytics.tiktok.com/i18n/pixel/events.js'
    ttq._i = ttq._i || {}
    ;(ttq._i as Record<string, unknown>)[sdk] = Object.assign([], { _u: url })
    ttq._t = ttq._t || {}
    ;(ttq._t as Record<string, number>)[sdk] = Date.now()
    ttq._o = ttq._o || {}
    ;(ttq._o as Record<string, unknown>)[sdk] = {}
    script(`${url}?sdkid=${encodeURIComponent(sdk)}&lib=ttq`)
  }
  window.ttq = ttq
  ttq.load(id)
}

function loadSnap(id: string): void {
  if (window.snaptr) return
  const a: Queue = function (...args: unknown[]) {
    if (a.handleRequest) a.handleRequest(...args)
    else a.queue!.push(args)
  } as Queue
  a.queue = []
  window.snaptr = a
  script('https://sc-static.net/scevent.min.js')
  a('init', id, {})
}

/** Loads the configured tags once consent allows it, then reports the current page. */
export function start(): void {
  const c = config()
  if (started || !c || !allowed()) return
  started = true
  if (c.gtm || c.ga4 || c.googleAds) loadGoogle(c)
  if (c.meta) loadMeta(c.meta)
  if (c.tiktok) loadTikTok(c.tiktok)
  if (c.snap) loadSnap(c.snap)
  lastPath = ''
  pageView()
  document.addEventListener('click', onContactClick, { capture: true })
  // A lead sent before the visitor answered the banner is reported once they accept.
  try {
    const pending = JSON.parse(sessionStorage.getItem(PENDING_LEAD) || 'null') as { id: string; source: 'booking' | 'landing' } | null
    sessionStorage.removeItem(PENDING_LEAD)
    if (pending?.id) lead(pending.id, pending.source)
  } catch { /* storage blocked */ }
}

/** Reports a page view (called on the first load and after every Inertia navigation). */
export function pageView(): void {
  const c = config()
  if (!started || !c) return
  const path = location.pathname + location.search
  if (path === lastPath) return
  lastPath = path
  dataLayerPush({ event: 'cm_page_view', page_location: location.href, page_title: document.title })
  if (c.ga4) window.gtag?.('event', 'page_view', { page_location: location.href, page_title: document.title, send_to: c.ga4 })
  window.fbq?.('track', 'PageView')
  window.ttq?.page()
  window.snaptr?.('track', 'PAGE_VIEW')
}

/**
 * A lead was created (booking or landing-page form). `id` is the lead's reference: each one is reported once
 * per browser, even if the thank-you page is reloaded.
 */
export function lead(id: string, source: 'booking' | 'landing', extra: Record<string, string> = {}): void {
  const c = config()
  if (!c || !id) return
  if (!started) start()
  if (!started) {
    if (needsConsent()) try { sessionStorage.setItem(PENDING_LEAD, JSON.stringify({ id, source })) } catch { /* storage blocked */ }
    return
  }
  let sent: string[] = []
  try { sent = JSON.parse(localStorage.getItem(LEADS_SENT) || '[]') } catch { /* storage blocked */ }
  if (sent.includes(id)) return
  try { localStorage.setItem(LEADS_SENT, JSON.stringify([...sent, id].slice(-20))) } catch { /* storage blocked */ }

  dataLayerPush({ event: 'generate_lead', lead_id: id, lead_source: source, ...extra })
  if (c.ga4) window.gtag?.('event', 'generate_lead', { lead_source: source, transaction_id: id, send_to: c.ga4, ...extra })
  if (c.googleAds && c.googleAdsLeadLabel) window.gtag?.('event', 'conversion', { send_to: `${c.googleAds}/${c.googleAdsLeadLabel}`, transaction_id: id })
  window.fbq?.('track', 'Lead', { content_category: source, ...extra }, { eventID: id })
  window.ttq?.track('SubmitForm', { content_type: source }, { event_id: id })
  window.snaptr?.('track', 'SIGN_UP', { sign_up_method: source, client_dedup_id: id })
}

/** The visitor chose to call, email or message on WhatsApp. */
export function contact(channel: 'whatsapp' | 'phone' | 'email'): void {
  const c = config()
  if (!started || !c) return
  dataLayerPush({ event: 'contact', contact_channel: channel })
  if (c.ga4) window.gtag?.('event', 'contact', { contact_channel: channel, send_to: c.ga4 })
  window.fbq?.('track', 'Contact', { content_category: channel })
  window.ttq?.track('Contact', { content_type: channel })
}

function onContactClick(e: MouseEvent): void {
  const link = (e.target as Element | null)?.closest?.('a[href]') as HTMLAnchorElement | null
  if (!link) return
  const href = link.getAttribute('href') || ''
  if (href.startsWith('tel:')) contact('phone')
  else if (href.startsWith('mailto:')) contact('email')
  else if (/^https:\/\/(wa\.me|api\.whatsapp\.com)\//.test(href)) contact('whatsapp')
}

export const CONSENT_CHANGED = CONSENT_EVENT
