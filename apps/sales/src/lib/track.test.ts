import { beforeEach, describe, expect, it } from 'vitest'
import { setConsent } from './consent'
import { _resetTracking, initPixel, track, validPixelId } from './track'

const calls = () => (window.fbq?.queue ?? []).map((a) => a.slice(0, 2))

describe('Pixel com consentimento (LGPD)', () => {
  beforeEach(() => {
    _resetTracking()
    window.localStorage.clear()
    document.head.innerHTML = ''
  })

  it('sem resposta ao banner: não carrega nada', () => {
    initPixel('123')
    track('InitiateCheckout')
    expect(window.fbq).toBeUndefined()
  })

  it('recusou: não carrega nada', () => {
    setConsent('denied')
    initPixel('123')
    track('InitiateCheckout')
    expect(window.fbq).toBeUndefined()
  })

  it('aceitou: init + PageView e depois os eventos', () => {
    setConsent('granted')
    initPixel('123')
    track('ViewContent', { content_name: 'dia_1' }, { once: true })
    track('ViewContent', { content_name: 'dia_2' }, { once: true })
    track('InitiateCheckout')
    expect(calls()).toEqual([['init', '123'], ['track', 'PageView'], ['track', 'ViewContent'], ['track', 'InitiateCheckout']])
  })

  it('sem ID do Pixel configurado: nada', () => {
    setConsent('granted')
    initPixel(null)
    track('InitiateCheckout')
    expect(window.fbq).toBeUndefined()
  })

  it('ID de exemplo ou inválido é ignorado; ID numérico passa', () => {
    expect(validPixelId('SEU_PIXEL_ID_AQUI')).toBeNull()
    expect(validPixelId('')).toBeNull()
    expect(validPixelId(null)).toBeNull()
    expect(validPixelId(' 1234567890123456 ')).toBe('1234567890123456')
  })
})
