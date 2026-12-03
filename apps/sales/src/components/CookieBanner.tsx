import { useState } from 'react'
import { getConsent, setConsent } from '../lib/consent'
import { initPixel } from '../lib/track'

/** Banner simples de cookies. Só aparece se houver Pixel configurado e o visitante ainda não escolheu. */
export function CookieBanner({ pixelId }: { pixelId: string | null }) {
  const [open, setOpen] = useState(() => !!pixelId && getConsent() === null)
  if (!open || !pixelId) return null
  const choose = (v: 'granted' | 'denied') => {
    setConsent(v)
    if (v === 'granted') initPixel(pixelId)
    setOpen(false)
  }
  return (
    <div role="region" aria-label="Aviso de cookies"
      className="fixed inset-x-3 bottom-[5.5rem] z-50 rounded-2xl border-2 border-kraft bg-snow p-3.5 shadow-[0_10px_30px_-10px_rgba(58,42,31,.45)] sm:inset-x-auto sm:bottom-4 sm:left-4 sm:max-w-sm md:bottom-4">
      <p className="text-sm leading-snug text-ink-soft">
        Usamos cookies para medir o resultado dos nossos anúncios. Você pode aceitar ou recusar.
      </p>
      <div className="mt-2.5 flex gap-2">
        <button type="button" onClick={() => choose('granted')} className="flex-1 rounded-xl bg-pine px-3 py-2 text-sm font-extrabold text-snow hover:bg-pine-dark">Aceitar</button>
        <button type="button" onClick={() => choose('denied')} className="flex-1 rounded-xl border-2 border-kraft px-3 py-2 text-sm font-extrabold text-ink hover:bg-paper-2">Recusar</button>
      </div>
    </div>
  )
}
