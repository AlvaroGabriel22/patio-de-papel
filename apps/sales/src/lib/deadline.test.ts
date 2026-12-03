import { describe, expect, it } from 'vitest'
import { parseDeadline } from '../components/Pricing'

describe('prazo do contador', () => {
  it('ISO com Z ou com fuso: mesmo instante', () => {
    expect(parseDeadline('2026-12-25T02:59:00Z')).toBe(parseDeadline('2026-12-24T23:59:00-03:00'))
    expect(parseDeadline('2026-12-24T22:59:00-04:00')).toBe(Date.UTC(2026, 11, 25, 2, 59))
  })
  it('texto que cada navegador lê de um jeito: inválido (contador some)', () => {
    for (const bad of ['Thu 2026-12-24 10:59 PM (UTC-04:00)', '2026-12-24 23:59', '24/12/2026', '', null]) {
      expect(Number.isNaN(parseDeadline(bad))).toBe(true)
    }
  })
})
