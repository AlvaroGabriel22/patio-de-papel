import type { Block, Offer } from '../types'

/** Mesma URL e modo do <link rel="preload"> do index.html, para o navegador reaproveitar a resposta. */
const OFFER_URL = '/api/public/offer'

export type OfferResult = { offer: Offer; stale: boolean } | { offer: null; closed: true }

export async function loadOffer(): Promise<OfferResult> {
  try {
    const res = await fetch(OFFER_URL, { mode: 'cors', credentials: 'same-origin' })
    // 404 = oferta desativada no painel. Não usar a cópia local, senão o botão de compra continuaria no ar.
    if (res.status === 404) return { offer: null, closed: true }
    if (!res.ok) throw new Error(`HTTP ${res.status}`)
    return { offer: (await res.json()) as Offer, stale: false }
  } catch (err) {
    // API fora do ar: mostra a última cópia gerada no build para não perder o clique do anúncio.
    console.warn('[offer] usando cópia local', err)
    const fallback = (await import('../fallback-offer.json')).default as unknown as Offer
    return { offer: fallback, stale: true }
  }
}

export function block<T>(offer: Offer, type: string): T | null {
  const b: Block | undefined = offer.blocks.find((x) => x.type === type)
  return b ? (b.data as T) : null
}

/**
 * Espera as fontes (já em preload) por no máximo `ms` antes do primeiro render,
 * para a troca de fonte não empurrar o layout (CLS).
 */
export function fontsReady(ms = 800): Promise<void> {
  const fonts = document.fonts
  if (!fonts) return Promise.resolve()
  const load = Promise.all([fonts.load('400 1em "Caveat Brush"'), fonts.load('400 1em "Nunito Variable"'), fonts.load('800 1em "Nunito Variable"')])
  return Promise.race([load.then(() => undefined), new Promise<void>((r) => setTimeout(r, ms))]).catch(() => undefined)
}
