import { useEffect, useState } from 'react'
import type { KitItem, PricingData } from '../types'
import { srcSet } from '../lib/img'
import { discountPercent, formatBRL, splitBRL } from '../lib/format'
import { CtaLink } from './CtaLink'

function remaining(until: number, now: number) {
  const s = Math.max(0, Math.floor((until - now) / 1000))
  return { d: Math.floor(s / 86400), h: Math.floor((s % 86400) / 3600), m: Math.floor((s % 3600) / 60), s: s % 60, done: s === 0 }
}

/** Só ISO 8601 com fuso (ex.: 2026-12-25T02:59:00Z ou 2026-12-24T23:59:00-03:00): o mesmo instante em qualquer navegador e fuso. */
const ISO = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})$/
export function parseDeadline(until: string | null | undefined): number {
  return until && ISO.test(until) ? Date.parse(until) : NaN
}

/** Contador real até countdown_until. Some quando a data passa, não está definida ou é inválida (sem urgência falsa). */
export function Countdown({ until, label, compact = false }: { until: string | null; label?: string; compact?: boolean }) {
  const target = parseDeadline(until)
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

  if (compact) {
    return (
      <p className="text-sm font-extrabold text-ink" role="timer" aria-label={`${label ? label + '. ' : ''}A oferta termina em ${endsAt}`}>
        {label && <span className="text-berry">{label}: </span>}
        <span className="tabular-nums" aria-hidden="true">{r.d}d {String(r.h).padStart(2, '0')}h {String(r.m).padStart(2, '0')}m {String(r.s).padStart(2, '0')}s</span>
      </p>
    )
  }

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
  kits?: KitItem[]
}

/** Capas pequenas em fila: o que vem na compra, em um olhar. */
function CoverRow({ kits }: { kits: KitItem[] }) {
  return (
    <ul className="mx-auto mt-4 flex max-w-xs justify-center" aria-label={`${kits.length} kits inclusos`}>
      {kits.map((k, i) => (
        <li key={k.name} className="-mx-1.5 first:ml-0" style={{ zIndex: i, transform: `rotate(${(i - (kits.length - 1) / 2) * 4}deg)` }}>
          <img src={k.image} srcSet={srcSet(k.image)} sizes="56px" alt={k.name} width={300} height={424} loading="lazy" decoding="async"
            className="w-12 rounded-md border-2 border-snow shadow-md sm:w-14" />
        </li>
      ))}
    </ul>
  )
}

export function Pricing({ data, price, compare, countdownUntil, href, ctaRef, kits = [] }: Props) {
  const { whole, fraction } = splitBRL(price)
  const off = discountPercent(price, compare)
  return (
    <section className="section" id="oferta" aria-labelledby="price-title">
      <div className="sheet tape mx-auto max-w-md border-[3px] border-berry pt-8 text-center">
        <h2 id="price-title" className="text-[2.6rem] text-berry">{data.title}</h2>
        {kits.length > 0 && <CoverRow kits={kits} />}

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
