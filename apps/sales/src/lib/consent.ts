/** Escolha do visitante sobre cookies de medição (Pixel da Meta). Guardada só no navegador dele. */
export type Consent = 'granted' | 'denied'
const KEY = 'kn_cookie_consent'

export function getConsent(): Consent | null {
  try {
    const v = window.localStorage.getItem(KEY)
    return v === 'granted' || v === 'denied' ? v : null
  } catch {
    return null
  }
}

export function setConsent(v: Consent): void {
  try { window.localStorage.setItem(KEY, v) } catch { /* modo privado: vale só para esta visita */ }
}
