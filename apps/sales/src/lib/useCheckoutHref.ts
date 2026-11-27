import { useMemo } from 'react'
import { buildCheckoutUrl } from './checkout'

export function useCheckoutHref(checkoutUrl: string): string {
  return useMemo(() => buildCheckoutUrl(checkoutUrl, window.location.search), [checkoutUrl])
}
