/**
 * Ponto único de eventos de rastreamento.
 * S4 liga isto ao Meta Pixel (PageView, ViewContent no calendário, InitiateCheckout no CTA).
 */
export type TrackEvent = 'ViewContent' | 'InitiateCheckout'

export function track(event: TrackEvent, data: Record<string, unknown> = {}): void {
  if (import.meta.env.DEV) console.debug('[track]', event, data)
}
