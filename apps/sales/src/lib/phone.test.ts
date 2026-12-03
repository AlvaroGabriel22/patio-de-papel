import { describe, expect, it } from 'vitest'
import { looksLikeMobile, maskPhone } from './phone'

describe('maskPhone', () => {
  it('formata enquanto digita', () => {
    expect(maskPhone('1')).toBe('(1')
    expect(maskPhone('119')).toBe('(11) 9')
    expect(maskPhone('1198765')).toBe('(11) 9876-5')
    expect(maskPhone('11987654321')).toBe('(11) 98765-4321')
  })
  it('remove +55 colado e limita a 11 dígitos', () => {
    expect(maskPhone('+55 11 98765-4321')).toBe('(11) 98765-4321')
    expect(maskPhone('119876543219999')).toBe('(11) 98765-4321')
  })
  it('reconhece celular', () => {
    expect(looksLikeMobile('(11) 98765-4321')).toBe(true)
    expect(looksLikeMobile('(11) 3456-7890')).toBe(false)
    expect(looksLikeMobile('(11) 9876')).toBe(false)
  })
})
