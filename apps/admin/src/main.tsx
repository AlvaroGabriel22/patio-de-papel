import { StrictMode, useCallback, useEffect, useState } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import { api, setCsrf, setUnauthorizedHandler, type Me } from './api'
import { Button, Spinner, ToastProvider } from './components/ui'
import { Login } from './pages/Login'
import { ResetPassword, readResetToken } from './pages/ResetPassword'
import { OfferPage } from './pages/OfferPage'
import { ContentPage } from './pages/ContentPage'
import { MediaPage } from './pages/MediaPage'
import { LeadsPage, OrdersPage } from './pages/Reports'
import { AuditPage } from './pages/AuditPage'
import { WhatsAppPage } from './pages/WhatsAppPage'

const ROUTES = {
  oferta: { label: 'Oferta', page: OfferPage },
  conteudo: { label: 'Conteúdo', page: ContentPage },
  midia: { label: 'Mídia', page: MediaPage },
  leads: { label: 'Leads', page: LeadsPage },
  vendas: { label: 'Vendas', page: OrdersPage },
  whatsapp: { label: 'WhatsApp', page: WhatsAppPage },
  auditoria: { label: 'Auditoria', page: AuditPage },
} as const
type Route = keyof typeof ROUTES

const currentRoute = (): Route => {
  const r = window.location.hash.replace(/^#\/?/, '')
  return r in ROUTES ? (r as Route) : 'oferta'
}

function App() {
  const [me, setMe] = useState<Me | null | undefined>(undefined)
  const [route, setRoute] = useState<Route>(currentRoute)
  const [resetToken, setResetToken] = useState<string | null>(readResetToken)
  const [notice, setNotice] = useState<string>()

  const login = useCallback((m: Me) => { setCsrf(m.csrf); setMe(m) }, [])

  useEffect(() => {
    setUnauthorizedHandler(() => { setCsrf(''); setMe(null) })
    api.get<Me>('/api/admin/auth/me').then(login).catch(() => setMe(null))
    const onHash = () => {
      const t = readResetToken()
      if (t !== null) setResetToken(t)
      else setRoute(currentRoute())
    }
    window.addEventListener('hashchange', onHash)
    return () => window.removeEventListener('hashchange', onHash)
  }, [login])

  if (resetToken !== null) {
    return <ResetPassword token={resetToken} onDone={(msg) => { setResetToken(null); setNotice(msg); setCsrf(''); setMe(null) }} />
  }
  if (me === undefined) return <Spinner />
  if (me === null) return <Login onLogin={login} notice={notice} />

  async function logout() {
    await api.post('/api/admin/auth/logout').catch(() => {})
    setCsrf('')
    setMe(null)
  }

  const Page = ROUTES[route].page
  return (
    <div className="min-h-screen md:flex">
      <aside className="border-b border-stone-200 bg-white md:sticky md:top-0 md:h-screen md:w-56 md:shrink-0 md:border-b-0 md:border-r">
        <div className="flex items-center justify-between px-4 py-3 md:block md:px-5 md:py-5">
          <div>
            <p className="text-xs font-bold uppercase tracking-widest text-red-700">Kit Natal</p>
            <p className="font-bold">Painel</p>
          </div>
        </div>
        <nav aria-label="Seções" className="flex gap-1 overflow-x-auto px-3 pb-3 md:flex-col md:px-3">
          {(Object.keys(ROUTES) as Route[]).map((r) => (
            <a
              key={r}
              href={`#/${r}`}
              aria-current={route === r ? 'page' : undefined}
              className={`whitespace-nowrap rounded-lg px-3 py-2 text-sm font-semibold ${route === r ? 'bg-red-50 text-red-800' : 'text-stone-700 hover:bg-stone-100'}`}
            >
              {ROUTES[r].label}
            </a>
          ))}
        </nav>
        <div className="hidden px-5 py-4 text-xs text-stone-500 md:absolute md:bottom-0 md:block">
          <p className="truncate" title={me.email}>{me.email}</p>
          <Button variant="ghost" className="-ml-3 mt-1" onClick={logout}>Sair</Button>
        </div>
      </aside>
      <main className="mx-auto w-full max-w-4xl px-4 py-6 md:px-8">
        <Page />
        <div className="mt-8 text-center md:hidden"><Button variant="ghost" onClick={logout}>Sair ({me.email})</Button></div>
      </main>
    </div>
  )
}

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <ToastProvider><App /></ToastProvider>
  </StrictMode>,
)
