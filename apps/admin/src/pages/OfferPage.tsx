import { useEffect, useState } from 'react'
import { api, ApiError, type Offer } from '../api'
import { Button, Card, Field, inputCls, PageTitle, Spinner, useToast } from '../components/ui'
import { dateTime, formatMoneyInput, isoToLocalInput, localInputToIso, money, parseMoney } from '../format'

export function OfferPage() {
  const toast = useToast()
  const [offer, setOffer] = useState<Offer | null>(null)
  const [form, setForm] = useState({ title: '', price: '', compare: '', discount: true, checkout: '', countdown: '', active: true })
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [saving, setSaving] = useState(false)

  const load = (o: Offer) => {
    setOffer(o)
    setForm({
      title: o.title,
      price: formatMoneyInput(o.price_cents),
      compare: formatMoneyInput(o.compare_cents),
      discount: o.discount_enabled,
      checkout: o.checkout_url,
      countdown: isoToLocalInput(o.countdown_until),
      active: o.active,
    })
  }
  useEffect(() => { api.get<Offer>('/api/admin/offer').then(load) }, [])

  if (!offer) return <Spinner />

  const price = parseMoney(form.price)
  const compare = parseMoney(form.compare)
  const off = form.discount && price && compare && compare > price ? Math.round((1 - price / compare) * 100) : null
  const notKiwify = (() => { try { return !new URL(form.checkout).hostname.endsWith('kiwify.com.br') } catch { return false } })()

  async function save(e: React.FormEvent) {
    e.preventDefault()
    const local: Record<string, string> = {}
    if (price === null || Number.isNaN(price)) local.price_cents = 'Informe o preço, ex.: 19,90'
    if (Number.isNaN(compare)) local.compare_cents = 'Valor inválido, ex.: 47,00'
    if (Object.keys(local).length) return setErrors(local)

    setSaving(true)
    setErrors({})
    try {
      const saved = await api.put<Offer>('/api/admin/offer', {
        title: form.title,
        price_cents: price,
        compare_cents: compare,
        discount_enabled: form.discount,
        checkout_url: form.checkout,
        countdown_until: localInputToIso(form.countdown),
        active: form.active,
      })
      load(saved)
      toast('ok', 'Oferta salva. O site atualiza em até 1 minuto.')
    } catch (err) {
      const apiErr = err as ApiError
      setErrors(apiErr.fields ?? {})
      toast('error', apiErr.message)
    } finally {
      setSaving(false)
    }
  }

  return (
    <form onSubmit={save} className="space-y-5">
      <PageTitle sub={`Última alteração: ${dateTime(offer.updated_at)}`}>Oferta</PageTitle>

      <Card title="Produto e preço">
        <div className="grid gap-4 sm:grid-cols-2">
          <div className="sm:col-span-2">
            <Field label="Nome do produto" error={errors.title} htmlFor="title">
              <input id="title" className={inputCls(errors.title)} value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} />
            </Field>
          </div>
          <Field label="Preço (R$)" error={errors.price_cents} htmlFor="price" help="Valor cobrado no checkout. Confira se é o mesmo da Kiwify.">
            <input id="price" inputMode="decimal" className={inputCls(errors.price_cents)} value={form.price} onChange={(e) => setForm({ ...form, price: e.target.value })} placeholder="19,90" />
          </Field>
          <Field label='Preço "de" (R$)' error={errors.compare_cents} htmlFor="compare" help="Aparece riscado ao lado do preço.">
            <input id="compare" inputMode="decimal" className={inputCls(errors.compare_cents)} value={form.compare} onChange={(e) => setForm({ ...form, compare: e.target.value })} placeholder="47,00" />
          </Field>
          <label className="flex items-center gap-2 text-sm font-semibold sm:col-span-2">
            <input type="checkbox" className="h-4 w-4 accent-red-700" checked={form.discount} onChange={(e) => setForm({ ...form, discount: e.target.checked })} />
            Mostrar desconto (preço "de" riscado e selo de %)
          </label>
        </div>
        <p className="mt-4 rounded-lg bg-stone-50 p-3 text-sm text-stone-700">
          Na página: {off ? <><s>{money(compare)}</s> por </> : null}
          <strong>{price && !Number.isNaN(price) ? money(price) : '—'}</strong>{off ? ` (−${off}%)` : ''}
        </p>
      </Card>

      <Card title="Checkout e contador">
        <div className="grid gap-4 sm:grid-cols-2">
          <div className="sm:col-span-2">
            <Field label="Link do checkout" error={errors.checkout_url} htmlFor="checkout" help={notKiwify ? '⚠ Este link não é da Kiwify. Confira antes de salvar.' : 'Os UTMs do anúncio são repassados automaticamente.'}>
              <input id="checkout" type="url" className={inputCls(errors.checkout_url)} value={form.checkout} onChange={(e) => setForm({ ...form, checkout: e.target.value })} placeholder="https://pay.kiwify.com.br/..." />
            </Field>
          </div>
          <Field label="Contador termina em (horário de Brasília)" error={errors.countdown_until} htmlFor="countdown" help="Vazio = sem contador. Quando a data passa, o contador some sozinho.">
            <input id="countdown" type="datetime-local" className={inputCls(errors.countdown_until)} value={form.countdown} onChange={(e) => setForm({ ...form, countdown: e.target.value })} />
          </Field>
        </div>
      </Card>

      <Card title="Status">
        <label className="flex items-center gap-2 text-sm font-semibold">
          <input type="checkbox" className="h-4 w-4 accent-red-700" checked={form.active} onChange={(e) => setForm({ ...form, active: e.target.checked })} />
          Oferta ativa
        </label>
        {!form.active && <p className="mt-2 text-sm text-red-700">Desativada, a página mostra "Oferta encerrada" e some o botão de compra.</p>}
      </Card>

      <div className="sticky bottom-0 -mx-4 flex justify-end border-t border-stone-200 bg-stone-50/95 px-4 py-3 backdrop-blur">
        <Button type="submit" disabled={saving}>{saving ? 'Salvando…' : 'Salvar oferta'}</Button>
      </div>
    </form>
  )
}
