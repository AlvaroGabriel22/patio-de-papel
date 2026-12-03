import { useEffect, useRef, useState } from 'react'
import QRCode from 'qrcode'
import { api, ApiError, type Me } from '../api'
import { Button, Field, inputCls } from '../components/ui'

type Step = { kind: 'password' } | { kind: 'forgot'; sent?: string } | { kind: 'totp' } | { kind: 'setup'; secret: string; otpauth: string }

export function Login({ onLogin, notice }: { onLogin: (me: Me) => void; notice?: string }) {
  const [step, setStep] = useState<Step>({ kind: 'password' })
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [code, setCode] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [qr, setQr] = useState('')
  const codeRef = useRef<HTMLInputElement>(null)

  useEffect(() => {
    if (step.kind === 'setup') QRCode.toDataURL(step.otpauth, { margin: 1, width: 220 }).then(setQr)
    if (step.kind === 'totp' || step.kind === 'setup') codeRef.current?.focus()
  }, [step])

  async function submitPassword(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    setError('')
    try {
      const r = await api.post<{ next: 'totp' | 'totp_setup'; secret?: string; otpauth?: string }>('/api/admin/auth/login', { email, password }, false)
      setPassword('')
      setStep(r.next === 'totp_setup' ? { kind: 'setup', secret: r.secret!, otpauth: r.otpauth! } : { kind: 'totp' })
    } catch (err) {
      setError((err as Error).message)
    } finally {
      setBusy(false)
    }
  }

  async function submitForgot(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    setError('')
    try {
      const r = await api.post<{ message: string }>('/api/admin/auth/forgot', { email }, false)
      setStep({ kind: 'forgot', sent: r.message })
    } catch (err) {
      setError((err as Error).message)
    } finally {
      setBusy(false)
    }
  }

  const goTo = (s: Step) => { setStep(s); setError('') }

  async function submitCode(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    setError('')
    try {
      const me = await api.post<Me>('/api/admin/auth/totp', { code }, false)
      onLogin(me)
    } catch (err) {
      setCode('')
      const apiErr = err as ApiError
      setError(apiErr.message)
      if (apiErr.status === 429 || apiErr.code === 'session_expired') setStep({ kind: 'password' })
    } finally {
      setBusy(false)
    }
  }

  return (
    <main className="flex min-h-screen items-center justify-center p-4">
      <div className="w-full max-w-sm rounded-2xl border border-stone-200 bg-white p-7 shadow-sm">
        <p className="text-xs font-bold uppercase tracking-widest text-red-700">Kit Natal</p>
        <h1 className="mt-1 text-xl font-bold">Painel</h1>

        {notice && step.kind === 'password' && <p className="mt-4 rounded-lg bg-emerald-50 p-3 text-sm font-semibold text-emerald-800" role="status">{notice}</p>}

        {step.kind === 'forgot' ? (
          step.sent ? (
            <div className="mt-6 space-y-4">
              <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900" role="status">{step.sent}</p>
              <p className="text-sm text-stone-600">Não chegou? Olhe o spam ou peça de novo em alguns minutos.</p>
              <Button variant="ghost" className="w-full" onClick={() => goTo({ kind: 'password' })}>Voltar ao login</Button>
            </div>
          ) : (
            <form onSubmit={submitForgot} className="mt-6 space-y-4">
              <p className="text-sm text-stone-600">Digite o e-mail do painel. Enviamos um link para criar uma senha nova.</p>
              <Field label="E-mail" htmlFor="forgot-email">
                <input id="forgot-email" type="email" autoComplete="username" required autoFocus className={inputCls()} value={email} onChange={(e) => setEmail(e.target.value)} />
              </Field>
              {error && <p className="text-sm font-semibold text-red-700" role="alert">{error}</p>}
              <Button type="submit" className="w-full" disabled={busy}>{busy ? 'Enviando…' : 'Enviar link'}</Button>
              <Button variant="ghost" className="w-full" onClick={() => goTo({ kind: 'password' })}>Voltar</Button>
            </form>
          )
        ) : step.kind === 'password' ? (
          <form onSubmit={submitPassword} className="mt-6 space-y-4">
            <Field label="E-mail" htmlFor="email">
              <input id="email" type="email" autoComplete="username" required className={inputCls()} value={email} onChange={(e) => setEmail(e.target.value)} />
            </Field>
            <Field label="Senha" htmlFor="password">
              <input id="password" type="password" autoComplete="current-password" required className={inputCls()} value={password} onChange={(e) => setPassword(e.target.value)} />
            </Field>
            {error && <p className="text-sm font-semibold text-red-700" role="alert">{error}</p>}
            <Button type="submit" className="w-full" disabled={busy}>{busy ? 'Entrando…' : 'Continuar'}</Button>
            <button type="button" className="block w-full text-center text-sm font-semibold text-red-700 hover:underline" onClick={() => goTo({ kind: 'forgot' })}>
              Esqueci minha senha
            </button>
          </form>
        ) : (
          <form onSubmit={submitCode} className="mt-6 space-y-4">
            {step.kind === 'setup' && (
              <div className="space-y-3 rounded-lg bg-amber-50 p-4 text-sm text-stone-800">
                <p className="font-bold">Primeiro acesso: ative a verificação em duas etapas</p>
                <p>Abra o Google Authenticator, Authy ou 1Password e leia o QR code:</p>
                {qr && <img src={qr} alt="QR code para o aplicativo autenticador" width={220} height={220} className="mx-auto rounded bg-white" />}
                <details className="text-xs">
                  <summary className="cursor-pointer font-semibold">Não consigo ler o QR code</summary>
                  <p className="mt-1">Digite esta chave no aplicativo:</p>
                  <code className="mt-1 block break-all rounded bg-white p-2 font-mono">{step.secret.replace(/(.{4})/g, '$1 ').trim()}</code>
                </details>
              </div>
            )}
            <Field label="Código de 6 dígitos do aplicativo" htmlFor="code">
              <input
                id="code" ref={codeRef} inputMode="numeric" autoComplete="one-time-code" pattern="\d{6}" maxLength={6} required
                className={inputCls() + ' text-center font-mono text-2xl tracking-[0.4em]'} value={code}
                onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))}
              />
            </Field>
            {error && <p className="text-sm font-semibold text-red-700" role="alert">{error}</p>}
            <Button type="submit" className="w-full" disabled={busy || code.length !== 6}>{busy ? 'Verificando…' : 'Entrar'}</Button>
            <Button variant="ghost" className="w-full" onClick={() => goTo({ kind: 'password' })}>Voltar</Button>
          </form>
        )}
      </div>
    </main>
  )
}
