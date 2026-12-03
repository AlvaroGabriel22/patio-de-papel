import { useCallback, useEffect, useRef, useState } from 'react'
import QRCode from 'qrcode'
import { api, ApiError, type Media, type Page, type WaMessage, type WaOverview, type WaReply, type WaSettings } from '../api'
import { uploadFile } from '../components/MediaPicker'
import { Button, Card, Field, inputCls, PageTitle, Spinner, useToast } from '../components/ui'
import { bytes, dateTime } from '../format'

const STATE: Record<string, { label: string; cls: string }> = {
  offline: { label: 'Conector desligado', cls: 'bg-stone-100 text-stone-700' },
  starting: { label: 'Conector iniciando…', cls: 'bg-amber-50 text-amber-800' },
  qr: { label: 'Aguardando leitura do QR code', cls: 'bg-amber-50 text-amber-800' },
  connected: { label: 'WhatsApp conectado', cls: 'bg-emerald-50 text-emerald-800' },
  disconnected: { label: 'Reconectando…', cls: 'bg-amber-50 text-amber-800' },
  logged_out: { label: 'Desvinculado', cls: 'bg-stone-100 text-stone-700' },
  stopped: { label: 'Conector desligado', cls: 'bg-stone-100 text-stone-700' },
}

const MSG_STATUS: Record<WaMessage['status'], { label: string; cls: string }> = {
  claimed: { label: 'enviando', cls: 'bg-amber-50 text-amber-800' },
  sent: { label: 'enviada', cls: 'bg-emerald-50 text-emerald-800' },
  failed: { label: 'falhou', cls: 'bg-red-50 text-red-800' },
  unknown: { label: 'incerta', cls: 'bg-orange-50 text-orange-800' },
  skipped: { label: 'sem WhatsApp', cls: 'bg-stone-100 text-stone-600' },
  cancelled: { label: 'cancelada', cls: 'bg-stone-100 text-stone-600' },
}

const phoneFmt = (p: string | null) => {
  const d = (p ?? '').replace(/\D/g, '')
  return d.length === 13 ? `+${d.slice(0, 2)} (${d.slice(2, 4)}) ${d.slice(4, 9)}-${d.slice(9)}` : p ?? '—'
}

// ------------------------------------------------------------------ conexão

function Connection({ data, onChange }: { data: WaOverview; onChange: (d: WaOverview) => void }) {
  const toast = useToast()
  const c = data.connector
  const [qrImg, setQrImg] = useState('')
  useEffect(() => {
    if (c.qr) QRCode.toDataURL(c.qr, { margin: 1, width: 264 }).then(setQrImg)
    else setQrImg('')
  }, [c.qr])
  const st = STATE[c.state] ?? STATE.offline!

  async function unlink() {
    if (!confirm('Desvincular este WhatsApp? Na próxima vez que o conector rodar, o painel mostra um QR code novo.')) return
    try {
      onChange(await api.post<WaOverview>('/api/admin/whatsapp/logout'))
      toast('ok', c.state === 'connected' ? 'Pedido enviado: o conector desvincula em segundos.' : 'O conector desvincula assim que for ligado.')
    } catch (e) { toast('error', (e as Error).message) }
  }

  return (
    <Card title="Conta de WhatsApp" actions={<span className={`rounded-full px-2.5 py-1 text-xs font-bold ${st.cls}`}>{st.label}</span>}>
      {c.state === 'qr' && qrImg ? (
        <div className="flex flex-col items-center gap-5 sm:flex-row sm:items-start">
          <img src={qrImg} alt="QR code para vincular o WhatsApp" width={264} height={264} className="rounded-lg border border-stone-200" />
          <ol className="list-decimal space-y-2 pl-5 text-sm text-stone-700">
            <li>Abra o WhatsApp no celular do número que vai enviar as mensagens.</li>
            <li>Toque em <strong>Configurações → Aparelhos conectados → Conectar um aparelho</strong>.</li>
            <li>Aponte a câmera para este QR code. Ele se renova sozinho a cada ~20 s.</li>
          </ol>
        </div>
      ) : c.state === 'connected' || c.state === 'disconnected' ? (
        <dl className="grid gap-3 text-sm sm:grid-cols-3">
          <div><dt className="text-stone-500">Número</dt><dd className="font-semibold">{phoneFmt(c.phone)}</dd></div>
          <div><dt className="text-stone-500">IA do conector</dt><dd className="font-semibold">{c.ai_provider === 'none' ? 'Sem IA (texto modelo)' : `${c.ai_provider ?? '—'} · ${c.ai_model ?? ''}`}</dd></div>
          <div><dt className="text-stone-500">Último sinal</dt><dd className="font-semibold">{dateTime(c.last_seen_at)}</dd></div>
        </dl>
      ) : (
        <div className="space-y-2 text-sm text-stone-700">
          <p>
            {c.phone ? <>Último número vinculado: <strong>{phoneFmt(c.phone)}</strong>. </> : null}
            O conector roda no seu computador só quando você quiser enviar (ex.: 1x por semana). Ligue-o e o QR code aparece aqui na primeira vez.
          </p>
          {c.last_seen_at && <p className="text-stone-500">Último sinal: {dateTime(c.last_seen_at)}</p>}
        </div>
      )}
      {(c.phone || c.state === 'connected' || c.state === 'qr') && (
        <div className="mt-4 flex justify-end">
          <Button variant="danger" onClick={unlink} disabled={c.logout_requested}>{c.logout_requested ? 'Desvinculação pedida' : 'Desvincular WhatsApp'}</Button>
        </div>
      )}
      <p className="mt-4 rounded-lg bg-amber-50 p-3 text-xs text-amber-900">
        Use um número separado do seu pessoal. Envios automáticos por WhatsApp Web podem levar a bloqueio do número pelo WhatsApp;
        por isso o conector manda devagar, só no horário configurado e até o limite diário.
      </p>
    </Card>
  )
}

