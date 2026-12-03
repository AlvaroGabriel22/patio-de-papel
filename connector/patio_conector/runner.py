"""Uma "rodada" do conector: conecta, envia a recaptação pendente, ouve respostas e desliga.

Pensado para rodar quando você quiser (ex.: 1x por semana). A API decide quem recebe e quando
(nunca antes do prazo mínimo, só no horário permitido, até o limite do dia); o conector só executa.
"""

import hashlib
import logging
import os
import random
import threading
import time
from typing import Callable

from . import __version__
from .ai import Escritor
from .api import ApiError, PatioApi
from .whatsapp import MensagemRecebida, NaoConectado

logger = logging.getLogger(__name__)

MOTIVOS = {
    "desativado": "Recaptação desligada no painel.",
    "configuracao_incompleta": "Falta escolher o PDF de brinde ou o link do site no painel.",
    "fora_do_horario": "Fora do horário de envio configurado.",
    "limite_diario": "Limite diário de envios atingido.",
    "nada_pendente": "Nenhum lead pendente no momento.",
}


class Conector:
    def __init__(self, api: PatioApi, escritor: Escritor, fabrica_canal: Callable[..., object], *,
                 session_dir: str, listen_minutes: int, ai_provider: str, ai_model: str,
                 dormir: Callable[[float], None] = time.sleep, heartbeat_segundos: float = 20):
        self.api = api
        self.escritor = escritor
        self.session_dir = session_dir
        self.listen_minutes = listen_minutes
        self.ai = {"ai_provider": ai_provider, "ai_model": ai_model, "version": __version__}
        self.dormir = dormir
        self.heartbeat_segundos = heartbeat_segundos
        self.estado = "starting"
        self.telefone: str | None = None
        self.contatos: set[str] = set()
        self.parar = threading.Event()
        self.desvinculado = threading.Event()
        self.canal = fabrica_canal(
            session_dir,
            ao_receber_qr=self._qr,
            ao_conectar=self._conectou,
            ao_desconectar=lambda: self._mudar("disconnected"),
            ao_sair=self._saiu,
            ao_receber_mensagem=self._mensagem,
        )

    # ------------------------------------------------------------------ eventos do WhatsApp

    def _mudar(self, estado: str, **extra) -> dict:
        self.estado = estado
        try:
            resp = self.api.status(estado, phone=self.telefone, **self.ai, **extra)
        except ApiError as erro:
            logger.warning("Não consegui avisar o painel (%s)", erro)
            return {}
        if resp.get("logout") and not self.desvinculado.is_set():
            logger.info("Painel pediu para desvincular o WhatsApp.")
            self.desvinculado.set()
            try:
                self.canal.desvincular()
            finally:
                self._saiu()
        return resp

    def _qr(self, qr: str) -> None:
        logger.info("QR code novo: abra o painel → WhatsApp e leia com o celular.")
        self._mudar("qr", qr=qr)

    def _conectou(self, telefone: str) -> None:
        self.telefone = telefone or None
        logger.info("WhatsApp conectado (%s).", telefone or "número não informado")
        self._mudar("connected")

    def _saiu(self) -> None:
        logger.warning("WhatsApp desvinculado. Na próxima execução o painel mostra um QR code novo.")
        self.telefone = None
        self.desvinculado.set()
        self.parar.set()
        try:
            self.api.status("logged_out", **self.ai)
        except ApiError:
            pass

    def _mensagem(self, m: MensagemRecebida) -> None:
        # Só respostas de quem recebeu a recaptação vão para a API; o resto do WhatsApp fica privado.
        if m.telefone not in self.contatos:
            return
        try:
            r = self.api.reply(m.telefone, m.texto, m.mensagem_id)
        except ApiError as erro:
            logger.warning("Resposta de lead não registrada (%s)", erro)
            return
        if r.get("optout") and r.get("confirm_text"):
            logger.info("Lead pediu para sair da lista.")
            try:
                destino = self.canal.tem_whatsapp(m.telefone) or m.telefone
                self.canal.enviar_texto(destino, r["confirm_text"])
            except Exception:
                logger.warning("Não consegui confirmar a saída da lista para o lead.")

    # ------------------------------------------------------------------ rodada

    def executar(self, aguardar_conexao_segundos: float = 300) -> dict:
        resumo = {"enviados": 0, "falhas": 0, "pulados": 0, "motivo": None}
        self._mudar("starting")
        batimento = threading.Thread(target=self._batimentos, daemon=True)
        batimento.start()
        self.canal.iniciar()
        try:
            if not self.canal.aguardar_conexao(aguardar_conexao_segundos):
                resumo["motivo"] = "WhatsApp não conectou (QR code não lido a tempo?)."
                return resumo
            if self.parar.is_set():
                return resumo
            self.contatos = self.api.contacts()
            self._enviar_pendentes(resumo)
            if self.listen_minutes and not self.parar.is_set():
                logger.info("Fila concluída. Ouvindo respostas por %s min (Ctrl+C para sair).", self.listen_minutes)
                self.parar.wait(self.listen_minutes * 60)
            return resumo
        finally:
            self.parar.set()
            if not self.desvinculado.is_set():
                try:
                    self.api.status("stopped", phone=self.telefone, **self.ai)
                except ApiError:
                    pass
            self.canal.encerrar()

    def _batimentos(self) -> None:
        while not self.parar.wait(self.heartbeat_segundos):
            if self.estado != "qr":  # no QR, cada código novo já é um "batimento"
                self._mudar(self.estado)

    def _enviar_pendentes(self, resumo: dict) -> None:
        brinde: bytes | None = None
        primeiro = True
        while not self.parar.is_set():
            lote = self.api.claim(limit=5)
            jobs = lote.get("jobs", [])
            if not jobs:
                resumo["motivo"] = MOTIVOS.get(lote.get("reason"), lote.get("reason"))
                logger.info(resumo["motivo"])
                return
            if brinde is None:
                brinde = self._baixar_brinde(lote["gift"])
            pausa_min, pausa_max = lote.get("interval_seconds", [25, 75])
            for job in jobs:
                if self.parar.is_set():
                    # Reserva fica sem resposta e vira "unknown" no painel; não reenviamos às cegas.
                    return
                if not primeiro:
                    self.dormir(random.uniform(pausa_min, pausa_max))  # ritmo humano: evita bloqueio do número
                primeiro = False
                self._enviar_um(job, lote, brinde, resumo)

    def _enviar_um(self, job: dict, lote: dict, brinde: bytes, resumo: dict) -> None:
        telefone = job["phone"]
        try:
            destino = self.canal.tem_whatsapp(telefone)
        except NaoConectado as erro:
            self.api.result(job["id"], "failed", error=f"WhatsApp desconectado: {erro}")
            resumo["falhas"] += 1
            return
        except Exception as erro:
            self.api.result(job["id"], "failed", error=f"Não consegui verificar o número ({type(erro).__name__})")
            resumo["falhas"] += 1
            return
        if destino is None:
            self.api.result(job["id"], "skipped", error="Número sem WhatsApp")
            resumo["pulados"] += 1
            return

        fatos = {**lote["facts"], "situacao": job.get("situacao") or lote["facts"].get("situacao")}
        texto_ia = self.escritor.escrever(lote["persona_prompt"], fatos, job.get("first_name", ""))
        miolo = texto_ia or job["fallback_text"]
        mensagem = lote["envelope"].replace("{mensagem}", miolo)

        try:
            msg_id = self.canal.enviar_texto(destino, mensagem)
        except NaoConectado as erro:
            self.api.result(job["id"], "failed", error=f"WhatsApp desconectado antes do envio: {erro}")
            resumo["falhas"] += 1
            return
        except Exception as erro:
            # Pode ter saído: não repetir (o painel mostra como "incerto").
            self.api.result(job["id"], "unknown", text=mensagem, ai_used=bool(texto_ia), error=f"Envio sem confirmação ({type(erro).__name__})")
            resumo["falhas"] += 1
            return

        erro_pdf = None
        try:
            self.canal.enviar_pdf(destino, brinde, lote["gift"]["filename"])
        except Exception as erro:
            erro_pdf = f"Texto enviado, mas o PDF não foi ({type(erro).__name__})"
            logger.warning(erro_pdf)
        self.api.result(job["id"], "sent", text=mensagem, ai_used=bool(texto_ia), wa_message_id=msg_id, error=erro_pdf)
        self.contatos.add(telefone)
        resumo["enviados"] += 1
        logger.info("Recaptação enviada (%s, %s).", telefone[:6] + "…", "IA" if texto_ia else "texto modelo")

    def _baixar_brinde(self, gift: dict) -> bytes:
        """Baixa o PDF uma vez e guarda em cache pelo sha256."""
        cache = os.path.join(self.session_dir, f"brinde-{gift['sha256'][:16]}.pdf")
        if os.path.exists(cache):
            with open(cache, "rb") as f:
                dados = f.read()
            if hashlib.sha256(dados).hexdigest() == gift["sha256"]:
                return dados
        dados = self.api.gift()
        if hashlib.sha256(dados).hexdigest() != gift["sha256"]:
            raise ApiError("PDF de brinde corrompido no download")
        os.makedirs(self.session_dir, exist_ok=True)
        with open(cache, "wb") as f:
            f.write(dados)
        return dados
