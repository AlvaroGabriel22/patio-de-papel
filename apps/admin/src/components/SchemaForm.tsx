import type { FieldSchema } from '../api'
import { Button, Field, inputCls } from './ui'
import { ImageInput } from './MediaPicker'

type Data = Record<string, unknown>

interface Props {
  fields: FieldSchema[]
  value: Data
  onChange: (v: Data) => void
  errors: Record<string, string>
  path?: string
  idPrefix: string
}

/** Formulário gerado a partir do schema do servidor (mesmo schema que valida a gravação). */
export function SchemaForm({ fields, value, onChange, errors, path = '', idPrefix }: Props) {
  const set = (key: string, v: unknown) => onChange({ ...value, [key]: v })

  return (
    <div className="space-y-4">
      {fields.filter((f) => !f.hidden).map((f) => {
        const p = path + f.key
        const id = `${idPrefix}-${p}`
        const err = errors[p]
        const v = value[f.key]
        const counter = f.max ? ` (${String(v ?? '').length}/${f.max})` : ''

        switch (f.type) {
          case 'text':
            return (
              <Field key={f.key} label={f.label + (f.required ? ' *' : '')} help={(f.help ?? '') + counter} error={err} htmlFor={id}>
                <input id={id} className={inputCls(err)} value={String(v ?? '')} maxLength={f.max} onChange={(e) => set(f.key, e.target.value)} />
              </Field>
            )
          case 'textarea':
            return (
              <Field key={f.key} label={f.label + (f.required ? ' *' : '')} help={(f.help ?? '') + counter} error={err} htmlFor={id}>
                <textarea id={id} rows={3} className={inputCls(err)} value={String(v ?? '')} maxLength={f.max} onChange={(e) => set(f.key, e.target.value)} />
              </Field>
            )
          case 'select':
            return (
              <Field key={f.key} label={f.label} error={err} htmlFor={id}>
                <select id={id} className={inputCls(err)} value={String(v ?? '')} onChange={(e) => set(f.key, e.target.value)}>
                  {!f.required && <option value="">—</option>}
                  {Object.entries(f.options ?? {}).map(([k, label]) => <option key={k} value={k}>{label}</option>)}
                </select>
              </Field>
            )
          case 'image':
            return (
              <Field key={f.key} label={f.label + (f.required ? ' *' : '')} help={f.help} error={err}>
                <ImageInput
                  value={(v as string | null) ?? null}
                  onChange={(url) => set(f.key, url)}
                  // Imagens em listas guardam largura/altura para a página reservar o espaço (sem CLS)
                  onPickMedia={(m) => {
                    if (fields.some((x) => x.key === 'width')) onChange({ ...value, [f.key]: m.url, width: m.width, height: m.height })
                  }}
                />
              </Field>
            )
          case 'strings': {
            const list = (Array.isArray(v) ? v : []) as string[]
            return (
              <Field key={f.key} label={`${f.label} (máx. ${f.max_items})`} error={err}>
                <div className="space-y-2">
                  {list.map((s, i) => (
                    <div key={i} className="flex gap-2">
                      <input aria-label={`${f.label} ${i + 1}`} className={inputCls(errors[`${p}.${i}`])} value={s} maxLength={f.max} onChange={(e) => set(f.key, list.map((x, j) => (j === i ? e.target.value : x)))} />
                      <Button variant="ghost" aria-label="Remover" onClick={() => set(f.key, list.filter((_, j) => j !== i))}>✕</Button>
                    </div>
                  ))}
                  {list.length < (f.max_items ?? 99) && <Button variant="secondary" onClick={() => set(f.key, [...list, ''])}>+ Adicionar</Button>}
                </div>
              </Field>
            )
          }
          case 'items': {
            const list = (Array.isArray(v) ? v : []) as Data[]
            const move = (i: number, d: number) => {
              const next = [...list]
              const [it] = next.splice(i, 1)
              next.splice(i + d, 0, it!)
              set(f.key, next)
            }
            return (
              <fieldset key={f.key} className="space-y-3">
                <legend className="text-sm font-semibold text-stone-800">{f.label} <span className="font-normal text-stone-500">({list.length}/{f.max_items})</span></legend>
                {err && <p className="text-xs font-semibold text-red-700">{err}</p>}
                {list.map((item, i) => (
                  <div key={i} className="rounded-lg border border-stone-200 bg-stone-50 p-4">
                    <div className="mb-3 flex items-center justify-between">
                      <span className="text-xs font-bold uppercase tracking-wide text-stone-500">#{i + 1}</span>
                      <div className="flex gap-1">
                        <Button variant="ghost" disabled={i === 0} onClick={() => move(i, -1)} aria-label="Subir">↑</Button>
                        <Button variant="ghost" disabled={i === list.length - 1} onClick={() => move(i, 1)} aria-label="Descer">↓</Button>
                        <Button variant="ghost" onClick={() => set(f.key, list.filter((_, j) => j !== i))} aria-label="Remover item">✕</Button>
                      </div>
                    </div>
                    <SchemaForm fields={f.fields ?? []} value={item} errors={errors} path={`${p}.${i}.`} idPrefix={idPrefix} onChange={(nv) => set(f.key, list.map((x, j) => (j === i ? nv : x)))} />
                  </div>
                ))}
                {list.length < (f.max_items ?? 99) && <Button variant="secondary" onClick={() => set(f.key, [...list, {}])}>+ Adicionar</Button>}
              </fieldset>
            )
          }
          default:
            return null
        }
      })}
    </div>
  )
}