// ------------------------------------------------------------------ conector (token e como rodar)

function ConnectorSetup({ data }: { data: WaOverview }) {
  const toast = useToast()
  const [token, setToken] = useState('')
  async function generate() {
    if (data.settings.token_configured && !confirm('Gerar um token novo? O conector com o token antigo para de funcionar até você atualizar o .env.')) return
    try {
      setToken((await api.post<{ token: string }>('/api/admin/whatsapp/token')).token)
    } catch (e) { toast('error', (e as Error).message) }
  }
  return (
    <Card title="Conector" actions={<Button variant="secondary" onClick={generate}>{data.settings.token_configured ? 'Gerar novo token' : 'Gerar token do conector'}</Button>}>
      {token && (
        <div className="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm">
          <p className="font-semibold text-emerald-900">Copie agora: este token não será mostrado de novo.</p>
          <div className="mt-2 flex gap-2">
            <code className="flex-1 break-all rounded bg-white p-2 font-mono text-xs">PATIO_CONNECTOR_TOKEN={token}</code>
            <Button variant="secondary" onClick={() => navigator.clipboard.writeText(`PATIO_CONNECTOR_TOKEN=${token}`).then(() => toast('ok', 'Copiado.'))}>Copiar</Button>
          </div>
        </div>
      )}
      <p className="text-sm text-stone-700">
        {data.settings.token_configured ? <>Token gerado em {dateTime(data.settings.token_created_at)}.</> : 'Nenhum token gerado ainda.'}{' '}
        Para enviar, rode no seu computador (na pasta do projeto):
      </p>
      <pre className="mt-2 overflow-x-auto rounded-lg bg-stone-900 p-3 text-xs text-stone-100">docker compose --profile whatsapp run --rm whatsapp</pre>
      <p className="mt-2 text-xs text-stone-500">
        Ele conecta, envia o que estiver pendente, fica ouvindo respostas (SAIR) por alguns minutos e desliga.
        Configuração do conector (token, IA local ou por API) em <code>connector/.env</code>.
      </p>
    </Card>
  )
}

// ------------------------------------------------------------------ configurações

function NumberField({ id, label, value, onChange, error, help, min, max }: { id: string; label: string; value: number; onChange: (n: number) => void; error?: string; help?: string; min?: number; max?: number }) {
  return (
    <Field label={label} error={error} help={help} htmlFor={id}>
      <input id={id} type="number" min={min} max={max} className={inputCls(error)} value={Number.isNaN(value) ? '' : value} onChange={(e) => onChange(e.target.valueAsNumber)} />
    </Field>
  )
}

