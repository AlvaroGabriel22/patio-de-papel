import { StrictMode, useEffect, useState } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'

/** Placeholder da S0. Login com 2FA e telas de edição chegam na S2. */
function App() {
  const [api, setApi] = useState<'...' | 'ok' | 'erro'>('...')
  useEffect(() => {
    fetch('/api/health').then((r) => setApi(r.ok ? 'ok' : 'erro')).catch(() => setApi('erro'))
  }, [])
  return (
    <main className="mx-auto max-w-lg p-8">
      <h1 className="text-2xl font-bold">Painel do Kit Natal</h1>
      <p className="mt-2 text-sm text-neutral-600">Em construção (Sprint 2). API: {api}</p>
    </main>
  )
}

createRoot(document.getElementById('root')!).render(<StrictMode><App /></StrictMode>)
