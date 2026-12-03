import type { MomentsData } from '../types'
import { srcSet } from '../lib/img'

/** A emoção em imagens: 2–3 palavras por cena. */
export function Moments({ data }: { data: MomentsData }) {
  if (!data.items?.length) return null
  return (
    <section className="bg-paper-2/70" aria-labelledby="moments-title">
      <div className="section">
        <h2 id="moments-title" className="section-title">{data.title}</h2>
        <ul className="mx-auto mt-7 grid max-w-4xl grid-cols-2 gap-3 md:gap-4">
          {data.items.map((m, i) => (
            <li key={m.label} className={`relative overflow-hidden rounded-2xl shadow-[0_10px_24px_-12px_rgba(58,42,31,.5)] ${i % 2 ? 'rotate-[0.6deg]' : '-rotate-[0.6deg]'}`}>
              <img src={m.image} srcSet={srcSet(m.image)} sizes="(min-width: 896px) 440px, 48vw" alt="" width={360} height={270} loading="lazy" decoding="async" className="aspect-[4/3] h-auto w-full object-cover" />
              <span className="absolute inset-x-0 bottom-0 bg-gradient-to-t from-ink/85 to-transparent px-3 pb-2.5 pt-8 font-hand text-[1.6rem] leading-none text-snow md:text-4xl">
                {m.label}
              </span>
            </li>
          ))}
        </ul>
      </div>
    </section>
  )
}
