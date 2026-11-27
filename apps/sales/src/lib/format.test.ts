import { describe, expect, it } from 'vitest'
import { discountPercent, formatBRL, splitBRL } from './format'

describe('format', () => {
  it('formata reais', () => {
    expect(formatBRL(1990).replace(/\s/g, ' ')).toBe('R$ 19,90')
    expect(splitBRL(4700).fraction).toBe(',00')
  })
  it('calcula desconto só quando há âncora maior', () => {
    expect(discountPercent(1990, 4700)).toBe(58)
    expect(discountPercent(1990, null)).toBeNull()
    expect(discountPercent(1990, 1990)).toBeNull()
  })
})
