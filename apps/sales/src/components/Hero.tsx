import type { HeroData } from '../types'
import { discountPercent, formatBRL, splitBRL } from '../lib/format'
import { Garland, KitMockup } from './Art'
import { srcSet } from '../lib/img'
import { CtaLink } from './CtaLink'
import { Countdown } from './Pricing'

interface Props {
  data: HeroData
  price: number
  compare: number | null
  href: string
  ctaRef: React.Ref<HTMLAnchorElement>
  countdownUntil?: string | null
  countdownLabel?: string
}

/** Divide a headline para destacar o trecho "highlight" com rabisco amarelo. */
function Headline({ text, highlight }: { text: string; highlight?: string }) {
  const i = highlight ? text.indexOf(highlight) : -1
  if (!highlight || i < 0) return <>{text}</>
  return (
    <>
      {text.slice(0, i)}
      <span className="highlight text-berry">{highlight}</span>
      {text.slice(i + highlight.length)}
    </>
  )
}

export function Hero({ data, price, compare, href, ctaRef, countdownUntil = null, countdownLabel }: Props) {
  const { whole, fraction } = splitBRL(price)
  const off = discountPercent(price, compare)

  return (
    <header className="relative overflow-hidden">
      <Garland className="h-7 w-full md:h-9" />
      <div className="mx-auto grid max-w-5xl items-center gap-x-10 px-4 pb-8 pt-1 md:grid-cols-[1.05fr_1fr] md:pb-14 md:pt-6">
        <div className={`relative order-1 mx-auto -mb-1 md:order-2 md:w-full ${data.image ? 'w-[80%] max-w-[330px] md:max-w-[480px]' : 'w-[62%] max-w-[230px] md:max-w-[420px]'}`}>
          {data.image ? (
            <img src={data.image} srcSet={srcSet(data.image)} sizes="(min-width: 768px) 480px, 80vw" alt="Capas dos kits de Natal"
              width={480} height={363} fetchPriority="high" decoding="async" className="h-auto w-full" />
          ) : (
            <KitMockup className="h-auto w-full" />
          )}
        </div>

        <div className="order-2 text-center md:order-1 md:text-left">
          {data.eyebrow && <p className="chip relative z-10 mb-2 mt-2 md:mt-0">{data.eyebrow}</p>}
          <h1 className="text-[2.55rem] text-ink sm:text-5xl md:text-6xl">
            <Headline text={data.headline} highlight={data.highlight} />
          </h1>
          {data.sub && <p className="mx-auto mt-2.5 max-w-md text-[1.02rem] leading-snug text-ink-soft md:mx-0 md:text-lg">{data.sub}</p>}
          {!!data.tags?.length && (
            <ul className="mx-auto mt-3 flex max-w-md flex-wrap justify-center gap-1.5 md:mx-0 md:justify-start" aria-label="O que as crianças fazem">
              {data.tags.map((t, i) => (
                <li key={t} className={`rounded-full border-2 px-2.5 py-0.5 text-sm font-extrabold ${['border-berry/30 text-berry', 'border-pine/30 text-pine-dark', 'border-kraft-dark/40 text-ink'][i % 3]}`}>{t}</li>
              ))}
            </ul>
          )}

          <div className="mt-3.5 flex items-end justify-center gap-3 md:justify-start" aria-label={`Preço: ${formatBRL(price)}${compare ? `, de ${formatBRL(compare)}` : ''}`}>
            {compare && (
              <p className="pb-1 text-left text-sm leading-tight text-ink-soft">
                de <s>{formatBRL(compare)}</s>
                <br />
                por apenas
              </p>
            )}
            <p className="font-hand text-[3.1rem] leading-none text-berry">
              {whole}
              <span className="text-3xl">{fraction}</span>
            </p>
            {off && <p className="mb-1.5 -rotate-6 rounded-md bg-gold px-2 py-0.5 text-sm font-extrabold text-ink">-{off}%</p>}
          </div>

          <div className="mx-auto mt-3 max-w-md md:mx-0">
            <CtaLink href={href} ref={ctaRef} location="hero">{data.cta}</CtaLink>
            <div className="mt-2 text-center md:text-left"><Countdown until={countdownUntil} label={countdownLabel} compact /></div>
          </div>

          {data.trust && data.trust.length > 0 && (
            <ul className="mx-auto mt-3 flex max-w-md flex-wrap justify-center gap-x-4 gap-y-1 text-[0.82rem] font-semibold text-ink-soft md:mx-0 md:justify-start">
              {data.trust.map((t) => (
                <li key={t} className="flex items-center gap-1">
                  <svg viewBox="0 0 20 20" className="h-4 w-4 text-pine" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round" /></svg>
                  {t}
                </li>
              ))}
            </ul>
          )}
        </div>
      </div>
    </header>
  )
}
