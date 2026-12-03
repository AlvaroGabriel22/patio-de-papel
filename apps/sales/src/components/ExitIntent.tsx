import { lazy, Suspense, useEffect, useState } from 'react'
import type { PopupData } from './LeadPopup'

// O formulário só é baixado quando o popup vai abrir (não pesa no carregamento da página).
const LeadPopup = lazy(() => import('./LeadPopup'))

const SESSION_KEY = 'kn_popup_shown'
const MOBILE_DELAY_MS = 25_000
const SCROLL_RATIO = 0.6
/** No desktop, ignora saídas nos primeiros segundos (o visitante ainda está chegando). */
const DESKTOP_ARM_MS = 4_000

function alreadyShown(): boolean {
  try { return window.sessionStorage.getItem(SESSION_KEY) === '1' } catch { return false }
}
function markShown(): void {
  try { window.sessionStorage.setItem(SESSION_KEY, '1') } catch { /* modo privado */ }
}

/**
 * Popup do brinde, 1x por sessão.
 * Desktop: mouse sai pelo topo da janela. Celular: 25 s na página ou 60% de rolagem.
 * Nunca abre por cima de outro diálogo (ex.: prévia de um dia do calendário): espera ele fechar.
 */
export function ExitIntent({ data }: { data: PopupData | null }) {
  const [open, setOpen] = useState(false)
  const enabled = !!data && data.enabled === 'sim'

  useEffect(() => {
    if (!enabled || alreadyShown()) return
    let fired = false
    let waitTimer = 0

    const fire = () => {
      if (fired) return
      if (document.querySelector('dialog[open]')) {
        window.clearTimeout(waitTimer)
        waitTimer = window.setTimeout(fire, 1000)
        return
      }
      fired = true
      markShown()
      setOpen(true)
      cleanup()
    }

    const desktop = window.matchMedia('(hover: hover) and (pointer: fine)').matches
    const start = Date.now()
    const onMouseOut = (e: MouseEvent) => {
      if (!e.relatedTarget && e.clientY <= 0 && Date.now() - start > DESKTOP_ARM_MS) fire()
    }
    const onScroll = () => {
      const max = document.documentElement.scrollHeight - window.innerHeight
      if (max > 0 && window.scrollY / max >= SCROLL_RATIO) fire()
    }
    let timer = 0
    if (desktop) {
      document.addEventListener('mouseout', onMouseOut)
    } else {
      timer = window.setTimeout(fire, MOBILE_DELAY_MS)
      window.addEventListener('scroll', onScroll, { passive: true })
    }
    function cleanup() {
      document.removeEventListener('mouseout', onMouseOut)
      window.removeEventListener('scroll', onScroll)
      window.clearTimeout(timer)
    }
    return () => { cleanup(); window.clearTimeout(waitTimer) }
  }, [enabled])

  if (!open || !data) return null
  return (
    <Suspense fallback={null}>
      <LeadPopup data={data} onClose={() => setOpen(false)} />
    </Suspense>
  )
}