function SettingsForm({ data, onSaved }: { data: WaOverview; onSaved: (d: WaOverview) => void }) {
  const toast = useToast()
  const [f, setF] = useState<WaSettings>(data.settings)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [saving, setSaving] = useState(false)
  const [pdfs, setPdfs] = useState<Media[]>([])
  const set = <K extends keyof WaSettings>(k: K, v: WaSettings[K]) => setF((x) => ({ ...x, [k]: v }))
  const loadPdfs = useCallback(() => api.get<{ items: Media[] }>('/api/admin/media').then((r) => setPdfs(r.items.filter((m) => m.mime === 'application/pdf'))), [])
  useEffect(() => { loadPdfs() }, [loadPdfs])

  async function uploadPdf(file: File | undefined) {
    if (!file) return
    try {
      const m = await uploadFile(file)
      if (m.mime !== 'application/pdf') return toast('error', 'Envie um arquivo PDF.')
      await loadPdfs()
      set('gift_media_id', m.id)
      toast('ok', 'PDF enviado. Salve para usar como brinde.')
    } catch (e) { toast('error', (e as Error).message) }
  }

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setSaving(true)
    setErrors({})
    try {
      const d = await api.put<WaOverview>('/api/admin/whatsapp/settings', f)
      setF(d.settings)
      onSaved(d)
      toast('ok', 'Configuração salva.')
    } catch (err) {
      const apiErr = err as ApiError
      setErrors(apiErr.fields ?? {})
      toast('error', apiErr.message)
    } finally {
      setSaving(false)
    }
  }

  return (
    <form onSubmit={save} className="space-y-5">
      <Card title="Recaptação pelo WhatsApp">
        <label className="flex items-center gap-2 text-sm font-semibold">
          <input type="checkbox" className="h-4 w-4 accent-red-700" checked={f.enabled} onChange={(e) => set('enabled', e.target.checked)} />
          Recaptação ligada
        </label>
        <p className="mt-2 text-sm text-stone-600">
          Quem deixou o WhatsApp no popup do brinde ou abandonou o checkout da Kiwify, e não comprou, recebe uma única vez:
          a mensagem escrita pela IA com a persona abaixo, o PDF de brinde e o link do site. Nunca logo depois: só entre o prazo mínimo e o máximo.
        </p>
        <div className="mt-4 grid gap-4 sm:grid-cols-3">
          <NumberField id="dmin" label="Enviar a partir de (horas)" value={f.delay_min_hours} onChange={(n) => set('delay_min_hours', n)} error={errors.delay_min_hours} min={data.min_delay_hours} help={`Mínimo ${data.min_delay_hours} h. Padrão: 24 h (1 dia).`} />
          <NumberField id="dmax" label="Até (horas)" value={f.delay_max_hours} onChange={(n) => set('delay_max_hours', n)} error={errors.delay_max_hours} help="Cada lead recebe num momento diferente dentro da faixa. Padrão: 48 h." />
          <NumberField id="age" label="Ignorar leads com mais de (dias)" value={f.max_age_days} onChange={(n) => set('max_age_days', n)} error={errors.max_age_days} help="Evita mandar mensagem muito tempo depois." />
          <NumberField id="ws" label="Horário: das (h)" value={f.window_start_hour} onChange={(n) => set('window_start_hour', n)} error={errors.window_start_hour} min={0} max={23} />
          <NumberField id="we" label="até as (h)" value={f.window_end_hour} onChange={(n) => set('window_end_hour', n)} error={errors.window_end_hour} min={1} max={24} help="Horário de Brasília." />
          <NumberField id="dl" label="Máximo por dia" value={f.daily_limit} onChange={(n) => set('daily_limit', n)} error={errors.daily_limit} min={1} />
          <NumberField id="imin" label="Pausa entre leads: de (s)" value={f.interval_min_seconds} onChange={(n) => set('interval_min_seconds', n)} error={errors.interval_min_seconds} min={10} />
          <NumberField id="imax" label="a (s)" value={f.interval_max_seconds} onChange={(n) => set('interval_max_seconds', n)} error={errors.interval_max_seconds} help="Pausas aleatórias deixam o ritmo parecido com o de uma pessoa." />
        </div>
      </Card>

      <Card title="Brinde e link">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="PDF de brinde (popup e WhatsApp)" error={errors.gift_media_id} htmlFor="gift" help="Liberado para download no popup do site e enviado depois no WhatsApp, com o nome Presente-Patio-de-Papel.pdf. Sem ele, o popup não aparece.">
            <div className="flex gap-2">
              <select id="gift" className={inputCls(errors.gift_media_id)} value={f.gift_media_id ?? ''} onChange={(e) => set('gift_media_id', e.target.value ? Number(e.target.value) : null)}>
                <option value="">— escolha —</option>
                {pdfs.map((m) => <option key={m.id} value={m.id}>{m.original_name} ({bytes(m.size)})</option>)}
              </select>
              <label className="inline-flex cursor-pointer items-center whitespace-nowrap rounded-lg border border-stone-300 bg-white px-3 text-sm font-semibold hover:bg-stone-50">
                Enviar PDF
                <input type="file" accept="application/pdf" className="sr-only" onChange={(e) => { uploadPdf(e.target.files?.[0]); e.target.value = '' }} />
              </label>
            </div>
          </Field>
          <Field label="Link do site" error={errors.site_url} htmlFor="site" help="Vai no fim da mensagem com utm_source=whatsapp, para as vendas recuperadas aparecerem separadas na Kiwify.">
            <input id="site" type="url" className={inputCls(errors.site_url)} value={f.site_url} onChange={(e) => set('site_url', e.target.value)} placeholder="https://patiodepapel.com.br" />
          </Field>
        </div>
      </Card>

      <Card title="Mensagem">
        <div className="space-y-4">
          <Field label="Persona da IA (Pátio de Papel)" error={errors.persona_prompt} htmlFor="persona" help="Instruções que a IA do conector segue para escrever. As regras de não inventar preço, desconto ou urgência também são checadas automaticamente antes do envio.">
            <textarea id="persona" rows={12} className={inputCls(errors.persona_prompt) + ' font-mono text-xs'} value={f.persona_prompt} onChange={(e) => set('persona_prompt', e.target.value)} />
          </Field>
          <Field label="Texto modelo (usado se a IA estiver desligada, fora do ar ou escrever algo fora das regras)" error={errors.fallback_template} htmlFor="fallback" help="{nome} = primeiro nome do lead · {produto} = nome do produto. Não coloque links: o link do site entra sozinho.">
            <textarea id="fallback" rows={3} className={inputCls(errors.fallback_template)} value={f.fallback_template} onChange={(e) => set('fallback_template', e.target.value)} />
          </Field>
          <div>
            <p className="text-sm font-semibold text-stone-800">Prévia com o texto modelo (salve para atualizar)</p>
            <div className="mt-1 max-w-md whitespace-pre-wrap rounded-2xl rounded-tl-sm bg-[#dcf8c6] p-3 text-sm text-stone-900 shadow-sm">{data.preview}</div>
            <p className="mt-1 text-xs text-stone-500">+ o PDF de brinde em seguida. A linha "responda SAIR" é fixa e não pode ser removida.</p>
          </div>
        </div>
      </Card>

      <div className="sticky bottom-0 -mx-4 flex justify-end border-t border-stone-200 bg-stone-50/95 px-4 py-3 backdrop-blur">
        <Button type="submit" disabled={saving}>{saving ? 'Salvando…' : 'Salvar configuração'}</Button>
      </div>
    </form>
  )
}

