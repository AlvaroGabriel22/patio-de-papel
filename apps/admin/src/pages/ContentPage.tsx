import { useEffect, useState } from 'react'
import { api, ApiError, type Block, type BlockSchema } from '../api'
import { SchemaForm } from '../components/SchemaForm'
import { Button, Card, PageTitle, Spinner, useToast } from '../components/ui'

function BlockEditor({ block, schema, onSaved }: { block: Block; schema: BlockSchema; onSaved: (b: Block) => void }) {
  const toast = useToast()
  const [data, setData] = useState(block.data)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [saving, setSaving] = useState(false)
  const dirty = JSON.stringify(data) !== JSON.stringify(block.data)

  async function save() {
    setSaving(true)
    setErrors({})
    try {
      const r = await api.put<{ data: Block['data'] }>(`/api/admin/blocks/${block.id}`, { data })
      setData(r.data)
      onSaved({ ...block, data: r.data })
      toast('ok', `"${schema.label}" salvo. O site atualiza em até 1 minuto.`)
    } catch (err) {
      const e = err as ApiError
      setErrors(e.fields ?? {})
      toast('error', e.message)
    } finally {
      setSaving(false)
    }
  }

  return (
    <Card
      title={<>{schema.label}{dirty && <span className="ml-2 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-800">não salvo</span>}</>}
      actions={<div className="flex gap-2">
        {dirty && <Button variant="ghost" onClick={() => { setData(block.data); setErrors({}) }}>Descartar</Button>}
        <Button onClick={save} disabled={!dirty || saving}>{saving ? 'Salvando…' : 'Salvar'}</Button>
      </div>}
    >
      {schema.help && <p className="mb-4 rounded-lg bg-stone-50 p-3 text-sm text-stone-600">{schema.help}</p>}
      <SchemaForm fields={schema.fields} value={data} onChange={setData} errors={errors} idPrefix={`b${block.id}`} />
    </Card>
  )
}

export function ContentPage() {
  const [state, setState] = useState<{ schema: Record<string, BlockSchema>; blocks: Block[] } | null>(null)
  const [openId, setOpenId] = useState<number | null>(null)
  useEffect(() => { api.get<{ schema: Record<string, BlockSchema>; blocks: Block[] }>('/api/admin/blocks').then(setState) }, [])
  if (!state) return <Spinner />

  return (
    <div>
      <PageTitle sub="Textos de cada seção da página, na ordem em que aparecem.">Conteúdo</PageTitle>
      <div className="space-y-3">
        {state.blocks.map((b) => {
          const schema = state.schema[b.type]
          if (!schema) return null
          const open = openId === b.id
          return (
            <div key={b.id}>
              <button
                type="button"
                onClick={() => setOpenId(open ? null : b.id)}
                aria-expanded={open}
                className={`flex w-full items-center justify-between rounded-xl border px-5 py-3.5 text-left font-semibold ${open ? 'rounded-b-none border-red-200 bg-red-50' : 'border-stone-200 bg-white hover:bg-stone-50'}`}
              >
                {schema.label}
                <span className="text-stone-400">{open ? '▴' : '▾'}</span>
              </button>
              {open && (
                <div className="-mt-px">
                  <BlockEditor block={b} schema={schema} onSaved={(nb) => setState({ ...state, blocks: state.blocks.map((x) => (x.id === nb.id ? nb : x)) })} />
                </div>
              )}
            </div>
          )
        })}
      </div>
    </div>
  )
}
