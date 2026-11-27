import { describe, expect, it } from 'vitest'
import { buildCheckoutUrl } from './checkout'

describe('buildCheckoutUrl', () => {
  const base = 'https://pay.kiwify.com.br/abc123'

  it('repassa os UTMs da página', () => {
    const out = new URL(buildCheckoutUrl(base, '?utm_source=facebook&utm_campaign=natal&utm_content=video1'))
    expect(out.searchParams.get('utm_source')).toBe('facebook')
    expect(out.searchParams.get('utm_campaign')).toBe('natal')
    expect(out.searchParams.get('utm_content')).toBe('video1')
  })

  it('repassa src e sck da Kiwify e o fbclid', () => {
    const out = new URL(buildCheckoutUrl(base, '?src=ads&sck=x1&fbclid=IwAR'))
    expect(out.searchParams.get('src')).toBe('ads')
    expect(out.searchParams.get('sck')).toBe('x1')
    expect(out.searchParams.get('fbclid')).toBe('IwAR')
  })

  it('ignora parâmetros que não são de rastreamento', () => {
    const out = new URL(buildCheckoutUrl(base, '?utm_source=fb&redirect=https://mal.com'))
    expect(out.searchParams.has('redirect')).toBe(false)
  })

  it('mantém parâmetros que já estão no checkout e prioriza os da página', () => {
    const out = new URL(buildCheckoutUrl(`${base}?coupon=NATAL&utm_source=antigo`, '?utm_source=novo'))
    expect(out.searchParams.get('coupon')).toBe('NATAL')
    expect(out.searchParams.get('utm_source')).toBe('novo')
  })

  it('sem UTMs devolve o link original', () => {
    expect(buildCheckoutUrl(base, '')).toBe(base)
  })

  it('bloqueia esquemas perigosos', () => {
    expect(buildCheckoutUrl('javascript:alert(1)', '?utm_source=x')).toBe('#')
  })
})
