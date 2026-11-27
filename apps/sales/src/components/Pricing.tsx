import { useEffect, useState } from 'react'
import type { PricingData } from '../types'
import { discountPercent, formatBRL, splitBRL } from '../lib/format'
import { CtaLink } from './CtaLink'

function remaining(until: number, now: number) {
  const s = Math.max(0, Math.floor((until - now) / 1000))
  return { d: Math.floor(s / 86400), h: Math.floor((s % 86400) / 3600), m: Math.floor((s % 3600) / 60), s: s % 60, done: s === 0 }
}

/** Contador real até countdown_until. Some quando a data passa ou não está definida (sem urgência falsa). */
export function Countdown({ until, label }: { until: string | null; label?: string }) {
  const target = until ? Date.parse(until) : NaN
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => {
    if (Number.isNaN(target)) return
    const id = window.setInterval(() => setNow(Date.now()), 1000)
    return () => window.clearInterval(id)
  }, [target])

  if (Number.isNaN(target)) return null
  const r = remaining(target, now)
  if (r.done) return null
  const parts: [number, string][] = [[r.d, 'dias'], [r.h, 'horas'], [r.m, 'min'], [r.s, 'seg']]
  const endsAt = new Date(target).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', timeZone: 'America/Sao_Paulo' })

  return (
    <div className="text-center">
      {label && <p className="text-sm font-extrabold text-ink">{label}</p>}
      <div className="mt-2 flex justify-center gap-2" role="timer" aria-label={`A oferta termina em ${endsAt}`}>
        {parts.map(([v, unit]) => (
          <div key={unit} className="w-16 rounded-xl bg-ink py-1.5 text-snow">
            <span className="block font-hand text-3xl leading-none tabular-nums" aria-hidden="true">{String(v).padStart(2, '0')}</span>
            <span className="block text-[0.65rem] font-bold uppercase tracking-wider text-snow/80" aria-hidden="true">{unit}</span>
          </div>
        ))}
      </div>
    </div>
  )
}

interface Props {
  data: PricingData
  price: number
  compare: number | null
  countdownUntil: string | null
  href: string
  ctaRef: React.Ref<HTMLAnchorElement>
}

export function Pricing({ data, price, compare, countdownUntil, href, ctaRef }: Props) {
  const { whole, fraction } = splitBRL(price)
  const off = discountPercent(price, compare)
  return (
    <section className="section" id="oferta" aria-labelledby="price-title">
      <div className="sheet tape mx-auto max-w-md border-[3px] border-berry pt-8 text-center">
        <h2 id="price-title" className="text-[2.6rem] text-berry">{data.title}</h2>

        {data.includes && data.includes.length > 0 && (
          <ul className="mx-auto mt-4 max-w-xs space-y-1.5 text-left">
            {data.includes.map((item) => (
              <li key={item} className="flex gap-2 text-ink">
                <svg viewBox="0 0 20 20" className="mt-0.5 h-5 w-5 shrink-0 text-pine" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round" /></svg>
                {item}
              </li>
            ))}
          </ul>
        )}

        <div className="mt-5 border-t-2 border-dashed border-kraft pt-4">
          {compare && <p className="text-ink-soft">de <s className="font-bold">{formatBRL(compare)}</s> por</p>}
          <p className="font-hand text-7xl leading-none text-berry">
            {whole}<span className="text-4xl">{fraction}</span>
          </p>
          {off && <p className="mt-1 inline-block -rotate-2 rounded-md bg-gold px-2.5 py-0.5 font-extrabold text-ink">Você economiza {off}%</p>}
        </div>

        <div className="mt-5"><Countdown until={countdownUntil} label={data.countdown_label} /></div>

        <CtaLink href={href} ref={ctaRef} location="pricing" className="mt-5">{data.cta}</CtaLink>
        {data.note && <p className="mt-2.5 text-sm font-semibold text-ink-soft">{data.note}</p>}
      </div>
    </section>
  )
}
