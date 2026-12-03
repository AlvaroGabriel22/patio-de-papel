#!/usr/bin/env bash
# Manutenção do servidor sem SSH (usa OPS_TOKEN de .deploy/kit-natal.env).
#   bash scripts/prod-ops.sh migrate                    aplica migrations pendentes (+ seed na 1ª vez)
#   bash scripts/prod-ops.sh upload-pdfs pasta/         envia os PDFs da entrega para fora do public_html
#   bash scripts/prod-ops.sh delivery-test email [oficina]   manda o e-mail de entrega de teste
#   bash scripts/prod-ops.sh diag                       confere configuração, banco, uploads e IP atrás do CDN
#   bash scripts/prod-ops.sh admin create email@x       cria admin (senha digitada aqui, sem eco)
#   bash scripts/prod-ops.sh admin password|reset-2fa|unlock email@x
set -euo pipefail
cd "$(dirname "$0")/.."
BASE=${BASE_URL:-https://fluxlabio.tech}
TOKEN=$(grep -E '^OPS_TOKEN=' .deploy/kit-natal.env | cut -d= -f2-)
[[ -n "$TOKEN" ]] || { echo "OPS_TOKEN não encontrado em .deploy/kit-natal.env" >&2; exit 1; }

call() { curl -sS --fail-with-body -X POST -H "X-Ops-Token: $TOKEN" -H 'Content-Type: application/json' "$BASE$1" ${2:+--data-binary @-} <<<"${2:-}"; echo; }

case "${1:-}" in
  migrate) call /api/ops/migrate ;;
  upload-pdfs)
    dir=${2:?pasta com os PDFs}
    for f in "$dir"/*.pdf; do
      printf '%s → ' "$(basename "$f")"
      curl -sS --fail-with-body -X POST -H "X-Ops-Token: $TOKEN" -F "file=@$f;type=application/pdf" "$BASE/api/ops/deliverable"; echo
    done ;;
  delivery-test)
    to=${2:?email}; of=false; [[ "${3:-}" == oficina ]] && of=true
    call /api/ops/delivery-test "$(python3 -c 'import json,sys; print(json.dumps({"email":sys.argv[1],"oficina":sys.argv[2]=="true"}))' "$to" "$of")" ;;
  diag) curl -sS --fail-with-body -H "X-Ops-Token: $TOKEN" "$BASE/api/ops/diag?checks=${CHECKS:-1}" | python3 -m json.tool ;;
  admin)
    action=${2:?ação}; email=${3:?email}; pass=""
    if [[ "$action" == create || "$action" == password ]]; then
      read -rsp "Senha (mín. 12 caracteres): " pass; echo
      read -rsp "Repita a senha: " pass2; echo
      [[ "$pass" == "$pass2" ]] || { echo "As senhas não conferem." >&2; exit 1; }
    fi
    body=$(python3 -c 'import json,sys; print(json.dumps({"action":sys.argv[1],"email":sys.argv[2],"password":sys.argv[3]}))' "$action" "$email" "$pass")
    call /api/ops/admin "$body" ;;
  *) sed -n '2,6p' "$0"; exit 1 ;;
esac
