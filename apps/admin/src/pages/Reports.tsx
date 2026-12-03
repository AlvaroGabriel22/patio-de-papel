import { dateTime, money } from '../format'
import { ReportPage } from './ReportPage'

interface Lead {
  id: number; created_at: string; name: string | null; phone_e164: string | null; email: string | null
  source: string; consent_at: string | null; unsubscribed_at: string | null; utm_source: string | null; utm_campaign: string | null
  whatsapp_status: 'claimed' | 'sent' | 'failed' | 'unknown' | 'skipped' | 'cancelled' | null
}
interface Order {
  id: number; created_at: string; kiwify_order_id: string; status: string; amount_cents: number; product_name: string | null
  payment_method: string | null; name: string | null; email: string | null; phone: string | null; approved_at: string | null
  capi_sent_at: string | null; capi_error: string | null; utm_source: string | null; utm_campaign: string | null
}

const SOURCES = { popup: 'Popup (brinde)', checkout: 'Checkout', abandono: 'Abandono' }
const STATUSES = { compra_aprovada: 'Aprovada', pix_gerado: 'Pix gerado', boleto_gerado: 'Boleto gerado', compra_recusada: 'Recusada', compra_reembolsada: 'Reembolsada', chargeback: 'Chargeback' }
const utm = (s: string | null, c: string | null) => (s || c ? <span className="text-xs text-stone-600">{s ?? '—'}<br />{c ?? ''}</span> : '—')

export function LeadsPage() {
  return (
    <ReportPage<Lead>
      title="Leads"
      sub="Contatos do popup do brinde e de quem abandonou o checkout da Kiwify. A coluna Recaptação mostra o envio pelo WhatsApp."
      endpoint="/api/admin/leads"
      csvName="leads.csv"
      searchPlaceholder="Nome, telefone ou e-mail"
      filter={{ key: 'source', label: 'Origem', options: SOURCES }}
      columns={[
        { label: 'Data', render: (r) => dateTime(r.created_at), className: 'whitespace-nowrap' },
        { label: 'Nome', render: (r) => r.name ?? '—' },
        { label: 'Telefone', render: (r) => r.phone_e164 ?? '—', className: 'font-mono text-xs whitespace-nowrap' },
        { label: 'E-mail', render: (r) => r.email ?? '—' },
        { label: 'Origem', render: (r) => SOURCES[r.source as keyof typeof SOURCES] ?? r.source },
        { label: 'Consentimento', render: (r) => (r.unsubscribed_at ? <span className="text-red-700">saiu da lista</span> : r.consent_at ? dateTime(r.consent_at) : '—') },
        { label: 'Recaptação', render: (r) => <RecoveryStatus status={r.whatsapp_status} /> },
        { label: 'UTM', render: (r) => utm(r.utm_source, r.utm_campaign) },
      ]}
    />
  )
}

function RecoveryStatus({ status }: { status: Lead['whatsapp_status'] }) {
  if (!status) return <span className="text-xs text-stone-400">—</span>
  const map = { claimed: ['enviando', 'bg-amber-50 text-amber-800'], sent: ['enviada', 'bg-emerald-50 text-emerald-800'], failed: ['falhou', 'bg-red-50 text-red-800'],
    unknown: ['incerta', 'bg-orange-50 text-orange-800'], skipped: ['sem WhatsApp', 'bg-stone-100 text-stone-600'], cancelled: ['cancelada', 'bg-stone-100 text-stone-600'] } as const
  const [label, cls] = map[status]
  return <span className={`rounded px-1.5 py-0.5 text-xs font-semibold ${cls}`}>{label}</span>
}

export function OrdersPage() {
  return (
    <ReportPage<Order>
      title="Vendas"
      sub="Pedidos recebidos pelo webhook da Kiwify. A coluna Meta mostra se a venda foi enviada para a Conversions API."
      endpoint="/api/admin/orders"
      csvName="vendas.csv"
      searchPlaceholder="Pedido, e-mail ou telefone"
      filter={{ key: 'status', label: 'Status', options: STATUSES }}
      columns={[
        { label: 'Data', render: (r) => dateTime(r.created_at), className: 'whitespace-nowrap' },
        { label: 'Pedido', render: (r) => r.kiwify_order_id, className: 'font-mono text-xs' },
        { label: 'Status', render: (r) => STATUSES[r.status as keyof typeof STATUSES] ?? r.status },
        { label: 'Produto', render: (r) => r.product_name ?? '—' },
        { label: 'Valor', render: (r) => money(r.amount_cents), className: 'whitespace-nowrap text-right' },
        { label: 'Cliente', render: (r) => <span>{r.name ?? '—'}<br /><span className="text-xs text-stone-500">{r.email ?? ''}</span></span> },
        { label: 'Meta', render: (r) => r.status !== 'compra_aprovada' ? <span className="text-xs text-stone-400">—</span>
          : r.capi_sent_at ? <span className="rounded bg-emerald-50 px-1.5 py-0.5 text-xs font-semibold text-emerald-800">enviada</span>
          : <span className="rounded bg-red-50 px-1.5 py-0.5 text-xs font-semibold text-red-800" title={r.capi_error ?? ''}>pendente</span> },
        { label: 'UTM', render: (r) => utm(r.utm_source, r.utm_campaign) },
      ]}
    />
  )
}
