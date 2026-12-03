/**
 * Ponto único de eventos de rastreamento → Meta Pixel.
 * LGPD: nada é carregado nem enviado antes de o visitante aceitar os cookies (CookieBanner).
 * A compra (Purchase) é enviada pelo servidor (Conversions API), a partir do webhook da Kiwify.
 */
import { getConsent } from './consent'

export type TrackEvent = 'ViewContent' | 'InitiateCheckout' | 'Lead'

type Fbq = ((...args: unknown[]) => void) & { queue?: unknown[][]; callMethod?: (...a: unknown[]) => void; loaded?: boolean; version?: string; push?: unknown }
declare global {
  interface Window { fbq?: Fbq; _fbq?: Fbq }
}

let pixelId: string | null = null
const sentOnce = new Set<string>()

/** ID do Pixel da Meta é só número; um texto de exemplo (ex.: SEU_PIXEL_ID_AQUI) é ignorado: nada de banner nem Pixel quebrado. */
export function validPixelId(id: string | null | undefined): string | null {
  return id && /^\d{6,20}$/.test(id.trim()) ? id.trim() : null
}

/** Carrega o Pixel (uma vez) se houver ID e consentimento. Espera a página ficar ociosa para não atrasar a abertura. */
export function initPixel(id: string | null | undefined): void {
  if (!id || pixelId || getConsent() !== 'granted') return
  pixelId = id
  const w = window
  if (!w.fbq) {
    const fbq: Fbq = (...args: unknown[]) => { if (fbq.callMethod) fbq.callMethod(...args); else fbq.queue!.push(args) }
    fbq.queue = []
    fbq.loaded = true
    fbq.version = '2.0'
    fbq.push = fbq
    w.fbq = fbq
    w._fbq = fbq
    const load = () => {
      const s = document.createElement('script')
      s.async = true
      s.src = 'https://connect.facebook.net/en_US/fbevents.js'
      document.head.appendChild(s)
    }
    if ('requestIdleCallback' in w) (w as Window & { requestIdleCallback: (cb: () => void, o?: { timeout: number }) => void }).requestIdleCallback(load, { timeout: 3000 })
    else setTimeout(load, 1500)
  }
  w.fbq!('init', id)
  w.fbq!('track', 'PageView')
}

/** Envia um evento ao Pixel (se aceito). `once` evita repetir o mesmo evento na visita (ex.: ViewContent). */
export function track(event: TrackEvent, data: Record<string, unknown> = {}, opts: { once?: boolean } = {}): void {
  if (import.meta.env.DEV) console.debug('[track]', event, data)
  if (!pixelId || !window.fbq || getConsent() !== 'granted') return
  if (opts.once) {
    if (sentOnce.has(event)) return
    sentOnce.add(event)
  }
  window.fbq('track', event, data)
}

/** Só para testes. */
export function _resetTracking(): void {
  pixelId = null
  sentOnce.clear()
  delete window.fbq
  delete window._fbq
}
