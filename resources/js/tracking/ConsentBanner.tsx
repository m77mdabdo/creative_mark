import { useEffect, useState } from 'react'
import { ShieldCheck } from 'lucide-react'
import SmartLink from '@/components/SmartLink'
import { useSite } from '@/hooks/useSite'
import { config, needsConsent, setConsent } from './tracking'

export const OPEN_CONSENT = 'cm:open-consent'

/** Opens the banner again (footer "Cookie settings"). */
export function openConsent(): void {
  window.dispatchEvent(new Event(OPEN_CONSENT))
}

/**
 * Asks before any advertising tag loads (Marketing › Pixels and tags › Visitor consent). Shown only when tags are
 * configured and the visitor has not answered yet; the footer link opens it again. Both buttons carry equal weight.
 */
export default function ConsentBanner() {
  const { t } = useSite()
  const [open, setOpen] = useState(false)

  useEffect(() => {
    setOpen(needsConsent())
    const reopen = () => setOpen(!!config())
    window.addEventListener(OPEN_CONSENT, reopen)
    return () => window.removeEventListener(OPEN_CONSENT, reopen)
  }, [])

  if (!open) return null
  const choose = (choice: 'granted' | 'denied') => { setConsent(choice); setOpen(false) }

  return <div role="dialog" aria-modal="false" aria-labelledby="cm-consent-title" aria-describedby="cm-consent-body"
    className="fixed inset-x-3 bottom-3 z-[60] mx-auto max-w-3xl rounded-[var(--cm-radius)] border border-gold/35 bg-[#0B0B0C]/95 p-5 text-white shadow-[0_24px_60px_-20px_rgba(0,0,0,.8)] backdrop-blur-md animate-[cm-rise_.6s_var(--ease-out)_both] motion-reduce:animate-none md:bottom-6 md:p-6">
    <div className="flex flex-col gap-5 md:flex-row md:items-center">
      <div className="flex flex-1 gap-4">
        <span className="grid h-11 w-11 shrink-0 place-items-center rounded-full border border-gold/40 text-gold" aria-hidden><ShieldCheck size={20} strokeWidth={1.6} /></span>
        <div>
          <p id="cm-consent-title" className="font-display text-xl text-white">{t('consentTitle')}</p>
          <p id="cm-consent-body" className="mt-1.5 text-sm leading-relaxed text-white/70">
            {t('consentBody')} <SmartLink href="/privacy" className="text-gold underline-offset-4 hover:underline">{t('privacyLink')}</SmartLink>
          </p>
        </div>
      </div>
      <div className="flex shrink-0 gap-3">
        <button type="button" onClick={() => choose('denied')} className="btn btn-outline min-h-11 flex-1 md:flex-none">{t('consentDecline')}</button>
        <button type="button" onClick={() => choose('granted')} className="btn btn-gold min-h-11 flex-1 md:flex-none">{t('consentAccept')}</button>
      </div>
    </div>
  </div>
}