// ------------------------------------------------------------------ fila e respostas

function Queue({ stats }: { stats: Record<string, number> }) {
  const [msgs, setMsgs] = useState<Page<WaMessage> | null>(null)
  const [replies, setReplies] = useState<Page<WaReply> | null>(null)
  useEffect(() => {
    api.get<Page<WaMessage>>('/api/admin/whatsapp/messages').then(setMsgs)
    api.get<Page<WaReply>>('/api/admin/whatsapp/replies').then(setReplies)
  }, [stats])
  const tiles: [string, number | undefined][] = [
    ['Aguardando o prazo', stats.aguardando_prazo], ['Prontos para enviar', stats.prontos], ['Enviadas hoje', stats.enviados_hoje],
    ['Enviadas no total', stats.sent], ['Falharam / incertas', (stats.failed ?? 0) + (stats.unknown ?? 0)], ['Respostas', stats.respostas],
  ]
  return (
    <>
      <Card title="Fila">
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
          {tiles.map(([label, n]) => (
            <li key={label} className="rounded-lg bg-stone-50 p-3">
              <p className="text-2xl font-bold text-stone-900">{n ?? 0}</p>
              <p className="text-xs text-stone-600">{label}</p>
            </li>
          ))}
        </ul>
        {!msgs ? <Spinner /> : msgs.items.length === 0 ? (
          <p className="mt-4 text-sm text-stone-500">Nenhuma mensagem enviada ainda. Os leads vêm do popup do brinde e, com a S4, do checkout abandonado na Kiwify.</p>
        ) : (
          <ul className="mt-4 divide-y divide-stone-100">
            {msgs.items.map((m) => (
              <li key={m.id} className="py-3 text-sm">
                <div className="flex flex-wrap items-center gap-2">
                  <span className={`rounded px-1.5 py-0.5 text-xs font-semibold ${MSG_STATUS[m.status].cls}`}>{MSG_STATUS[m.status].label}</span>
                  <strong>{m.name ?? '—'}</strong>
                  <span className="font-mono text-xs text-stone-500">{phoneFmt(m.phone)}</span>
                  <span className="text-xs text-stone-500">· {dateTime(m.sent_at ?? m.claimed_at)}</span>
                  {m.text && <span className="text-xs text-stone-500">· {m.ai_used ? 'escrita pela IA' : 'texto modelo'}</span>}
                </div>
                {m.error && <p className="mt-1 text-xs text-red-700">{m.error}</p>}
                {m.text && (
                  <details className="mt-1">
                    <summary className="cursor-pointer text-xs font-semibold text-stone-600">ver mensagem</summary>
                    <p className="mt-1 max-w-md whitespace-pre-wrap rounded-xl bg-[#dcf8c6] p-2.5 text-xs">{m.text}</p>
                  </details>
                )}
              </li>
            ))}
          </ul>
        )}
      </Card>

      <Card title="Respostas dos leads">
        <p className="mb-3 text-sm text-stone-600">Responda pelo celular. Quem escreve SAIR (ou PARAR, CANCELAR…) sai da lista na hora e recebe uma confirmação.</p>
        {!replies ? <Spinner /> : replies.items.length === 0 ? (
          <p className="text-sm text-stone-500">Nenhuma resposta ainda.</p>
        ) : (
          <ul className="divide-y divide-stone-100">
            {replies.items.map((r) => (
              <li key={r.id} className="py-2.5 text-sm">
                <p><strong>{r.name ?? '—'}</strong> <span className="font-mono text-xs text-stone-500">{phoneFmt(r.phone)}</span> <span className="text-xs text-stone-500">· {dateTime(r.received_at)}</span>
                  {r.is_optout && <span className="ml-2 rounded bg-red-50 px-1.5 py-0.5 text-xs font-semibold text-red-800">saiu da lista</span>}</p>
                <p className="mt-0.5 whitespace-pre-wrap text-stone-700">{r.text}</p>
              </li>
            ))}
          </ul>
        )}
      </Card>
    </>
  )
}

