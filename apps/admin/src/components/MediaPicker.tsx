import { useEffect, useRef, useState } from 'react'
import { api, ApiError, type Media } from '../api'
import { Button } from './ui'

export const ACCEPT = 'image/webp,image/png,image/jpeg,application/pdf'

export async function uploadFile(file: File, alt = ''): Promise<Media> {
  const fd = new FormData()
  fd.append('file', file)
  fd.append('alt', alt)
  return api.post<Media>('/api/admin/media', fd)
}

/** Modal para escolher (ou enviar) uma imagem da biblioteca. */
export function MediaPicker({ open, onClose, onPick }: { open: boolean; onClose: () => void; onPick: (m: Media) => void }) {
  const ref = useRef<HTMLDialogElement>(null)
  const [items, setItems] = useState<Media[] | null>(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    const d = ref.current
    if (!d) return
    if (open && !d.open) {
      d.showModal()
      api.get<{ items: Media[] }>('/api/admin/media').then((r) => setItems(r.items.filter((m) => m.url))).catch((e: Error) => setError(e.message))
    } else if (!open && d.open) d.close()
  }, [open])

  async function onUpload(file: File | undefined) {
    if (!file) return
    setBusy(true)
    setError('')
    try {
      const m = await uploadFile(file)
      if (!m.url) throw new ApiError(422, 'pdf', 'Escolha uma imagem (PDF não pode ser usado aqui).')
      onPick(m)
    } catch (e) {
      setError((e as Error).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <dialog ref={ref} onClose={onClose} className="w-full max-w-3xl rounded-xl p-0 shadow-2xl backdrop:bg-black/40">
      <div className="flex items-center justify-between border-b border-stone-200 px-5 py-3">
        <h2 className="font-bold">Escolher imagem</h2>
        <Button variant="ghost" onClick={onClose} aria-label="Fechar">✕</Button>
      </div>
      <div className="max-h-[65vh] overflow-y-auto p-5">
        <label className="mb-4 flex cursor-pointer items-center justify-center rounded-lg border-2 border-dashed border-stone-300 p-4 text-sm font-semibold text-stone-600 hover:border-red-600 hover:text-red-700">
          {busy ? 'Enviando…' : '+ Enviar nova imagem (WebP, PNG ou JPEG até 20 MB)'}
          <input type="file" accept="image/webp,image/png,image/jpeg" className="sr-only" disabled={busy} onChange={(e) => onUpload(e.target.files?.[0])} />
        </label>
        {error && <p className="mb-3 text-sm font-semibold text-red-700" role="alert">{error}</p>}
        {items === null ? (
          <p className="text-sm text-stone-500">Carregando…</p>
        ) : items.length === 0 ? (
          <p className="text-sm text-stone-500">Nenhuma imagem enviada ainda.</p>
        ) : (
          <ul className="grid grid-cols-3 gap-3 sm:grid-cols-4">
            {items.map((m) => (
              <li key={m.id}>
                <button type="button" onClick={() => onPick(m)} className="group block w-full overflow-hidden rounded-lg border border-stone-200 text-left hover:border-red-600">
                  <img src={m.url!} alt={m.alt || m.original_name} className="aspect-square w-full bg-stone-100 object-contain" loading="lazy" />
                  <span className="block truncate px-2 py-1 text-xs text-stone-600">{m.original_name}</span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </dialog>
  )
}

/** Campo de imagem: prévia + trocar/remover. */
export function ImageInput({ value, onChange, onPickMedia }: { value: string | null; onChange: (url: string | null) => void; onPickMedia?: (m: Media) => void }) {
  const [open, setOpen] = useState(false)
  return (
    <div className="flex items-center gap-3">
      <div className="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-stone-200 bg-stone-50">
        {value ? <img src={value} alt="" className="h-full w-full object-contain" /> : <span className="text-xs text-stone-400">sem imagem</span>}
      </div>
      <div className="flex gap-2">
        <Button variant="secondary" onClick={() => setOpen(true)}>{value ? 'Trocar' : 'Escolher'}</Button>
        {value && <Button variant="ghost" onClick={() => onChange(null)}>Remover</Button>}
      </div>
      <MediaPicker
        open={open}
        onClose={() => setOpen(false)}
        onPick={(m) => {
          onChange(m.url)
          onPickMedia?.(m)
          setOpen(false)
        }}
      />
    </div>
  )
}
