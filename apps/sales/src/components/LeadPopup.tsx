import { useEffect, useId, useRef, useState } from 'react'
import { looksLikeMobile, maskPhone } from '../lib/phone'
import { track } from '../lib/track'
import { PASSTHROUGH_PARAMS } from '../lib/checkout'
import { Star } from './Art'

export interface PopupData {
  enabled: string
  title: string
  text?: string
  cta: string
  consent_text: string
  success_title: string
  success_text?: string
  download_label: string
}

type Errors = Partial<Record<'name' | 'phone' | 'consent' | 'form', string>>

/** Brinde em troca do WhatsApp: depois do envio, o PDF é liberado para download na hora. */
export default function LeadPopup({ data, onClose }: { data: PopupData; onClose: () => void }) {
  const ref = useRef<HTMLDialogElement>(null)
  const id = useId()
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [consent, setConsent] = useState(false)
  const [website, setWebsite] = useState('') // honeypot
  const [errors, setErrors] = useState<Errors>({})
  const [state, setState] = useState<'form' | 'sending' | 'done'>('form')
  const [downloadUrl, setDownloadUrl] = useState('')

  useEffect(() => {
    const d = ref.current
    if (d && !d.open) d.showModal()
  }, [])

  const close = () => ref.current?.close()

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    const errs: Errors = {}
    if (name.trim().length < 2) errs.name = 'Informe seu nome.'
    if (!looksLikeMobile(phone)) errs.phone = 'Informe um celular com DDD, ex.: (11) 98765-4321.'
    if (!consent) errs.consent = 'Marque a caixa para autorizar o contato pelo WhatsApp.'
    setErrors(errs)
    if (Object.keys(errs).length) return

    setState('sending')
    const params = new URLSearchParams(window.location.search)
    const utm = Object.fromEntries(PASSTHROUGH_PARAMS.filter((k) => k.startsWith('utm_') && params.get(k)).map((k) => [k, params.get(k)]))
    try {
      const res = await fetch('/api/public/leads', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ name: name.trim(), phone, consent, website, ...utm }),
      })
      const body = (await res.json().catch(() => ({}))) as { download_url?: string; error?: { message?: string; fields?: Errors } }
      if (res.ok) {
        track('Lead', { content_name: 'popup_brinde' })
        setDownloadUrl(body.download_url ?? '')
        setState('done')
        return
      }
      setErrors(body.error?.fields ?? { form: body.error?.message ?? 'Não foi possível enviar. Tente de novo.' })
    } catch {
      setErrors({ form: 'Sem conexão. Confira a internet e tente de novo.' })
    }
    setState('form')
  }

  const err = (k: keyof Errors) => errors[k] && <p id={`${id}-${k}-err`} className="mt-1 text-sm font-bold text-berry" role="alert">{errors[k]}</p>
  const input = 'mt-1 w-full rounded-xl border-2 border-kraft bg-snow px-3.5 py-3 text-base outline-none focus:border-pine'

  return (
    <dialog ref={ref} className="day-sheet" aria-labelledby={`${id}-title`} onClose={onClose} onClick={(e) => { if (e.target === e.currentTarget) close() }}>
      {/* foco inicial no painel: leitores de tela começam pelo título, sem abrir o teclado do celular */}
      <div autoFocus tabIndex={-1} className="sheet rounded-b-none pb-[max(1.25rem,env(safe-area-inset-bottom))] outline-none sm:rounded-b-[18px]">
        <button type="button" onClick={close} className="absolute right-3 top-3 rounded-full p-2 text-ink-soft hover:bg-paper-2" aria-label="Fechar">
          <svg viewBox="0 0 20 20" className="h-5 w-5" aria-hidden="true"><path d="M5 5l10 10M15 5 5 15" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" /></svg>
        </button>

        {state === 'done' ? (
          <div className="py-4 text-center" role="status">
            <Star className="mx-auto h-14 w-14" />
            <h2 id={`${id}-title`} className="mt-3 text-[2.2rem] text-pine">{data.success_title}</h2>
            {data.success_text && <p className="mt-2 text-ink-soft">{data.success_text}</p>}
            {downloadUrl && (
              <a href={downloadUrl} download className="btn-cta mt-5">
                {data.download_label}
                <svg viewBox="0 0 20 20" className="h-5 w-5" aria-hidden="true"><path d="M10 3v10m-4-4 4 4 4-4M4 16h12" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" /></svg>
              </a>
            )}
            <button type="button" onClick={close} className="mt-3 rounded-lg px-4 py-2 text-sm font-bold text-pine-dark hover:bg-paper-2">Voltar para a página</button>
          </div>
        ) : (
          <form onSubmit={submit} noValidate>
            <div className="pr-8">
              <p className="chip">Presente grátis</p>
              <h2 id={`${id}-title`} className="mt-2 text-[2.2rem] text-ink">{data.title}</h2>
              {data.text && <p className="mt-1.5 text-ink-soft">{data.text}</p>}
            </div>

            <div className="mt-4 space-y-3">
              <div>
                <label htmlFor={`${id}-name`} className="text-sm font-extrabold text-ink">Seu nome</label>
                <input id={`${id}-name`} autoComplete="given-name" maxLength={80} value={name} onChange={(e) => setName(e.target.value)}
                  aria-invalid={!!errors.name} aria-describedby={errors.name ? `${id}-name-err` : undefined} className={input} />
                {err('name')}
              </div>
              <div>
                <label htmlFor={`${id}-phone`} className="text-sm font-extrabold text-ink">WhatsApp com DDD</label>
                <input id={`${id}-phone`} type="tel" inputMode="tel" autoComplete="tel-national" placeholder="(11) 98765-4321"
                  value={phone} onChange={(e) => setPhone(maskPhone(e.target.value))}
                  aria-invalid={!!errors.phone} aria-describedby={errors.phone ? `${id}-phone-err` : undefined} className={input} />
                {err('phone')}
              </div>

              {/* Honeypot: invisível para pessoas, robôs preenchem */}
              <div className="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true">
                <label htmlFor={`${id}-website`}>Site</label>
                <input id={`${id}-website`} tabIndex={-1} autoComplete="off" value={website} onChange={(e) => setWebsite(e.target.value)} />
              </div>

              <div>
                <label className="flex cursor-pointer gap-2.5 text-[0.9rem] leading-snug text-ink-soft">
                  <input type="checkbox" checked={consent} onChange={(e) => setConsent(e.target.checked)}
                    aria-invalid={!!errors.consent} aria-describedby={errors.consent ? `${id}-consent-err` : undefined}
                    className="mt-0.5 h-5 w-5 shrink-0 accent-pine" />
                  <span>{data.consent_text}</span>
                </label>
                {err('consent')}
              </div>
            </div>

            {err('form')}
            <button type="submit" className="btn-cta mt-4" disabled={state === 'sending'}>
              {state === 'sending' ? 'Enviando…' : data.cta}
            </button>
          </form>
        )}
      </div>
    </dialog>
  )
}
