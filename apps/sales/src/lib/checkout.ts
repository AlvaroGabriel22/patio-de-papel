/** Parâmetros de rastreamento repassados da URL da página para o checkout da Kiwify. */
export const PASSTHROUGH_PARAMS = [
  'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'utm_id',
  'src', 'sck', 'fbclid',
] as const

/**
 * Junta os UTMs da página ao link do checkout. Os parâmetros da página têm prioridade
 * sobre os que já estiverem no checkout_url (o anúncio é a origem mais recente).
 */
export function buildCheckoutUrl(checkoutUrl: string, pageSearch: string): string {
  let url: URL
  try {
    url = new URL(checkoutUrl)
  } catch {
    return checkoutUrl
  }
  if (url.protocol !== 'https:' && url.protocol !== 'http:') return '#'
  const page = new URLSearchParams(pageSearch)
  for (const key of PASSTHROUGH_PARAMS) {
    const value = page.get(key)
    if (value) url.searchParams.set(key, value.slice(0, 200))
  }
  return url.toString()
}
