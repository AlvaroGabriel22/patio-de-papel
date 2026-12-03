import { useEffect, useState } from 'react'
import { api, type Page } from '../api'
import { Button, Card, PageTitle, Spinner } from '../components/ui'
import { dateTime, money } from '../format'

interface Entry { id: number; at: string; action: string; admin: string | null; ip: string | null; diff: Record<string, unknown> | null }

const LABELS: Record<string, string> = {
  login: 'Entrou no painel', logout: 'Saiu', totp_enrolled: 'Ativou o 2FA', login_failed_password: 'Senha errada',
  login_failed_totp: 'Código 2FA errado', account_locked: 'Conta bloqueada por 15 min', offer_update: 'Alterou a oferta',
  block_update: 'Alterou conteúdo', day_update: 'Alterou um dia', media_upload: 'Enviou arquivo', media_update: 'Editou descrição de arquivo',
  media_delete: 'Apagou arquivo', export_leads: 'Exportou leads', export_orders: 'Exportou vendas',
  admin_created_cli: 'Admin criado (SSH)', password_changed_cli: 'Senha trocada (SSH)', totp_reset_cli: '2FA zerado (SSH)', unlocked_cli: 'Desbloqueado (SSH)', whatsapp_settings: 'Alterou a recaptação do WhatsApp', whatsapp_token: 'Gerou token do conector', whatsapp_logout: 'Pediu para desvincular o WhatsApp',
  password_reset_requested: 'Pediu link de nova senha', password_reset_email: 'Trocou a senha pelo link do e-mail',
}

function Diff({ diff }: { diff: Record<string, unknown> | null }) {
  if (!diff) return null
  return (
    <ul className="mt-1 space-y-0.5 text-xs text-stone-600">
      {Object.entries(diff).map(([k, v]) => {
        const change = v as { from?: unknown; to?: unknown } | null
        const isChange = change !== null && typeof change === 'object' && 'to' in change
        const show = (x: unknown) => (k.endsWith('_cents') && typeof x === 'number' ? money(x) : typeof x === 'string' ? x : JSON.stringify(x))
        return (
          <li key={k} className="break-words">
            <span className="font-semibold">{k}:</span>{' '}
            {isChange ? <><s className="text-stone-400">{show(change.from)}</s> → {show(change.to)}</> : show(v)}
          </li>
        )
      })}
    </ul>
  )
}

export function AuditPage() {
  const [page, setPage] = useState(1)
  const [data, setData] = useState<Page<Entry> | null>(null)
  useEffect(() => { setData(null); api.get<Page<Entry>>(`/api/admin/audit?page=${page}`).then(setData) }, [page])
  const pages = data ? Math.max(1, Math.ceil(data.total / data.per_page)) : 1

  return (
    <div>
      <PageTitle sub="Tudo o que foi alterado no painel, por quem e quando.">Auditoria</PageTitle>
      <Card>
        {!data ? <Spinner /> : (
          <ol className="divide-y divide-stone-100">
            {data.items.map((e) => (
              <li key={e.id} className="flex flex-col gap-1 py-3 sm:flex-row sm:gap-4">
                <span className="w-32 shrink-0 text-xs text-stone-500">{dateTime(e.at)}</span>
                <div className="min-w-0 flex-1">
                  <p className="text-sm"><strong>{LABELS[e.action] ?? e.action}</strong> <span className="text-stone-500">· {e.admin ?? 'sistema'} · {e.ip}</span></p>
                  <Diff diff={e.diff} />
                </div>
              </li>
            ))}
          </ol>
        )}
        {pages > 1 && (
          <div className="mt-4 flex items-center justify-end gap-2 text-sm">
            <Button variant="secondary" disabled={page <= 1} onClick={() => setPage(page - 1)}>Anterior</Button>
            <span>{page} de {pages}</span>
            <Button variant="secondary" disabled={page >= pages} onClick={() => setPage(page + 1)}>Próxima</Button>
          </div>
        )}
      </Card>
    </div>
  )
}
