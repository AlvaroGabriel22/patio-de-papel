import type { BonusData, FaqData, GalleryData, GuaranteeData, HowData, ListData, ProofsData, SkillsData, TestimonialsData } from '../types'
import { SkillIcon, Star } from './Art'
import { srcSet } from '../lib/img'

export function Skills({ data }: { data: SkillsData }) {
  if (!data.items?.length) return null
  return (
    <section className="bg-paper-2/70" aria-labelledby="skills-title">
      <div className="section">
        <h2 id="skills-title" className="section-title">{data.title}</h2>
        <ul className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {data.items.map((s, i) => (
            <li key={s.title} className={`sheet flex gap-4 ${i % 2 ? 'sm:rotate-[0.6deg]' : 'sm:-rotate-[0.6deg]'}`}>
              <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-berry/10">
                <SkillIcon name={s.icon} />
              </span>
              <div>
                <h3 className="font-sans text-base font-extrabold text-ink">{s.title}</h3>
                <p className="mt-0.5 text-[0.95rem] leading-snug text-ink-soft">{s.text}</p>
              </div>
            </li>
          ))}
        </ul>
      </div>
    </section>
  )
}

export function HowItWorks({ data }: { data: HowData }) {
  if (!data.steps?.length) return null
  return (
    <section className="section py-10 md:py-12" aria-labelledby="how-title">
      <h2 id="how-title" className="section-title">{data.title}</h2>
      <ol className="mx-auto mt-6 grid max-w-3xl grid-cols-3 gap-2.5 sm:gap-4">
        {data.steps.map((s, i) => (
          <li key={s.title} className="sheet px-2 py-4 text-center sm:p-5">
            <span className="mx-auto flex h-10 w-10 items-center justify-center rounded-full border-2 border-dashed border-pine font-hand text-2xl text-pine" aria-hidden="true">
              {i + 1}
            </span>
            <h3 className="mt-2 text-[1.6rem] leading-none text-ink sm:text-[1.9rem]"><span className="sr-only">{`Passo ${i + 1}:`}</span>{' '}{s.title}</h3>
            <p className="mt-1 text-xs leading-snug text-ink-soft sm:text-sm">{s.text}</p>
          </li>
        ))}
      </ol>
    </section>
  )
}

/** Oculta enquanto não houver imagens reais do PDF. */
export function Gallery({ data }: { data: GalleryData }) {
  if (!data.images?.length) return null
  return (
    <section className="section" aria-labelledby="gallery-title">
      <h2 id="gallery-title" className="section-title">{data.title}</h2>
      <p className="mt-1 text-center text-sm font-bold text-ink-soft md:hidden" aria-hidden="true">arraste →</p>
      <ul className="-mx-4 mt-5 flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 pb-4 md:mt-8 md:grid md:grid-cols-5 md:gap-4 md:overflow-visible">
        {data.images.map((img, i) => (
          <li key={img.src} className={`sheet w-[44%] shrink-0 snap-start p-1.5 sm:w-[30%] md:w-auto ${i % 2 ? 'rotate-1' : '-rotate-1'}`}>
            <img src={img.src} srcSet={srcSet(img.src)} sizes="(min-width: 768px) 190px, 44vw" alt={img.alt} width={img.width ?? 600} height={img.height ?? 848} loading="lazy" decoding="async" className="h-auto w-full rounded-md" />
          </li>
        ))}
      </ul>
    </section>
  )
}

/** Lista curta em cartão: dores ("Você já passou por isso?") e "Para quem é". */
export function ListSection({ data, variant }: { data: ListData; variant: 'pains' | 'audience' }) {
  const items = (data.items ?? []).filter((t) => t?.trim())
  if (!items.length) return null
  const id = `${variant}-title`
  return (
    <section className="section py-10 md:py-12" aria-labelledby={id}>
      <h2 id={id} className="section-title">{data.title}</h2>
      <ul className="sheet mx-auto mt-6 max-w-2xl space-y-3">
        {items.map((t) => (
          <li key={t} className="flex items-start gap-3 text-[1.02rem] font-semibold leading-snug text-ink">
            {variant === 'pains' ? (
              <span className="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-berry/10 font-hand text-lg leading-none text-berry" aria-hidden="true">?</span>
            ) : (
              <svg viewBox="0 0 20 20" className="mt-0.5 h-6 w-6 shrink-0 text-pine" aria-hidden="true"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round" /></svg>
            )}
            {t}
          </li>
        ))}
      </ul>
    </section>
  )
}

