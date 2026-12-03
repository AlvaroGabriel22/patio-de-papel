# Conector de WhatsApp — Pátio de Papel

Envia a recaptação de quem abandonou o checkout: mensagem escrita pela IA (persona Pátio de Papel) + PDF de brinde + link do site.
Quem decide **quem** recebe e **quando** é a API (painel → WhatsApp). O conector só executa.

## Primeira vez
1. Painel → **WhatsApp** → **Gerar token do conector** e copie a linha `PATIO_CONNECTOR_TOKEN=...`.
2. `cp connector/.env.example connector/.env` e cole o token; em produção, `PATIO_API_URL=https://seudominio.com.br`.
3. Escolha a IA no `.env` (Ollama local com um modelo **sem raciocínio**, ex. `gemma3:4b`, ou uma API compatível com OpenAI).
4. Teste a IA sem enviar nada: `docker compose --profile whatsapp run --rm whatsapp python -m patio_conector --testar-ia`
5. Rode: `docker compose --profile whatsapp run --rm whatsapp` e leia o QR code que aparece no painel
   (WhatsApp do celular → Aparelhos conectados → Conectar um aparelho).

## Depois
Rode o mesmo comando quando quiser enviar (ex.: 1x por semana). A sessão fica em `connector/data/` — não apague
nem comite essa pasta. Para trocar de número, use **Desvincular WhatsApp** no painel.

Use um número separado do pessoal: envio automatizado por WhatsApp Web pode levar a bloqueio pelo WhatsApp.
