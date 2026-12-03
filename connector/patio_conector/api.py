"""Cliente da API do Pátio de Papel (/api/connector/*)."""

import logging

import requests

logger = logging.getLogger(__name__)


class ApiError(RuntimeError):
    pass


class PatioApi:
    def __init__(self, base_url: str, token: str, session: requests.Session | None = None, timeout: int = 20):
        self.base_url = base_url
        self.timeout = timeout
        self.http = session or requests.Session()
        self.http.headers.update({"Authorization": f"Bearer {token}", "User-Agent": "PatioConector/1.0"})

    def _call(self, method: str, path: str, json=None, raw: bool = False):
        try:
            res = self.http.request(method, self.base_url + path, json=json, timeout=self.timeout)
        except requests.RequestException as erro:
            raise ApiError(f"API indisponível ({type(erro).__name__})") from None
        if res.status_code == 401:
            raise ApiError("Token do conector inválido. Gere um novo no painel (WhatsApp) e atualize o .env.")
        if not res.ok:
            try:
                msg = res.json().get("error", {}).get("message", "")
            except ValueError:
                msg = ""
            raise ApiError(f"API respondeu HTTP {res.status_code} {msg}".strip())
        return res.content if raw else res.json()

    def status(self, state: str, **extra) -> dict:
        return self._call("POST", "/api/connector/status", {"state": state, **{k: v for k, v in extra.items() if v is not None}})

    def config(self) -> dict:
        """Persona, fatos e envelope atuais, sem reservar nenhum envio."""
        return self._call("GET", "/api/connector/config")

    def claim(self, limit: int = 5) -> dict:
        return self._call("POST", "/api/connector/claim", {"limit": limit})

    def result(self, job_id: int, status: str, **extra) -> None:
        try:
            self._call("POST", f"/api/connector/jobs/{job_id}/result", {"status": status, **extra})
        except ApiError as erro:
            # O envio já aconteceu (ou não); o painel mostra "unknown" se a confirmação não chegar.
            logger.error("Não consegui informar o resultado do envio %s: %s", job_id, erro)

    def contacts(self) -> set[str]:
        return set(self._call("GET", "/api/connector/contacts").get("phones", []))

    def reply(self, phone: str, text: str, wa_message_id: str | None) -> dict:
        return self._call("POST", "/api/connector/replies", {"phone": phone, "text": text, "wa_message_id": wa_message_id})

    def gift(self) -> bytes:
        return self._call("GET", "/api/connector/gift", raw=True)
