import { useEffect, useId, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { Head, useForm } from '@inertiajs/react'
import { ArrowDown, Check, Minus, Phone, Plus, ShieldCheck } from 'lucide-react'
import Icon from '@/components/Icon'
import Logo from '@/components/Logo'
import Media from '@/components/Media'
import SmartLink from '@/components/SmartLink'
import WhatsAppGlyph from '@/components/WhatsAppGlyph'
import { useSite } from '@/hooks/useSite'
import type { UiKey } from '@/i18n/uiStrings'
import { useMotion } from '@/motion/useMotion'
import ConsentBanner, { openConsent } from '@/tracking/ConsentBanner'
import { lead } from '@/tracking/tracking'
import type { MediaItem } from '@/types'

type Field = 'email' | 'company' | 'country' | 'message'
type Block =
  | { type: 'hero'; data: { eyebrow: string; headline: string; subheadline: string; media: string; points: string[] } }
  | { type: 'benefits'; data: { title: string; intro: string; items: { icon: string; title: string; text: string }[] } }
  | { type: 'steps'; data: { title: string; items: { title: string; text: string }[] } }
  | { type: 'imageText'; data: { title: string; text: string; media: string; imageSide: 'start' | 'end' } }
  | { type: 'figures'; data: { title: string; items: { value: string; label: string }[] } }
  | { type: 'faq'; data: { title: string; items: { question: string; answer: string }[] } }
  | { type: 'cta'; data: { title: string; text: string; button: string } }

type Props = {
  page: {
    slug: string; title: string; description: string | null; blocks: Block[]; showWhatsapp: boolean
    form: { fields: Field[]; required: Field[]; title: string; submit: string; thanksTitle: string; thanksBody: string }
  }
  draft: boolean
  countries: { code: string; name: string }[]
  formToken: string
  submitted: { reference: string; countLead: boolean } | null
  media: Record<string, MediaItem>
}

type FormData = { name: string; phone: string; email: string; company: string; country: string; message: string; consent: boolean; form_token: string; website: string }

const FORM_ID = 'lead-form'

function scrollToForm() {
  const el = document.getElementById(FORM_ID)
  el?.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' })
  window.setTimeout(() => (el?.querySelector('input:not([type=hidden])') as HTMLInputElement | null)?.focus({ preventScroll: true }), 500)
}

function errorText(field: string, raw: string, t: (k: UiKey) => string): string {
  if (raw === 'too_many') return t('errTooMany')
  if (raw === 'expired') return t('errExpired')
  if (raw === 'no_html') return t('errNoHtml')
  if (field === 'consent') return t('errConsent')
  if (field === 'email') return t('errEmail')
  if (field === 'phone') return t('errPhone')
  if (/required/i.test(raw)) return t('errRequired')
  return t('errGeneric')
}

/** The lead form: name and phone always, the extra fields the page chose, consent, honeypot and time token. */
function LeadForm({ page, countries, formToken, submitted }: Pick<Props, 'page' | 'countries' | 'formToken' | 'submitted'>) {
  const { t, href } = useSite()
  const uid = useId()
  const form = useForm<FormData>({ name: '', phone: '', email: '', company: '', country: '', message: '', consent: false, form_token: formToken, website: '' })
  const d = form.data
  const has = (f: Field) => page.form.fields.includes(f)
  const req = (f: Field) => page.form.required.includes(f)
  const label = 'mb-2 block text-sm font-medium text-white/85'
  const input = 'block w-full rounded-[var(--cm-radius)] border border-white/15 bg-black/50 px-4 py-3.5 text-white placeholder:text-white/30 transition focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold aria-[invalid=true]:border-red-400'
  const errors = form.errors as Record<string, string>
  const err = (f: string) => errors[f] ? errorText(f, errors[f], t) : undefined
  const a11y = (f: string) => ({ id: `${uid}-${f}`, 'aria-invalid': !!errors[f], 'aria-describedby': errors[f] ? `${uid}-${f}-err` : undefined })
  const Err = ({ f }: { f: string }) => err(f) ? <p id={`${uid}-${f}-err`} className="mt-1.5 text-sm text-red-300">{err(f)}</p> : null
  const star = <span className="text-gold" aria-hidden> *</span>

  const submit = (e: FormEvent) => {
    e.preventDefault()
    form.post(href(`/lp/${page.slug}`), { preserveScroll: true, onSuccess: () => form.reset() })
  }

  if (submitted) {
    return <div role="status" className="py-6 text-center">
      <div className="mx-auto mb-6 grid h-16 w-16 place-items-center rounded-full bg-gold text-ink shadow-[0_0_0_10px_rgba(235,189,108,.12)]" aria-hidden><Check size={30} strokeWidth={2.5} /></div>
      <p className="font-display text-3xl text-white">{page.form.thanksTitle || t('lpThanksTitle')}</p>
      <p className="mx-auto mt-3 max-w-sm text-white/70">{page.form.thanksBody || t('lpThanksBody')}</p>
      <p className="mt-6 text-xs uppercase tracking-[.2em] text-white/45">{t('yourReference')}</p>
      <p dir="ltr" className="mt-1 font-mono text-xl tracking-[.16em] text-gold">{submitted.reference}</p>
    </div>
  }

  return <form onSubmit={submit} noValidate className="space-y-4">
    <div aria-hidden="true" className="absolute -start-[9999px] h-px w-px overflow-hidden">
      <label>Website<input type="text" name="website" tabIndex={-1} autoComplete="off" value={d.website} onChange={e => form.setData('website', e.target.value)} /></label>
    </div>
    {errors.form && <p role="alert" className="rounded-[var(--cm-radius)] border border-red-400/40 bg-red-500/10 p-3 text-sm text-red-200">{err('form')}</p>}
    {errors.form_token && <p role="alert" className="rounded-[var(--cm-radius)] border border-red-400/40 bg-red-500/10 p-3 text-sm text-red-200">{err('form_token')}</p>}

    <div>
      <label htmlFor={`${uid}-name`} className={label}>{t('fName')}{star}</label>
      <input {...a11y('name')} type="text" autoComplete="name" required maxLength={120} className={input} value={d.name} onChange={e => form.setData('name', e.target.value)} />
      <Err f="name" />
    </div>
    <div>
      <label htmlFor={`${uid}-phone`} className={label}>{t('fPhone')}{star}</label>
      <input {...a11y('phone')} type="tel" dir="ltr" inputMode="tel" autoComplete="tel" required maxLength={24} placeholder="+966 5X XXX XXXX" className={`${input} text-start`} value={d.phone} onChange={e => form.setData('phone', e.target.value)} />
      <Err f="phone" />
    </div>
    {has('email') && <div>
      <label htmlFor={`${uid}-email`} className={label}>{t('fEmail')}{req('email') && star}</label>
      <input {...a11y('email')} type="email" dir="ltr" autoComplete="email" maxLength={190} required={req('email')} className={`${input} text-start`} value={d.email} onChange={e => form.setData('email', e.target.value)} />
      <Err f="email" />
    </div>}
    {has('company') && <div>
      <label htmlFor={`${uid}-company`} className={label}>{t('fCompany')}{req('company') && star}</label>
      <input {...a11y('company')} type="text" autoComplete="organization" maxLength={160} required={req('company')} className={input} value={d.company} onChange={e => form.setData('company', e.target.value)} />
      <Err f="company" />
    </div>}
    {has('country') && <div>
      <label htmlFor={`${uid}-country`} className={label}>{t('fCountry')}{req('country') && star}</label>
      <select {...a11y('country')} required={req('country')} className={input} value={d.country} onChange={e => form.setData('country', e.target.value)}>
        <option value="" />
        {countries.map(c => <option key={c.code} value={c.code}>{c.name}</option>)}
        <option value="xx">{t('otherCountry')}</option>
      </select>
      <Err f="country" />
    </div>}
    {has('message') && <div>
      <label htmlFor={`${uid}-message`} className={label}>{t('fMessage')}{req('message') && star}</label>
      <textarea {...a11y('message')} rows={3} maxLength={2000} required={req('message')} className={input} value={d.message} onChange={e => form.setData('message', e.target.value)} />
      <Err f="message" />
    </div>}
    <label className="flex cursor-pointer gap-3 text-sm leading-relaxed text-white/70">
      <input {...a11y('consent')} type="checkbox" className="mt-1 h-5 w-5 shrink-0 accent-[var(--cm-gold)]" checked={d.consent} onChange={e => form.setData('consent', e.target.checked)} />
      <span>{t('consentText')}</span>
    </label>
    <Err f="consent" />
    <button type="submit" disabled={form.processing} className="btn btn-gold w-full justify-center disabled:opacity-60">
      {form.processing ? t('sending') : (page.form.submit || t('lpSubmit'))}
    </button>
    <p className="flex items-center justify-center gap-2 text-xs text-white/45"><ShieldCheck size={14} aria-hidden className="text-gold" />Creative Mark</p>
  </form>
}

function Heading({ children, eyebrow }: { children: ReactNode; eyebrow?: string }) {
  return <div className="mb-12 max-w-3xl" data-motion="fade-up">
    {eyebrow && <p className="eyebrow mb-4">{eyebrow}</p>}
    <h2 className="font-display t-display-m text-white">{children}</h2>
  </div>
}

function Faq({ items }: { items: { question: string; answer: string }[] }) {
  const [open, setOpen] = useState<number | null>(0)
  const uid = useId()
  return <div className="space-y-3">
    {items.map((item, i) => {
      const on = open === i
      return <div key={i} className={`rounded-[6px] border transition-colors ${on ? 'border-gold/60 bg-white/[.03]' : 'border-white/12 hover:border-gold/40'}`}>
        <h3>
          <button type="button" id={`${uid}-q${i}`} aria-expanded={on} aria-controls={`${uid}-a${i}`} onClick={() => setOpen(on ? null : i)}
            className="flex min-h-16 w-full items-center justify-between gap-6 px-6 py-5 text-start text-lg font-medium text-white">
            <span>{item.question}</span>
            <span className={`grid h-9 w-9 shrink-0 place-items-center rounded-full border transition ${on ? 'border-gold bg-gold text-ink' : 'border-white/25'}`} aria-hidden>{on ? <Minus size={14} /> : <Plus size={14} />}</span>
          </button>
        </h3>
        <div id={`${uid}-a${i}`} role="region" aria-labelledby={`${uid}-q${i}`} hidden={!on} className="px-6 pb-6"><p className="leading-relaxed text-white/70 whitespace-pre-line">{item.answer}</p></div>
      </div>
    })}
  </div>
}

/**
 * Campaign landing page (Marketing › Landing pages). A focused page: logo and contact bar, a hero with the lead
 * form beside it (below it on phones), then the blocks the media buyer chose. Every call to action scrolls to
 * the form. No site menu, so the visitor's only next step is to get in touch.
 */
export default function LandingPage(props: Props) {
  const { page, draft, countries, formToken, submitted, media } = props
  const { t, site, locale } = useSite()
  const scope = useRef<HTMLDivElement>(null)
  useMotion(scope, `landing-${page.slug}-${locale.code}`)
  const whatsapp = (site.whatsapp ?? '').replace(/\D/g, '')
  const phone = site.phone || site.whatsapp
  const waHref = whatsapp ? `https://wa.me/${whatsapp}?text=${encodeURIComponent(t('whatsappGreeting'))}` : null

  // Conversion for the ad platforms, once per lead (the reference is the event ID).
  useEffect(() => {
    if (submitted?.countLead) lead(submitted.reference, 'landing')
  }, [submitted?.reference, submitted?.countLead])

  const hero = page.blocks.find(b => b.type === 'hero') as Extract<Block, { type: 'hero' }> | undefined
  const rest = page.blocks.filter(b => b !== hero)
  const formCard = <div id={FORM_ID} className="scroll-mt-24 rounded-[var(--cm-radius)] border border-gold/35 bg-[#0B0B0C]/90 p-6 shadow-[0_40px_80px_-30px_rgba(0,0,0,.9)] backdrop-blur-md md:p-8">
    {!submitted && <p className="mb-6 font-display text-2xl text-white">{page.form.title || t('lpSubmit')}</p>}
    <LeadForm page={page} countries={countries} formToken={formToken} submitted={submitted} />
  </div>

  return <div ref={scope} className="min-h-screen bg-ink text-white">
    <Head>
      <title>{page.title}</title>
      {page.description && <meta name="description" content={page.description} />}
      <meta property="og:title" content={page.title} />
      {page.description && <meta property="og:description" content={page.description} />}
      <meta name="robots" content="noindex, nofollow" />
    </Head>
    {draft && <div className="sticky top-0 z-[70] bg-gold px-4 py-2 text-center text-sm font-semibold text-ink">{t('previewBanner')}</div>}

    <header className="absolute inset-x-0 top-0 z-40">
      <div className="wrap flex h-20 items-center justify-between gap-4">
        <Logo className="h-10 md:h-12" />
        <div className="flex items-center gap-2">
          {phone && <a href={`tel:${phone.replace(/[^\d+]/g, '')}`} className="hidden min-h-11 items-center gap-2 rounded-full border border-white/20 px-4 text-sm text-white/85 transition hover:border-gold hover:text-gold sm:inline-flex"><Phone size={15} aria-hidden /><span dir="ltr">{phone}</span></a>}
          <button type="button" onClick={scrollToForm} className="btn btn-gold min-h-11 px-5 text-sm">{page.form.submit || t('lpSubmit')}</button>
        </div>
      </div>
    </header>

    <main>
      <section className="th-dark relative isolate overflow-hidden">
        {hero?.data.media && <Media media={media[hero.data.media]} eager sizes="100vw" className="absolute inset-0 -z-20 h-full w-full object-cover opacity-45" data-motion="zoom" />}
        <div className="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_top,rgba(0,0,0,.2),rgba(0,0,0,.85)_70%),linear-gradient(to_bottom,rgba(0,0,0,.55),#0B0B0C)]" aria-hidden />
        <div className="wrap grid min-h-[100svh] items-center gap-12 pb-16 pt-32 lg:grid-cols-[1.15fr_.85fr] lg:gap-16">
          <div>
            {hero?.data.eyebrow && <p className="eyebrow mb-5" data-motion="fade-up">{hero.data.eyebrow}</p>}
            <h1 className="font-display t-display-l text-white" data-motion="reveal-mask">{hero?.data.headline || page.title}</h1>
            <div aria-hidden className="gold-rule mt-8 w-24" data-motion="line" />
            {hero?.data.subheadline && <p className="t-body-l mt-8 max-w-xl text-white/75" data-motion="fade-up">{hero.data.subheadline}</p>}
            {!!hero?.data.points.length && <ul className="mt-8 grid gap-3 sm:grid-cols-2" data-motion="stagger">
              {hero.data.points.map((p, i) => <li key={i} className="flex items-start gap-3 text-white/85"><span className="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full bg-gold/15 text-gold" aria-hidden><Check size={14} strokeWidth={2.5} /></span>{p}</li>)}
            </ul>}
            {waHref && page.showWhatsapp && <a href={waHref} target="_blank" rel="noopener noreferrer" className="mt-10 inline-flex min-h-11 items-center gap-2 text-sm text-white/80 transition hover:text-gold"><WhatsAppGlyph className="h-5 w-5 text-[#25D366]" />{t('lpWhatsapp')}</a>}
          </div>
          <div data-motion="fade-up">{formCard}</div>
        </div>
        <button type="button" onClick={scrollToForm} aria-label={page.form.submit || t('lpSubmit')} className="absolute bottom-6 start-1/2 hidden -translate-x-1/2 text-white/50 transition hover:text-gold rtl:translate-x-1/2 lg:block"><ArrowDown size={22} className="animate-bounce motion-reduce:animate-none" aria-hidden /></button>
      </section>

      {rest.map((block, i) => {
        const tone = i % 2 === 0 ? 'bg-[#0F0F10]' : 'bg-ink'
        switch (block.type) {
          case 'benefits': return <section key={i} className={`${tone} py-24 md:py-32`}>
            <div className="wrap">
              {block.data.title && <Heading>{block.data.title}</Heading>}
              {block.data.intro && <p className="t-body-l -mt-6 mb-12 max-w-2xl text-white/70" data-motion="fade-up">{block.data.intro}</p>}
              <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-motion="stagger">
                {block.data.items.map((item, j) => <div key={j} className="group rounded-[var(--cm-radius)] border border-white/10 bg-white/[.02] p-7 transition duration-500 hover:-translate-y-1 hover:border-gold/50 motion-reduce:transition-none motion-reduce:hover:translate-y-0">
                  <span className="grid h-12 w-12 place-items-center rounded-full border border-gold/40 text-gold transition group-hover:bg-gold group-hover:text-ink"><Icon name={item.icon} size={20} /></span>
                  <h3 className="mt-6 font-display text-2xl text-white">{item.title}</h3>
                  {item.text && <p className="mt-3 leading-relaxed text-white/65">{item.text}</p>}
                </div>)}
              </div>
            </div>
          </section>
          case 'steps': return <section key={i} className={`${tone} py-24 md:py-32`}>
            <div className="wrap">
              {block.data.title && <Heading>{block.data.title}</Heading>}
              <ol className="grid gap-4 md:grid-cols-2 lg:grid-cols-4" data-motion="stagger">
                {block.data.items.map((s, j) => <li key={j} className="relative rounded-[var(--cm-radius)] border border-white/10 p-7">
                  <span className="font-display text-5xl text-gold/80">{String(j + 1).padStart(2, '0')}</span>
                  <h3 className="mt-4 text-lg font-semibold text-white">{s.title}</h3>
                  {s.text && <p className="mt-2 text-sm leading-relaxed text-white/65">{s.text}</p>}
                </li>)}
              </ol>
            </div>
          </section>
          case 'imageText': return <section key={i} className={`${tone} overflow-hidden py-24 md:py-32`}>
            <div className={`wrap grid items-center gap-12 lg:grid-cols-2 lg:gap-20 ${block.data.imageSide === 'end' ? 'lg:[&>*:first-child]:order-2' : ''}`}>
              <div className="relative aspect-[4/5] overflow-hidden rounded-[var(--cm-radius)] sm:aspect-[4/3]">
                <Media media={media[block.data.media]} sizes="(min-width: 1024px) 50vw, 100vw" className="h-full w-full scale-110 object-cover" data-parallax="8" />
              </div>
              <div data-motion="fade-up">
                {block.data.title && <h2 className="font-display t-display-m text-white">{block.data.title}</h2>}
                {block.data.text && <p className="t-body-l mt-6 whitespace-pre-line text-white/70">{block.data.text}</p>}
                <button type="button" onClick={scrollToForm} className="btn btn-outline mt-10">{page.form.submit || t('lpSubmit')}</button>
              </div>
            </div>
          </section>
          case 'figures': return <section key={i} className={`${tone} border-y border-white/[.06] py-20`}>
            <div className="wrap">
              {block.data.title && <Heading>{block.data.title}</Heading>}
              <dl className="grid gap-8 sm:grid-cols-2 lg:grid-cols-4" data-motion="stagger">
                {block.data.items.map((f, j) => <div key={j} className="flex flex-col border-s border-gold/40 ps-6"><dt className="text-sm text-white/60">{f.label}</dt><dd className="order-first font-display text-5xl text-gold" dir="ltr">{f.value}</dd></div>)}
              </dl>
            </div>
          </section>
          case 'faq': return <section key={i} className={`${tone} py-24 md:py-32`}>
            <div className="wrap grid gap-12 lg:grid-cols-[1fr_1.6fr]">
              <div>{block.data.title && <Heading>{block.data.title}</Heading>}</div>
              <Faq items={block.data.items} />
            </div>
          </section>
          case 'cta': return <section key={i} className="relative overflow-hidden bg-ink py-24 md:py-32">
            <div aria-hidden className="absolute inset-0 bg-[radial-gradient(ellipse_at_center,rgba(235,189,108,.16),transparent_65%)]" />
            <div className="wrap relative text-center" data-motion="fade-up">
              <h2 className="font-display t-display-l mx-auto max-w-3xl text-white">{block.data.title}</h2>
              {block.data.text && <p className="t-body-l mx-auto mt-6 max-w-xl text-white/70">{block.data.text}</p>}
              <div className="mt-10 flex flex-wrap justify-center gap-3">
                <button type="button" onClick={scrollToForm} className="btn btn-gold">{block.data.button || page.form.submit || t('lpSubmit')}</button>
                {waHref && page.showWhatsapp && <a href={waHref} target="_blank" rel="noopener noreferrer" className="btn btn-outline"><WhatsAppGlyph className="h-5 w-5" />{t('lpWhatsapp')}</a>}
              </div>
            </div>
          </section>
          default: return null
        }
      })}
    </main>

    <footer className="border-t border-white/[.06] bg-[#070707] py-10 text-xs text-white/45">
      <div className="wrap flex flex-wrap items-center justify-between gap-4">
        <p>© {new Date().getFullYear()} Creative Mark. {t('rights')}</p>
        <nav className="flex flex-wrap gap-x-6" aria-label={t('privacyLink')}>
          <SmartLink href="/privacy" className="inline-flex min-h-11 items-center hover:text-gold">{t('privacyLink')}</SmartLink>
          <SmartLink href="/terms" className="inline-flex min-h-11 items-center hover:text-gold">{t('termsLink')}</SmartLink>
          {typeof window !== 'undefined' && window.cmTracking && <button type="button" onClick={openConsent} className="inline-flex min-h-11 items-center hover:text-gold">{t('cookieSettings')}</button>}
        </nav>
      </div>
    </footer>

    {waHref && page.showWhatsapp && <a href={waHref} target="_blank" rel="noopener noreferrer" aria-label={t('whatsappLabel')}
      className="fixed bottom-5 end-5 z-50 grid h-14 w-14 place-items-center rounded-full bg-[#25D366] text-white shadow-[0_12px_32px_-8px_rgba(37,211,102,.65)] ring-2 ring-gold/70 transition hover:scale-105 motion-reduce:transition-none md:hidden">
      <WhatsAppGlyph className="h-7 w-7" />
    </a>}
    <ConsentBanner />
  </div>
}
