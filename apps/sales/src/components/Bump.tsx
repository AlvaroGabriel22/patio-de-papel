import type { BumpData } from '../types'
import { srcSet } from '../lib/img'

/** Aviso do order bump (o extra é marcado no checkout da Kiwify). */
export function Bump({ data }: { data: BumpData }) {
  if (data.enabled !== 'sim') return null
  return (
    <section className="section py-8 md:py-10" aria-labelledby="bump-title">
      <div className="mx-auto flex max-w-2xl items-center gap-4 rounded-3xl border-[3px] border-dashed border-berry/50 bg-snow p-4 sm:gap-6 sm:p-5">
        {data.image && (
          <img src={data.image} srcSet={srcSet(data.image)} sizes="120px" alt={`Capa da ${data.title}`} width={300} height={424} loading="lazy" decoding="async"
            className="w-24 shrink-0 rotate-[-4deg] rounded-lg shadow-[0_8px_18px_-8px_rgba(58,42,31,.6)] sm:w-32" />
        )}
        <div className="min-w-0">
          {data.eyebrow && <p className="chip bg-berry/10 text-berry">{data.eyebrow}</p>}
          <h2 id="bump-title" className="mt-1.5 text-[2rem] leading-none text-ink sm:text-4xl">{data.title}</h2>
          {data.tags && <p className="mt-1 text-sm font-semibold text-ink-soft">{data.tags}</p>}
          <p className="mt-2 font-hand text-4xl leading-none text-berry">{data.price_text}</p>
          {data.text && <p className="mt-1 text-xs font-bold uppercase tracking-wide text-ink-soft">{data.text}</p>}
        </div>
      </div>
    </section>
  )
}