// ------------------------------------------------------------------ página

export function WhatsAppPage() {
  const [data, setData] = useState<WaOverview | null>(null)
  const timer = useRef<number>(0)

  // Atualiza sozinho: a cada 3 s enquanto espera o QR/conexão, a cada 15 s no resto.
  useEffect(() => {
    let alive = true
    const tick = async () => {
      try {
        const d = await api.get<WaOverview>('/api/admin/whatsapp')
        if (!alive) return
        setData((prev) => (prev && JSON.stringify(prev.connector) === JSON.stringify(d.connector) && JSON.stringify(prev.stats) === JSON.stringify(d.stats) ? prev : d))
        const fast = ['qr', 'starting', 'disconnected'].includes(d.connector.state)
        timer.current = window.setTimeout(tick, fast ? 3000 : 15000)
      } catch {
        if (alive) timer.current = window.setTimeout(tick, 15000)
      }
    }
    tick()
    return () => { alive = false; window.clearTimeout(timer.current) }
  }, [])

  if (!data) return <Spinner />
  return (
    <div className="space-y-5">
      <PageTitle sub="Vincule o WhatsApp que envia a recaptação e configure a mensagem.">WhatsApp</PageTitle>
      <Connection data={data} onChange={setData} />
      <ConnectorSetup data={data} />
      <SettingsForm key={data.settings.token_created_at ?? 'x'} data={data} onSaved={setData} />
      <Queue stats={data.stats} />
    </div>
  )
}
