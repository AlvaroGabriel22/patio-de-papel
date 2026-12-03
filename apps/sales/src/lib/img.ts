/**
 * Imagens da campanha publicadas com o site (/img/nome-300.webp) têm versões em mais de uma largura.
 * Monta o srcset para o navegador escolher a menor que fica nítida na tela.
 */
const VARIANTS: Record<string, number[]> = {
  capa: [300, 420, 600],
  miolo: [280, 560],
  momento: [360, 720],
  'hero-kits': [480, 600, 960],
}

export function srcSet(url: string | null | undefined): string | undefined {
  const m = url ? /^\/img\/(capa|miolo|momento|hero-kits)(.*)-(\d+)\.webp$/.exec(url) : null
  if (!m) return undefined
  const [, kind, rest] = m
  return VARIANTS[kind!]!.map((w) => `/img/${kind}${rest}-${w}.webp ${w}w`).join(', ')
}
