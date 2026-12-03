/** Máscara de celular brasileiro enquanto digita: (11) 98765-4321. Ignora +55 colado. */
export function maskPhone(input: string): string {
  let d = input.replace(/\D/g, '')
  if (d.length > 11 && d.startsWith('55')) d = d.slice(2)
  d = d.slice(0, 11)
  if (d.length === 0) return ''
  if (d.length <= 2) return `(${d}`
  if (d.length <= 6) return `(${d.slice(0, 2)}) ${d.slice(2)}`
  if (d.length <= 10) return `(${d.slice(0, 2)}) ${d.slice(2, 6)}-${d.slice(6)}`
  return `(${d.slice(0, 2)}) ${d.slice(2, 7)}-${d.slice(7)}`
}

/** Checagem rápida no navegador (a validação de verdade é no servidor). */
export function looksLikeMobile(masked: string): boolean {
  const d = masked.replace(/\D/g, '')
  return d.length === 11 && d[2] === '9' && Number(d.slice(0, 2)) >= 11
}
