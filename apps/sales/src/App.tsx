import { useEffect, useRef, useState } from 'react'
import type { BonusData, BumpData, FaqData, GalleryData, GuaranteeData, HeroData, HowData, KitsData, ListData, MomentsData, Offer, PricingData, ProofsData, SkillsData, TestimonialsData } from './types'
import { block, fontsReady, loadOffer } from './lib/offer'
import { useCheckoutHref } from './lib/useCheckoutHref'
import { CrayonDefs } from './components/Art'
import { Hero } from './components/Hero'
import { Kits } from './components/Kits'
import { Moments } from './components/Moments'
import { Bump } from './components/Bump'
import { Bonus, Faq, Footer, Gallery, Guarantee, HowItWorks, ListSection, Proofs, Skills, Testimonials } from './components/Sections'
import { Pricing } from './components/Pricing'
import { StickyCta } from './components/StickyCta'
import { ExitIntent } from './components/ExitIntent'
import { CookieBanner } from './components/CookieBanner'
import { initPixel, validPixelId } from './lib/track'
import { srcSet } from './lib/img'
import type { PopupData } from './components/LeadPopup'

/** Enquanto a oferta carrega: o mesmo topo que já veio no index.html (a imagem não some nem pula). */
function Skeleton() {
  return (
    <header className="relative overflow-hidden" aria-busy="true">
      <div className="h-7 md:h-9" />
      <div className="mx-auto grid max-w-5xl items-center gap-x-10 px-4 pb-8 pt-1 md:grid-cols-[1.05fr_1fr] md:pb-14 md:pt-6">
        <div className="relative order-1 mx-auto -mb-1 md:order-2 md:w-full w-[80%] max-w-[330px] md:max-w-[480px]">
          <img src="/img/hero-kits-480.webp" srcSet={srcSet('/img/hero-kits-480.webp')} sizes="(min-width: 768px) 480px, 80vw" alt="Capas dos kits de Natal"
            width={480} height={363} fetchPriority="high" className="h-auto w-full" />
        </div>
      </div>
    </header>
  )
}

function Page({ offer }: { offer: Offer }) {
  const href = useCheckoutHref(offer.checkout_url)
  const heroCta = useRef<HTMLAnchorElement>(null)
  const priceCta = useRef<HTMLAnchorElement>(null)
  const [stickyVisible, setStickyVisible] = useState(false)

  // CTA fixo (celular): aparece depois que o botão do hero sai da tela e some enquanto a seção de preço está visível.
  useEffect(() => {
    const seen = new Map<Element, boolean>()
    const io = new IntersectionObserver((entries) => {
      for (const e of entries) seen.set(e.target, e.isIntersecting)
      setStickyVisible(![...seen.values()].some(Boolean))
    })
    for (const el of [heroCta.current, document.getElementById('oferta')]) if (el) { seen.set(el, true); io.observe(el) }
    return () => io.disconnect()
  }, [])

  const pixelId = validPixelId(offer.tracking?.meta_pixel_id)
  // Quem já aceitou os cookies numa visita anterior: Pixel carrega sozinho (depois da página abrir).
  useEffect(() => { initPixel(pixelId) }, [pixelId])

  const hero = block<HeroData>(offer, 'hero')
  const pricing = block<PricingData>(offer, 'pricing')
  const price = offer.price_cents
  const compare = offer.compare_cents

  const renderers: Record<string, (data: never) => React.ReactNode> = {
    kits: (d: KitsData) => <Kits data={d} price={price} compare={compare} href={href} ctaLabel={pricing?.cta ?? hero?.cta ?? 'Quero o kit'} />,
    moments: (d: MomentsData) => <Moments data={d} />,
    pains: (d: ListData) => <ListSection data={d} variant="pains" />,
    audience: (d: ListData) => <ListSection data={d} variant="audience" />,
    proofs: (d: ProofsData) => <Proofs data={d} />,
    bump: (d: BumpData) => <Bump data={d} />,
    skills: (d: SkillsData) => <Skills data={d} />,
    how: (d: HowData) => <HowItWorks data={d} />,
    gallery: (d: GalleryData) => <Gallery data={d} />,
    bonus: (d: BonusData) => <Bonus data={d} />,
    testimonials: (d: TestimonialsData) => <Testimonials data={d} />,
    pricing: (d: PricingData) => (
      <Pricing data={d} price={price} compare={compare} countdownUntil={offer.countdown_until} href={href} ctaRef={priceCta} kits={block<KitsData>(offer, 'kits')?.items ?? []} />
    ),
    guarantee: (d: GuaranteeData) => <Guarantee data={d} />,
    faq: (d: FaqData) => <Faq data={d} />,
  }

  return (
    <>
      <CrayonDefs />
      {hero && <Hero data={hero} price={price} compare={compare} href={href} ctaRef={heroCta} countdownUntil={offer.countdown_until} countdownLabel={pricing?.countdown_label} />}
      <main>
        {offer.blocks.map((b, i) => {
          const render = renderers[b.type]
          return render ? <div key={`${b.type}-${i}`}>{render(b.data as never)}</div> : null
        })}
      </main>
      <Footer title={offer.title} />
      <ExitIntent data={block<PopupData>(offer, 'popup')} />
      <CookieBanner pixelId={pixelId} />
      <StickyCta visible={stickyVisible} href={href} price={price} label={pricing?.cta ?? hero?.cta ?? 'Quero o kit'} />
    </>
  )
}

function Closed() {
  return (
    <main className="mx-auto flex min-h-[100dvh] max-w-md flex-col items-center justify-center px-4 text-center">
      <h1 className="text-5xl text-berry">Oferta encerrada</h1>
      <p className="mt-3 text-ink-soft">Esta oferta não está mais disponível. Obrigado pelo interesse!</p>
    </main>
  )
}

export default function App() {
  const [state, setState] = useState<{ offer: Offer | null; closed: boolean } | null>(null)
  useEffect(() => {
    let alive = true
    Promise.all([loadOffer(), fontsReady()]).then(([r]) => {
      if (alive) setState({ offer: r.offer, closed: r.offer === null })
    })
    return () => { alive = false }
  }, [])
  if (!state) return <Skeleton />
  return state.offer ? <Page offer={state.offer} /> : <Closed />
}
