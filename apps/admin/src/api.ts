/** Cliente da API do painel: cookie de sessão + header CSRF em toda gravação. */

const BASE = (import.meta.env.VITE_API_BASE as string | undefined) ?? ''

export class ApiError extends Error {
  constructor(
    public status: number,
    public code: string,
    message: string,
    public fields: Record<string, string> = {},
  ) {
    super(message)
  }
}

let csrf = ''
let onUnauthorized: () => void = () => {}

export const setCsrf = (token: string) => { csrf = token }
export const setUnauthorizedHandler = (fn: () => void) => { onUnauthorized = fn }

async function request<T>(method: string, path: string, body?: unknown, opts: { raw?: boolean; auth?: boolean } = {}): Promise<T> {
  const headers: Record<string, string> = {}
  let payload: BodyInit | undefined
  if (body instanceof FormData) payload = body
  else if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
    payload = JSON.stringify(body)
  }
  if (method !== 'GET' && csrf) headers['X-CSRF-Token'] = csrf

  const res = await fetch(BASE + path, { method, headers, body: payload, credentials: 'include' })
  if (res.status === 204) return undefined as T
  if (!res.ok) {
    const err = (await res.json().catch(() => ({}))) as { error?: { code?: string; message?: string; fields?: Record<string, string> } }
    if (res.status === 401 && opts.auth !== false) onUnauthorized()
    throw new ApiError(res.status, err.error?.code ?? 'http_' + res.status, err.error?.message ?? 'Erro inesperado. Tente de novo.', err.error?.fields)
  }
  return (opts.raw ? res : await res.json()) as T
}

export const api = {
  get: <T>(path: string) => request<T>('GET', path),
  post: <T>(path: string, body?: unknown, auth = true) => request<T>('POST', path, body, { auth }),
  put: <T>(path: string, body: unknown) => request<T>('PUT', path, body),
  del: (path: string) => request<void>('DELETE', path),
  /** Baixa um arquivo (CSV) com a sessão atual. */
  async download(path: string, fallbackName: string) {
    const res = await request<Response>('GET', path, undefined, { raw: true })
    const name = /filename="([^"]+)"/.exec(res.headers.get('Content-Disposition') ?? '')?.[1] ?? fallbackName
    const url = URL.createObjectURL(await res.blob())
    const a = Object.assign(document.createElement('a'), { href: url, download: name })
    document.body.append(a)
    a.click()
    a.remove()
    URL.revokeObjectURL(url)
  },
}

// ------------------------------------------------------------------ tipos

export interface Me { email: string; csrf: string }

export interface Offer {
  id: number
  slug: string
  title: string
  price_cents: number
  compare_cents: number | null
  discount_enabled: boolean
  checkout_url: string
  countdown_until: string | null
  active: boolean
  updated_at: string
}

export type FieldType = 'text' | 'textarea' | 'image' | 'select' | 'int' | 'strings' | 'items'
export interface FieldSchema {
  key: string
  label: string
  type: FieldType
  max?: number
  max_items?: number
  required?: boolean
  hidden?: boolean
  help?: string
  options?: Record<string, string>
  fields?: FieldSchema[]
}
export interface BlockSchema { label: string; help?: string; fields: FieldSchema[] }
export interface Block { id: number; type: string; sort: number; data: Record<string, unknown> }

export interface Day { day: number; title: string; skill: string; learns: string; image: string | null }

export interface Media {
  id: number
  url: string | null
  mime: string
  size: number
  width: number | null
  height: number | null
  alt: string
  original_name: string
  created_at: string
}

export interface Page<T> { items: T[]; total: number; page: number; per_page: number }

// ------------------------------------------------------------------ WhatsApp

export type ConnectorState = 'offline' | 'starting' | 'qr' | 'connected' | 'disconnected' | 'logged_out' | 'stopped'

export interface WaSettings {
  enabled: boolean
  delay_min_hours: number
  delay_max_hours: number
  max_age_days: number
  window_start_hour: number
  window_end_hour: number
  daily_limit: number
  interval_min_seconds: number
  interval_max_seconds: number
  gift_media_id: number | null
  site_url: string
  persona_prompt: string
  fallback_template: string
  token_configured: boolean
  token_created_at: string | null
}

export interface WaOverview {
  connector: {
    state: ConnectorState
    qr: string | null
    phone: string | null
    last_seen_at: string | null
    ai_provider: string | null
    ai_model: string | null
    version: string | null
    logout_requested: boolean
  }
  settings: WaSettings
  gift: { id: number; name: string; size: number } | null
  stats: Record<string, number>
  preview: string
  min_delay_hours: number
}

export interface WaMessage {
  id: number
  status: 'claimed' | 'sent' | 'failed' | 'unknown' | 'skipped' | 'cancelled'
  phone: string
  name: string | null
  text: string | null
  ai_used: boolean
  error: string | null
  attempts: number
  lead_at: string | null
  claimed_at: string | null
  sent_at: string | null
}

export interface WaReply { id: number; phone: string; name: string | null; text: string; is_optout: boolean; received_at: string }
