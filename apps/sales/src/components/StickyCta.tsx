import { useEffect, useRef } from 'react'
import { formatBRL } from '../lib/format'
import { CtaLink } from './CtaLink'

/** CTA fixo no rodapé do celular. Aparece quando nenhum CTA grande está na tela. */
export function StickyCta({ visible, href, price, label }: { visible: boolean; href: string; price: number; label: string }) {
  const ref = useRef<HTMLDivElement>(null)
  // React 18 não conhece a prop "inert": aplicamos direto no DOM para tirar o botão escondido do Tab.
  useEffect(() => { ref.current?.toggleAttribute('inert', !visible) }, [visible])
  return (
    <div
      ref={ref}
      className={`fixed inset-x-0 bottom-0 z-40 border-t-2 border-kraft bg-snow/95 px-4 pb-[max(.75rem,env(safe-area-inset-bottom))] pt-3 backdrop-blur
        transition-transform duration-300 md:hidden ${visible ? 'translate-y-0' : 'translate-y-full'}`}
      aria-hidden={!visible}
    >
      <div className="flex items-center gap-3">
        <p className="shrink-0 leading-tight">
          <span className="block text-[0.7rem] font-bold uppercase tracking-wide text-ink-soft">Kit completo</span>
          <span className="font-hand text-[1.9rem] leading-none text-berry">{formatBRL(price)}</span>
        </p>
        <CtaLink href={href} location="sticky" className="min-h-12 text-base">{label}</CtaLink>
      </div>
    </div>
  )
}
