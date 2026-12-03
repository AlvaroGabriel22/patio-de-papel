import { useEffect, useState } from 'react'
import { api, type Media } from '../api'
import { ACCEPT, uploadFile } from '../components/MediaPicker'
import { Button, Card, inputCls, PageTitle, Spinner, useToast } from '../components/ui'
import { bytes, dateTime } from '../format'

export function MediaPage() {
  const toast = useToast()
  const [items, setItems] = useState<Media[] | null>(null)
  const [busy, setBusy] = useState(false)
  const reload = () => api.get<{ items: Media[] }>('/api/admin/media').then((r) => setItems(r.items))
  useEffect(() => { reload() }, [])

  async function onFiles(files: FileList | null) {
    if (!files?.length) return
    setBusy(true)
    for (const f of Array.from(files)) {
      try {
        await uploadFile(f)
        toast('ok', `${f.name} enviado.`)
      } catch (e) {
        toast('error', `${f.name}: ${(e as Error).message}`)
      }
    }
    setBusy(false)
    reload()
  }

  async function saveAlt(m: Media, alt: string) {
    if (alt === m.alt) return
    try {
      await api.put(`/api/admin/media/${m.id}`, { alt })
      toast('ok', 'Descrição salva.')
      reload()
    } catch (e) {
      toast('error', (e as Error).message)
    }
  }

  async function remove(m: Media) {
    if (!confirm(`Apagar "${m.original_name}"? Isso não pode ser desfeito.`)) return
    try {
      await api.del(`/api/admin/media/${m.id}`)
      toast('ok', 'Arquivo apagado.')
      reload()
    } catch (e) {
      toast('error', (e as Error).message)
    }
  }

  async function openPdf(m: Media) {
    try {
      await api.download(`/api/admin/media/${m.id}/file`, m.original_name)
    } catch (e) {
      toast('error', (e as Error).message)
    }
  }

  return (
    <div className="space-y-5">
      <PageTitle sub="WebP, PNG, JPEG ou PDF, até 20 MB. Prefira WebP: carrega mais rápido no celular.">Mídia</PageTitle>
      <Card>
        <label
          className={`flex cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed p-8 text-center text-sm ${busy ? 'border-stone-200 text-stone-400' : 'border-stone-300 text-stone-600 hover:border-red-600 hover:text-red-700'}`}
          onDragOver={(e) => e.preventDefault()}
          onDrop={(e) => { e.preventDefault(); onFiles(e.dataTransfer.files) }}
        >
          <span className="font-semibold">{busy ? 'Enviando…' : 'Clique ou arraste arquivos aqui'}</span>
          <span className="text-xs">Arquivos SVG, PHP e outros tipos são recusados.</span>
          <input type="file" multiple accept={ACCEPT} className="sr-only" disabled={busy} onChange={(e) => { onFiles(e.target.files); e.target.value = '' }} />
        </label>
      </Card>

      {!items ? <Spinner /> : items.length === 0 ? (
        <p className="text-center text-sm text-stone-500">Nenhum arquivo ainda.</p>
      ) : (
        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {items.map((m) => (
            <li key={m.id} className="overflow-hidden rounded-xl border border-stone-200 bg-white shadow-sm">
              {m.url ? (
                <img src={m.url} alt={m.alt || m.original_name} className="aspect-[4/3] w-full bg-stone-100 object-contain" loading="lazy" />
              ) : (
                <button type="button" onClick={() => openPdf(m)} className="flex aspect-[4/3] w-full flex-col items-center justify-center bg-stone-100 text-stone-600 hover:text-red-700">
                  <span className="text-3xl font-black">PDF</span>
                  <span className="text-xs font-semibold">baixar</span>
                </button>
              )}
              <div className="space-y-2 p-3">
                <p className="truncate text-sm font-semibold" title={m.original_name}>{m.original_name}</p>
                <p className="text-xs text-stone-500">
                  {bytes(m.size)}{m.width ? ` · ${m.width}×${m.height}` : ''} · {dateTime(m.created_at)}
                </p>
                {m.url && (
                  <input aria-label="Descrição da imagem" placeholder="Descrição (acessibilidade)" defaultValue={m.alt} maxLength={255} className={inputCls()} onBlur={(e) => saveAlt(m, e.target.value.trim())} />
                )}
                <div className="flex justify-end">
                  <Button variant="danger" onClick={() => remove(m)}>Apagar</Button>
                </div>
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}
