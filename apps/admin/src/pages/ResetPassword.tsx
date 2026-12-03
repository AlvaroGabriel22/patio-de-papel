import { useEffect, useState } from 'react'
import { api, ApiError } from '../api'
import { Button, Field, inputCls } from '../components/ui'

const MIN = 12

/** Lê o token do link (#/redefinir?t=…) e tira ele da barra de endereço na hora. */
export function readResetToken(): string | null {
  const m = /^#\/redefinir\?t=([a-f0-9]{64})$/.exec(window.location.hash)
  return m ? (m[1] ?? '') : window.location.hash.startsWith('#/redefinir') ? '' : null
}

export function ResetPassword({ token, onDone }: { token: string; onDone: (notice?: string) => void }) {
  const [state, setState] = useState<'checking' | 'form' | 'invalid'>(token ? 'checking' : 'invalid')
  const [password, setPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    history.replaceState(null, '', window.location.pathname)
    if (!token) return
    api.post('/api/admin/auth/reset/check', { token }, false)
      .then(() => setState('form'))
      .catch((err: ApiError) => { setState(err.status === 410 ? 'invalid' : 'form'); if (err.status !== 410) setError(err.message) })
  }, [token])

  const tooShort = password.length > 0 && password.length < MIN
  const mismatch = confirm.length > 0 && confirm !== password

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    if (password.length < MIN || password !== confirm) return
    setBusy(true)
    setError('')
    try {
      const r = await api.post<{ message: string }>('/api/admin/auth/reset', { token, password }, false)
      onDone(r.message)
    } catch (err) {
      const apiErr = err as ApiError
      if (apiErr.status === 410) setState('invalid')
      else setError(apiErr.fields?.password ?? apiErr.message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <main className="flex min-h-screen items-center justify-center p-4">
      <div className="w-full max-w-sm rounded-2xl border border-stone-200 bg-white p-7 shadow-sm">
        <p className="text-xs font-bold uppercase tracking-widest text-red-700">Kit Natal</p>
        <h1 className="mt-1 text-xl font-bold">Criar senha nova</h1>

        {state === 'checking' && <p className="mt-6 text-sm text-stone-600">Conferindo o link…</p>}

        {state === 'invalid' && (
          <div className="mt-6 space-y-4">
            <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900" role="alert">Este link venceu ou já foi usado. Peça um novo em “Esqueci minha senha”.</p>
            <Button className="w-full" onClick={() => onDone()}>Ir para o login</Button>
          </div>
        )}

        {state === 'form' && (
          <form onSubmit={submit} className="mt-6 space-y-4">
            <Field label="Senha nova" htmlFor="new-password" error={tooShort ? `Use pelo menos ${MIN} caracteres.` : undefined} help={`Pelo menos ${MIN} caracteres. Uma frase funciona bem.`}>
              <input id="new-password" type="password" autoComplete="new-password" required minLength={MIN} maxLength={1024} autoFocus className={inputCls(tooShort ? 'x' : undefined)} value={password} onChange={(e) => setPassword(e.target.value)} />
            </Field>
            <Field label="Repita a senha" htmlFor="confirm-password" error={mismatch ? 'As senhas não são iguais.' : undefined}>
              <input id="confirm-password" type="password" autoComplete="new-password" required className={inputCls(mismatch ? 'x' : undefined)} value={confirm} onChange={(e) => setConfirm(e.target.value)} />
            </Field>
            {error && <p className="text-sm font-semibold text-red-700" role="alert">{error}</p>}
            <Button type="submit" className="w-full" disabled={busy || password.length < MIN || password !== confirm}>{busy ? 'Salvando…' : 'Salvar senha nova'}</Button>
            <p className="text-xs text-stone-500">Depois de salvar, todas as sessões abertas são encerradas. O login continua pedindo o código do aplicativo autenticador.</p>
          </form>
        )}
      </div>
    </main>
  )
}
