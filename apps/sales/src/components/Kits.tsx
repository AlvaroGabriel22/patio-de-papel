import { useEffect, useRef } from 'react'
import type { KitItem, KitsData } from '../types'
import { formatBRL } from '../lib/format'
import { srcSet } from '../lib/img'
import { track } from '../lib/track'
import { CtaLink } from './CtaLink'

function KitCard({ kit: k, i, small = false, sizes }: { kit: KitItem; i: number; small?: boolean; sizes: string }) {
  return (
    <li className="group">
      <div className={`relative ${i % 2 ? 'rotate-[1.2deg]' : '-rotate-[1.2deg]'} transition-transform group-hover:rotate-0`}>
        <img
          src={k.image} srcSet={srcSet(k.image)} sizes={sizes}
          alt={`Capa do ${k.name}`} width={300} height={424} loading="lazy" decoding="async"
          className="h-auto w-full rounded-xl border-2 border-snow shadow-[0_10px_22px_-10px_rgba(58,42,31,.55)]"
        />
        {!!k.pages && (
          <span className={`absolute -bottom-2 right-1.5 rounded-full bg-ink px-2 py-0.5 font-extrabold text-snow ${small ? 'text-[0.65rem]' : 'text-xs'}`}>{k.pages} págs</span>
        )}
      </div>
      <p className={`mt-3 font-extrabold leading-tight text-ink ${small ? 'text-[0.78rem]' : 'text-[0.95rem]'}`}>{k.name}</p>
      {k.tags && !small && <p className="mt-0.5 text-xs font-semibold leading-snug text-ink-soft">{k.tags}</p>}
      {k.badge === 'bonus' && k.value && (
        <p className="mt-1 text-[0.72rem] font-bold leading-tight">
          <s className="text-ink-soft">{k.value}</s> <span className="whitespace-nowrap text-pine-dark">Grátis hoje</span>
        </p>
      )}
    </li>
  )
}

/** Capas dos kits + números reais (materiais, páginas, preço por material). O valor aparece, não é dito. */
export function Kits({ data, price, compare, href, ctaLabel }: { data: KitsData; price: number; compare: number | null; href: string; ctaLabel: string }) {
  const ref = useRef<HTMLElement>(null)
  useEffect(() => {
    const el = ref.current
    if (!el) return
    const io = new IntersectionObserver(([e]) => {
      if (e?.isIntersecting) { track('ViewContent', { content_name: 'kits' }, { once: true }); io.disconnect() }
    }, { threshold: 0.3 })
    io.observe(el)
    return () => io.disconnect()
  }, [])

  const items = data.items ?? []
  if (!items.length) return null
  const main = items.filter((k) => k.badge !== 'bonus')
  const bonus = items.filter((k) => k.badge === 'bonus')
  const pages = items.reduce((s, k) => s + (k.pages ?? 0), 0)
  const perKit = Math.floor(price / items.length)

  return (
    <section ref={ref} id="kits" className="section" aria-labelledby="kits-title">
      <h2 id="kits-title" className="section-title">{data.title}</h2>
      {data.sub && <p className="section-sub font-bold">{data.sub}</p>}

      <ul className="mx-auto mt-7 grid max-w-4xl grid-cols-2 gap-x-3.5 gap-y-6 md:grid-cols-4">
        {main.map((k, i) => <KitCard key={k.name + i} kit={k} i={i} sizes="(min-width: 768px) 210px, 46vw" />)}
      </ul>

      {bonus.length > 0 && (
        <div className="mx-auto mt-9 max-w-xl rounded-3xl border-2 border-dashed border-gold bg-gold/10 px-3 pb-5 pt-4">
          <p className="text-center font-hand text-[2rem] leading-none text-ink">+ {bonus.length} bônus</p>
          <ul className="mt-4 grid grid-cols-3 gap-2.5 sm:gap-4">
            {bonus.map((k, i) => <KitCard key={k.name + i} kit={k} i={i + 1} small sizes="(min-width: 768px) 200px, 30vw" />)}
          </ul>
        </div>
      )}

      {/* Os números falam: quanto vem e quanto custa cada parte */}
      <div className="mx-auto mt-10 max-w-3xl rounded-3xl bg-ink px-5 py-6 text-center text-snow">
        <ul className="grid grid-cols-3 gap-2">
          {[[String(items.length), 'materiais'], ...(pages > 0 ? [[String(pages), 'páginas']] : []), ['∞', 'impressões']].map(([n, label]) => (
            <li key={label}>
              <span className="block font-hand text-5xl leading-none text-gold">{n}</span>
              <span className="mt-1 block text-xs font-bold uppercase tracking-wider text-snow/80">{label}</span>
            </li>
          ))}
        </ul>
        <div className="mt-5 border-t border-dashed border-snow/25 pt-5">
          {compare && <p className="text-sm text-snow/70"><s>{formatBRL(compare)}</s></p>}
          <p className="font-hand text-4xl leading-none text-snow">{formatBRL(price)}</p>
          <p className="mt-2 inline-block rounded-full bg-gold px-3 py-1 text-sm font-black text-ink">{formatBRL(perKit)} por material</p>
        </div>
        <CtaLink href={href} location="kits" className="mt-5">{ctaLabel}</CtaLink>
      </div>
    </section>
  )
}
