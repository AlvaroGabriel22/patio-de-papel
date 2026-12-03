const brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' })
export const money = (cents: number | null | undefined) => (cents == null ? '—' : brl.format(cents / 100))

const dt = new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short', timeZone: 'America/Sao_Paulo' })
export const dateTime = (iso: string | null | undefined) => (iso ? dt.format(new Date(iso)) : '—')

export const bytes = (n: number) => (n < 1024 * 1024 ? `${Math.round(n / 1024)} KB` : `${(n / 1024 / 1024).toFixed(1)} MB`)

/** "19,90" → 1990. Aceita "R$ 1.234,56". Devolve null se vazio, NaN se inválido. */
export function parseMoney(input: string): number | null {
  const s = input.replace(/[R$\s.]/g, '').replace(',', '.')
  if (s === '') return null
  return /^\d+(\.\d{1,2})?$/.test(s) ? Math.round(parseFloat(s) * 100) : NaN
}
export const formatMoneyInput = (cents: number | null) => (cents == null ? '' : (cents / 100).toFixed(2).replace('.', ','))

/** O Brasil não tem horário de verão desde 2019: Brasília = UTC−3 fixo. */
export function isoToLocalInput(iso: string | null): string {
  if (!iso) return ''
  const d = new Date(new Date(iso).getTime() - 3 * 3600 * 1000)
  return d.toISOString().slice(0, 16)
}
export const localInputToIso = (v: string) => (v ? `${v}:00-03:00` : null)
