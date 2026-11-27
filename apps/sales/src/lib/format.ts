const brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' })

export const formatBRL = (cents: number): string => brl.format(cents / 100)

/** Divide em reais e centavos para exibir o preço grande ("R$ 19" + ",90"). */
export function splitBRL(cents: number): { whole: string; fraction: string } {
  const [whole = '', fraction = '00'] = formatBRL(cents).split(',')
  return { whole, fraction: `,${fraction}` }
}

export function discountPercent(price: number, compare: number | null): number | null {
  if (!compare || compare <= price) return null
  return Math.round((1 - price / compare) * 100)
}
