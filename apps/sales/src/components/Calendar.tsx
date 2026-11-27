import { useCallback, useEffect, useRef, useState } from 'react'
import type { Day, SectionData } from '../types'
import { track } from '../lib/track'
import { Star } from './Art'
import { CtaLink } from './CtaLink'

const STORAGE_KEY = 'kn_opened_days'
const doorColors = ['bg-berry', 'bg-pine', 'bg-kraft', 'bg-snow']
const tilt = (n: number) => ['-rotate-2', 'rotate-1', 'rotate-2', '-rotate-1', 'rotate-0'][n % 5]

function readOpened(): Set<number> {
  try {
    const raw = window.localStorage.getItem(STORAGE_KEY)
    return new Set(raw ? (JSON.parse(raw) as number[]) : [])
  } catch {
    return new Set()
  }
}

interface Props {
  data: SectionData
  days: Day[]
  href: string
}

export function Calendar({ data, days, href }: Props) {
  const dialogRef = useRef<HTMLDialogElement>(null)
  const [current, setCurrent] = useState<number | null>(null)
  const [opened, setOpened] = useState<Set<number>>(() => readOpened())
  const day = days.find((d) => d.day === current) ?? null

  const open = useCallback((n: number) => {
    setCurrent(n)
    setOpened((prev) => {
      const next = new Set(prev).add(n)
      try { window.localStorage.setItem(STORAGE_KEY, JSON.stringify([...next])) } catch { /* modo privado */ }
      return next
    })
    track('ViewContent', { content_name: `dia_${n}` })
  }, [])

  useEffect(() => {
    const dlg = dialogRef.current
    if (current !== null && dlg && !dlg.open) dlg.showModal()
  }, [current])

  const close = () => dialogRef.current?.close()
  const idx = day ? days.indexOf(day) : -1
  const prev = idx > 0 ? days[idx - 1] : undefined
  const next = idx >= 0 && idx < days.length - 1 ? days[idx + 1] : undefined

  return (
    <section className="section" id="calendario" aria-labelledby="cal-title">
      <h2 id="cal-title" className="section-title">{data.title}</h2>
      {data.sub && <p className="section-sub">{data.sub}</p>}

      <ol className="mx-auto mt-7 grid max-w-2xl grid-cols-4 gap-2.5 sm:grid-cols-5 sm:gap-3.5">
        {days.map((d) => {
          const isOpen = opened.has(d.day)
          const color = doorColors[d.day % doorColors.length]
          const light = color === 'bg-kraft' || color === 'bg-snow'
          return (
            <li key={d.day}>
              <button
                type="button"
                onClick={() => open(d.day)}
                aria-haspopup="dialog"
                aria-label={`Dia ${d.day}: ${d.title}${isOpen ? ' (já aberto)' : ''}`}
                className={`group relative flex aspect-square w-full flex-col items-center justify-center rounded-xl border-2 border-ink/80 ${color} ${tilt(d.day)}
                  shadow-[0_3px_0_rgba(58,42,31,.55)] transition-transform hover:-translate-y-0.5 hover:rotate-0 active:translate-y-0.5`}
              >
                <span className={`font-hand text-[2rem] leading-none sm:text-4xl ${light ? 'text-berry' : 'text-snow'}`}>{d.day}</span>
                <span className={`mt-0.5 text-[0.62rem] font-bold uppercase tracking-wide sm:text-[0.7rem] ${light ? 'text-ink' : 'text-snow'}`}>
                  {isOpen ? 'aberto' : 'abrir'}
                </span>
                {isOpen && <Star className="absolute -right-1.5 -top-1.5 h-5 w-5" />}
              </button>
            </li>
          )
        })}
      </ol>

      <dialog
        ref={dialogRef}
        className="day-sheet"
        aria-labelledby="day-title"
        onClose={() => setCurrent(null)}
        onClick={(e) => { if (e.target === e.currentTarget) close() }}
      >
        {day && (
          <div className="sheet rounded-b-none pb-[max(1.25rem,env(safe-area-inset-bottom))] sm:rounded-b-[18px]">
            <div className="flex items-start justify-between gap-3">
              <p className="chip">Dia {day.day} de {days.length}</p>
              <button type="button" onClick={close} className="-mr-1 -mt-1 rounded-full p-2 text-ink-soft hover:bg-paper-2" aria-label="Fechar">
                <svg viewBox="0 0 20 20" className="h-5 w-5" aria-hidden="true"><path d="M5 5l10 10M15 5 5 15" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" /></svg>
              </button>
            </div>

            <div className="mt-3 overflow-hidden rounded-xl border-2 border-dashed border-kraft-dark/60 bg-paper">
              {day.image ? (
                <img src={day.image} alt={`Prévia da atividade do dia ${day.day}: ${day.title}`} width={600} height={420} loading="lazy" className="h-auto w-full" />
              ) : (
                <div className="flex aspect-[10/7] flex-col items-center justify-center gap-1 text-center">
                  <span className="font-hand text-7xl leading-none text-berry">{day.day}</span>
                  <span className="text-sm font-semibold text-ink-soft">prévia em breve</span>
                </div>
              )}
            </div>

            <h3 id="day-title" className="mt-4 text-[2rem] text-ink">{day.title}</h3>
            <p className="mt-1 text-sm font-bold uppercase tracking-wide text-pine">Habilidade: {day.skill}</p>
            {day.learns && (
              <div className="mt-3 rounded-xl bg-paper-2 p-3.5">
                <p className="text-sm font-extrabold text-ink">O que a criança aprende</p>
                <p className="mt-0.5 text-ink-soft">{day.learns}</p>
              </div>
            )}

            <div className="mt-4 flex items-center justify-between gap-2 text-sm font-bold">
              <button type="button" disabled={!prev} onClick={() => prev && open(prev.day)} className="rounded-lg px-3 py-2.5 text-pine-dark hover:bg-paper-2 disabled:invisible">
                ← Dia {prev?.day}
              </button>
              <button type="button" disabled={!next} onClick={() => next && open(next.day)} className="rounded-lg px-3 py-2.5 text-pine-dark hover:bg-paper-2 disabled:invisible">
                Dia {next?.day} →
              </button>
            </div>
            <CtaLink href={href} location="calendar" className="mt-2">Quero as {days.length} atividades</CtaLink>
          </div>
        )}
      </dialog>
    </section>
  )
}
