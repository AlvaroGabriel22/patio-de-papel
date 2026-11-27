import { useEffect, useRef, useState } from 'react'
import type { BonusData, FaqData, GalleryData, GuaranteeData, HeroData, HowData, Offer, PricingData, SectionData, SkillsData, TestimonialsData } from './types'
import { block, fontsReady, loadOffer } from './lib/offer'
import { useCheckoutHref } from './lib/useCheckoutHref'
import { CrayonDefs } from './components/Art'
import { Hero } from './components/Hero'
import { Calendar } from './components/Calendar'
import { Bonus, Faq, Footer, Gallery, Guarantee, HowItWorks, Skills, Testimonials } from './components/Sections'
import { Pricing } from './components/Pricing'
import { StickyCta } from './components/StickyCta'

/** Esqueleto com a mesma altura do hero para não haver salto de layout. */
function Skeleton() {
  return (
    <div className="mx-auto flex min-h-[100dvh] max-w-md flex-col items-center gap-4 px-4 pt-12" aria-busy="true" aria-label="Carregando oferta">
      <div className="h-40 w-48 animate-pulse rounded-2xl bg-paper-2" />
      <div className="h-24 w-full animate-pulse rounded-2xl bg-paper-2" />
      <div className="h-14 w-full animate-pulse rounded-2xl bg-paper-2" />
    </div>
  )
}

function Page({ offer }: { offer: Offer }) {
  const href = useCheckoutHref(offer.checkout_url)
  const heroCta = useRef<HTMLAnchorElement>(null)
  const priceCta = useRef<HTMLAnchorElement>(null)
  const [stickyVisible, setStickyVisible] = useState(false)

  // CTA fixo some enquanto o CTA do hero ou o da oferta estiverem na tela.
  useEffect(() => {
    const seen = new Map<Element, boolean>()
    const io = new IntersectionObserver((entries) => {
      for (const e of entries) seen.set(e.target, e.isIntersecting)
      setStickyVisible(![...seen.values()].some(Boolean))
    })
    for (const el of [heroCta.current, priceCta.current]) if (el) { seen.set(el, true); io.observe(el) }
    return () => io.disconnect()
  }, [])

  const hero = block<HeroData>(offer, 'hero')
  const pricing = block<PricingData>(offer, 'pricing')
  const price = offer.price_cents
  const compare = offer.compare_cents

  const renderers: Record<string, (data: never) => React.ReactNode> = {
    calendar: (d: SectionData) => offer.days.length > 0 && <Calendar data={d} days={offer.days} href={href} />,
    skills: (d: SkillsData) => <Skills data={d} />,
    how: (d: HowData) => <HowItWorks data={d} />,
    gallery: (d: GalleryData) => <Gallery data={d} />,
    bonus: (d: BonusData) => <Bonus data={d} />,
    testimonials: (d: TestimonialsData) => <Testimonials data={d} />,
    pricing: (d: PricingData) => (
      <Pricing data={d} price={price} compare={compare} countdownUntil={offer.countdown_until} href={href} ctaRef={priceCta} />
    ),
    guarantee: (d: GuaranteeData) => <Guarantee data={d} />,
    faq: (d: FaqData) => <Faq data={d} />,
  }

  return (
    <>
      <CrayonDefs />
      {hero && <Hero data={hero} price={price} compare={compare} href={href} ctaRef={heroCta} />}
      <main>
        {offer.blocks.map((b, i) => {
          const render = renderers[b.type]
          return render ? <div key={`${b.type}-${i}`}>{render(b.data as never)}</div> : null
        })}
      </main>
      <Footer title={offer.title} />
      <StickyCta visible={stickyVisible} href={href} price={price} label={pricing?.cta ?? hero?.cta ?? 'Quero o kit'} />
    </>
  )
}

export default function App() {
  const [offer, setOffer] = useState<Offer | null>(null)
  useEffect(() => {
    let alive = true
    Promise.all([loadOffer(), fontsReady()]).then(([{ offer }]) => { if (alive) setOffer(offer) })
    return () => { alive = false }
  }, [])
  return offer ? <Page offer={offer} /> : <Skeleton />
}