/** Fotos reais de uso (sem depoimentos inventados). Sem fotos, a seção não aparece. */
export function Proofs({ data }: { data: ProofsData }) {
  if (!data.images?.length) return null
  return (
    <section className="section" aria-labelledby="proofs-title">
      <h2 id="proofs-title" className="section-title">{data.title}</h2>
      {data.caption && <p className="section-sub">{data.caption}</p>}
      <ul className="-mx-4 mt-5 flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 pb-4 md:mx-auto md:mt-8 md:grid md:max-w-3xl md:grid-cols-3 md:gap-4 md:overflow-visible">
        {data.images.map((img, i) => (
          <li key={img.src} className={`sheet w-[62%] shrink-0 snap-start p-1.5 sm:w-[40%] md:w-auto ${i % 2 ? 'rotate-1' : '-rotate-1'}`}>
            <img src={img.src} alt={img.alt} width={img.width ?? 480} height={img.height ?? 520} loading="lazy" decoding="async" className="h-auto w-full rounded-md" />
          </li>
        ))}
      </ul>
    </section>
  )
}

export function Bonus({ data }: { data: BonusData }) {
  if (!data.items?.length) return null
  return (
    <section className="bg-pine text-snow" aria-labelledby="bonus-title">
      <div className="section">
        <h2 id="bonus-title" className="section-title text-snow">
          <Star className="mr-2 inline h-8 w-8 -translate-y-1" />
          {data.title}
        </h2>
        <ul className="mx-auto mt-8 grid max-w-3xl gap-4 sm:grid-cols-2">
          {data.items.map((b) => (
            <li key={b.title} className="rounded-2xl border-2 border-dashed border-snow/40 bg-pine-dark/60 p-5">
              <p className="text-xs font-extrabold uppercase tracking-widest text-gold">Bônus incluso</p>
              <h3 className="mt-1 text-[1.9rem] text-snow">{b.title}</h3>
              <p className="mt-1 text-snow/90">{b.text}</p>
            </li>
          ))}
        </ul>
      </div>
    </section>
  )
}

/** Regra 7 do CLAUDE.md: sem depoimentos reais, a seção não aparece. */
export function Testimonials({ data }: { data: TestimonialsData }) {
  const items = (data.items ?? []).filter((t) => t.name?.trim() && t.text?.trim())
  if (!items.length) return null
  return (
    <section className="section" aria-labelledby="test-title">
      <h2 id="test-title" className="section-title">{data.title}</h2>
      <ul className="mt-8 grid gap-4 md:grid-cols-3">
        {items.map((t) => (
          <li key={t.name + t.text} className="sheet">
            <blockquote className="text-ink-soft">“{t.text}”</blockquote>
            <p className="mt-3 font-extrabold text-ink">{t.name}</p>
          </li>
        ))}
      </ul>
    </section>
  )
}

export function Guarantee({ data }: { data: GuaranteeData }) {
  return (
    <section className="section" aria-labelledby="guar-title">
      <div className="sheet mx-auto flex max-w-2xl flex-col items-center gap-4 text-center sm:flex-row sm:text-left">
        <div className="relative flex h-28 w-28 shrink-0 items-center justify-center rounded-full border-4 border-double border-berry text-berry" aria-hidden="true">
          <div className="text-center leading-none">
            <span className="block font-hand text-5xl">7</span>
            <span className="block text-xs font-extrabold uppercase tracking-widest">dias</span>
          </div>
        </div>
        <div>
          <h2 id="guar-title" className="text-[2.3rem] text-ink">{data.title}</h2>
          <p className="mt-1 text-ink-soft">{data.text}</p>
        </div>
      </div>
    </section>
  )
}

export function Faq({ data }: { data: FaqData }) {
  if (!data.items?.length) return null
  return (
    <section className="section max-w-3xl" aria-labelledby="faq-title">
      <h2 id="faq-title" className="section-title">{data.title}</h2>
      <div className="mt-8 space-y-3">
        {data.items.map((f) => (
          <details key={f.q} className="group sheet p-0">
            <summary className="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-4 font-extrabold text-ink [&::-webkit-details-marker]:hidden">
              {f.q}
              <span className="font-hand text-3xl leading-none text-berry transition-transform group-open:rotate-45" aria-hidden="true">+</span>
            </summary>
            <p className="px-5 pb-5 text-ink-soft">{f.a}</p>
          </details>
        ))}
      </div>
    </section>
  )
}

export function Footer({ title }: { title: string }) {
  return (
    <footer className="border-t-2 border-dashed border-kraft px-4 pb-28 pt-8 text-center text-sm text-ink-soft md:pb-10">
      <p>© {new Date().getFullYear()} {title}. Produto digital em PDF.</p>
      <p className="mt-1">Pagamento processado com segurança pela Kiwify.</p>
    </footer>
  )
}
