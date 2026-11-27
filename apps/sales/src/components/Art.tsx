import type { ReactElement } from 'react'
/* Ilustrações em SVG com traço de giz de cera. Decorativas (aria-hidden). */

/** Filtro que deixa os traços tremidos, como crayon no papel. Renderizado uma vez no App. */
export function CrayonDefs() {
  return (
    <svg width="0" height="0" className="absolute" aria-hidden="true" focusable="false">
      <defs>
        <filter id="crayon" x="-5%" y="-5%" width="110%" height="110%">
          <feTurbulence type="fractalNoise" baseFrequency="0.8" numOctaves="2" seed="3" result="t" />
          <feDisplacementMap in="SourceGraphic" in2="t" scale="2.2" />
        </filter>
      </defs>
    </svg>
  )
}

/** Varal de luzinhas no topo da página. */
export function Garland({ className = '' }: { className?: string }) {
  const colors = ['#b42e27', '#f2b83c', '#2b6343', '#3f7fbf', '#b42e27', '#f2b83c', '#2b6343', '#3f7fbf', '#b42e27', '#f2b83c']
  return (
    <svg viewBox="0 0 400 40" preserveAspectRatio="none" className={className} aria-hidden="true">
      <path d="M0 6 Q 40 26 80 10 T 160 10 T 240 10 T 320 10 T 400 8" fill="none" stroke="#3a2a1f" strokeWidth="1.6" filter="url(#crayon)" />
      {colors.map((c, i) => {
        const x = 20 + i * 40
        const y = i % 2 === 0 ? 18 : 15
        return (
          <g key={i} transform={`translate(${x} ${y}) rotate(${i % 2 ? -12 : 10})`}>
            <rect x="-2.5" y="-3" width="5" height="4" rx="1" fill="#5e4a3b" />
            <ellipse cx="0" cy="7" rx="4.6" ry="6.6" fill={c} className={i % 3 === 0 ? 'twinkle' : ''} />
          </g>
        )
      })}
    </svg>
  )
}

export function Star({ className = '', fill = '#f2b83c' }: { className?: string; fill?: string }) {
  return (
    <svg viewBox="0 0 24 24" className={className} aria-hidden="true">
      <path d="M12 2.5l2.8 6.3 6.9.6-5.2 4.6 1.6 6.8L12 17.3l-6.1 3.5 1.6-6.8L2.3 9.4l6.9-.6z" fill={fill} stroke="#3a2a1f" strokeWidth="1.2" strokeLinejoin="round" filter="url(#crayon)" />
    </svg>
  )
}

/**
 * Mockup do kit (pilha de folhas + giz de cera) usado enquanto a foto real não é enviada pelo painel.
 * Não representa páginas reais do produto: é só a "capa" com o nome do kit.
 */
