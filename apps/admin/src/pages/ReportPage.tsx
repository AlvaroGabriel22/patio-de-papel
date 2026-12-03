import { useCallback, useEffect, useState } from 'react'
import { api, type Page } from '../api'
import { Button, Card, inputCls, PageTitle, Spinner, useToast } from '../components/ui'

export interface Column<T> { label: string; render: (row: T) => React.ReactNode; className?: string }

interface Props<T> {
  title: string
  sub?: string
  endpoint: string
  csvName: string
  columns: Column<T>[]
  filter?: { key: string; label: string; options: Record<string, string> }
  searchPlaceholder: string
}

/** Lista com busca, filtro, período, paginação e exportação CSV (Leads e Vendas). */
export function ReportPage<T extends { id: number }>({ title, sub, endpoint, csvName, columns, filter, searchPlaceholder }: Props<T>) {
  const toast = useToast()
  const [q, setQ] = useState({ q: '', filter: '', from: '', to: '' })
  const [applied, setApplied] = useState(q)
  const [page, setPage] = useState(1)
  const [data, setData] = useState<Page<T> | null>(null)

  const params = useCallback((extra: Record<string, string> = {}) => {
    const p = new URLSearchParams()
    if (applied.q) p.set('q', applied.q)
    if (filter && applied.filter) p.set(filter.key, applied.filter)
    if (applied.from) p.set('from', applied.from)
    if (applied.to) p.set('to', applied.to)
    for (const [k, v] of Object.entries(extra)) p.set(k, v)
    return p.toString()
  }, [applied, filter])

  useEffect(() => {
    setData(null)
    api.get<Page<T>>(`${endpoint}?${params({ page: String(page) })}`).then(setData).catch((e: Error) => toast('error', e.message))
  }, [endpoint, params, page, toast])

  const pages = data ? Math.max(1, Math.ceil(data.total / data.per_page)) : 1

  return (
    <div className="space-y-5">
      <PageTitle sub={sub}>{title}</PageTitle>
      <Card>
        <form className="grid gap-3 sm:grid-cols-[1fr_auto_auto_auto_auto]" onSubmit={(e) => { e.preventDefault(); setPage(1); setApplied(q) }}>
          <input aria-label="Buscar" placeholder={searchPlaceholder} className={inputCls()} value={q.q} onChange={(e) => setQ({ ...q, q: e.target.value })} />
          {filter && (
            <select aria-label={filter.label} className={inputCls()} value={q.filter} onChange={(e) => setQ({ ...q, filter: e.target.value })}>
              <option value="">{filter.label}: todos</option>
              {Object.entries(filter.options).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </select>
          )}
          <input aria-label="De" type="date" className={inputCls()} value={q.from} onChange={(e) => setQ({ ...q, from: e.target.value })} />
          <input aria-label="Até" type="date" className={inputCls()} value={q.to} onChange={(e) => setQ({ ...q, to: e.target.value })} />
          <Button type="submit">Filtrar</Button>
        </form>
      </Card>

      <Card
        title={data ? `${data.total} registro${data.total === 1 ? '' : 's'}` : ' '}
        actions={<Button variant="secondary" disabled={!data?.total} onClick={() => api.download(`${endpoint}?${params({ format: 'csv' })}`, csvName).catch((e: Error) => toast('error', e.message))}>Exportar CSV</Button>}
      >
        {!data ? <Spinner /> : data.items.length === 0 ? (
          <p className="py-8 text-center text-sm text-stone-500">Nenhum registro encontrado.</p>
        ) : (
          <div className="-mx-5 overflow-x-auto">
            <table className="w-full min-w-[640px] text-left text-sm">
              <thead className="border-y border-stone-200 bg-stone-50 text-xs uppercase tracking-wide text-stone-500">
                <tr>{columns.map((c) => <th key={c.label} scope="col" className={`px-5 py-2 font-semibold ${c.className ?? ''}`}>{c.label}</th>)}</tr>
              </thead>
              <tbody className="divide-y divide-stone-100">
                {data.items.map((row) => (
                  <tr key={row.id} className="hover:bg-stone-50">
                    {columns.map((c) => <td key={c.label} className={`px-5 py-2.5 align-top ${c.className ?? ''}`}>{c.render(row)}</td>)}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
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
