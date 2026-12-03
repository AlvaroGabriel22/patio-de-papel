import { describe, expect, it } from 'vitest'
import { srcSet } from './img'

describe('srcSet', () => {
  it('monta as larguras das imagens da campanha', () => {
    expect(srcSet('/img/capa-o-natal-de-jesus-300.webp')).toBe('/img/capa-o-natal-de-jesus-300.webp 300w, /img/capa-o-natal-de-jesus-420.webp 420w, /img/capa-o-natal-de-jesus-600.webp 600w')
    expect(srcSet('/img/hero-kits-480.webp')).toBe('/img/hero-kits-480.webp 480w, /img/hero-kits-600.webp 600w, /img/hero-kits-960.webp 960w')
  })
  it('imagens enviadas pelo painel ficam como estão', () => {
    expect(srcSet('/api/public/media/abc.webp')).toBeUndefined()
    expect(srcSet(null)).toBeUndefined()
  })
})