export function KitMockup({ className = '' }: { className?: string }) {
  return (
    <svg viewBox="0 0 320 240" className={className} role="img" aria-label="Ilustração do Kit Natal 20 Dias: folhas para imprimir e giz de cera">
      <g filter="url(#crayon)">
        {/* folhas de trás */}
        <rect x="70" y="30" width="150" height="196" rx="6" fill="#efe1c6" stroke="#a9824f" strokeWidth="1.5" transform="rotate(-9 145 128)" />
        <rect x="86" y="22" width="150" height="196" rx="6" fill="#f7eedc" stroke="#a9824f" strokeWidth="1.5" transform="rotate(5 161 120)" />
        {/* capa */}
        <rect x="80" y="16" width="156" height="204" rx="6" fill="#fffdf8" stroke="#3a2a1f" strokeWidth="2" />
        <rect x="92" y="28" width="132" height="180" rx="4" fill="none" stroke="#b42e27" strokeWidth="2" strokeDasharray="6 5" />
        {/* árvore */}
        <path d="M158 62 L130 108 H146 L124 142 H192 L170 108 H186 Z" fill="#2b6343" stroke="#1d4a31" strokeWidth="2" strokeLinejoin="round" />
        <rect x="152" y="142" width="12" height="12" fill="#a9824f" />
        <path d="M158 48l3.4 7.4 8 .7-6 5.3 1.8 7.8-7.2-4.2-7.2 4.2 1.8-7.8-6-5.3 8-.7z" fill="#f2b83c" stroke="#3a2a1f" strokeWidth="1.2" />
        <circle cx="146" cy="100" r="3.6" fill="#b42e27" />
        <circle cx="168" cy="92" r="3.6" fill="#f2b83c" />
        <circle cx="140" cy="132" r="3.6" fill="#f2b83c" />
        <circle cx="176" cy="128" r="3.6" fill="#b42e27" />
        <circle cx="158" cy="118" r="3.6" fill="#3f7fbf" />
      </g>
      <text x="158" y="180" textAnchor="middle" fontFamily="Caveat Brush, cursive" fontSize="24" fill="#b42e27">Kit de Natal</text>
      <text x="158" y="200" textAnchor="middle" fontFamily="Caveat Brush, cursive" fontSize="14.5" fill="#3a2a1f">20 dias de atividades</text>
      {/* giz de cera */}
      <g transform="rotate(-28 250 196)" filter="url(#crayon)">
        <rect x="200" y="186" width="92" height="20" rx="4" fill="#b42e27" />
        <rect x="214" y="186" width="50" height="20" fill="#8f201b" />
        <path d="M292 186 L308 196 L292 206 Z" fill="#b42e27" />
      </g>
      <g transform="rotate(14 54 200)" filter="url(#crayon)">
        <rect x="14" y="192" width="84" height="18" rx="4" fill="#2b6343" />
        <rect x="28" y="192" width="44" height="18" fill="#1d4a31" />
        <path d="M14 192 L0 201 L14 210 Z" fill="#2b6343" />
      </g>
    </svg>
  )
}

const iconPaths: Record<string, ReactElement> = {
  hand: <path d="M9 21c-3-1-5-4-5-7v-3a1.5 1.5 0 013 0v2V5a1.5 1.5 0 013 0v6V3.5a1.5 1.5 0 013 0V11 5a1.5 1.5 0 013 0v7l1.2-1.6a1.6 1.6 0 012.6 1.8L17 19c-1 1.5-2.5 2.3-4.3 2.3z" />,
  puzzle: <path d="M4 8h4a2 2 0 114 0h4v4a2 2 0 110 4v4h-4a2 2 0 10-4 0H4v-4a2 2 0 100-4z" />,
  heart: <path d="M12 20s-7-4.4-8.6-9C2.3 7.7 4.5 5 7.3 5c2 0 3.4 1.2 4.7 3 1.3-1.8 2.7-3 4.7-3 2.8 0 5 2.7 3.9 6-1.6 4.6-8.6 9-8.6 9z" />,
  palette: <path d="M12 3a9 9 0 100 18c1.2 0 1.8-.8 1.8-1.7 0-1.3-1.1-1.6-1.1-2.8 0-1 .8-1.6 1.8-1.6H17a4 4 0 004-4c0-4.4-4-7.9-9-7.9zM7.5 12a1.3 1.3 0 110-.1zM10 7.5a1.3 1.3 0 110-.1zM15 7.5a1.3 1.3 0 110-.1z" />,
}

export function SkillIcon({ name }: { name: string }) {
  if (name === 'numbers' || name === 'letters') {
    return (
      <span className="font-hand text-2xl leading-none text-berry" aria-hidden="true">
        {name === 'numbers' ? '123' : 'ABC'}
      </span>
    )
  }
  return (
    <svg viewBox="0 0 24 24" className="h-8 w-8" aria-hidden="true">
      <g fill="none" stroke="#b42e27" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" filter="url(#crayon)">
        {iconPaths[name] ?? iconPaths.palette}
      </g>
    </svg>
  )
}
