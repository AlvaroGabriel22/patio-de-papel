"""Canal WhatsApp via neonize (whatsmeow) — o mesmo tipo de conexão do whats-manha.

É o único arquivo que conhece a neonize. Para migrar para a API oficial da Meta no futuro,
basta outra classe com os mesmos métodos (iniciar, aguardar_conexao, tem_whatsapp, enviar_texto,
enviar_pdf, desvincular, encerrar).
"""

from dataclasses import dataclass
import logging
import os
import threading
from typing import Callable

logger = logging.getLogger(__name__)


class NaoConectado(RuntimeError):
    """O WhatsApp caiu ANTES do envio: é seguro tentar de novo depois."""


@dataclass
class MensagemRecebida:
    telefone: str          # só dígitos, ex.: 5511987654321
    texto: str
    mensagem_id: str | None


class CanalWhatsApp:
    def __init__(self, session_dir: str,
                 ao_receber_qr: Callable[[str], None],
                 ao_conectar: Callable[[str], None],
                 ao_desconectar: Callable[[], None],
                 ao_sair: Callable[[], None],
                 ao_receber_mensagem: Callable[[MensagemRecebida], None]):
        from neonize.client import NewClient  # import tardio: os testes não precisam da lib
        from neonize.events import ConnectedEv, DisconnectedEv, LoggedOutEv, MessageEv

        os.makedirs(session_dir, exist_ok=True)
        self.cliente = NewClient(os.path.join(session_dir, "sessao_whatsapp.db"))
        self.conectado = threading.Event()
        self._thread: threading.Thread | None = None

        @self.cliente.event.qr
        def _qr(_client, dados: bytes):
            ao_receber_qr(dados.decode() if isinstance(dados, bytes) else str(dados))

        @self.cliente.event(ConnectedEv)
        def _conectado(client, _evento):
            self.conectado.set()
            ao_conectar(self.meu_numero())

        @self.cliente.event(DisconnectedEv)
        def _desconectado(_client, _evento):
            self.conectado.clear()
            ao_desconectar()

        @self.cliente.event(LoggedOutEv)
        def _saiu(_client, _evento):
            self.conectado.clear()
            ao_sair()

        @self.cliente.event(MessageEv)
        def _mensagem(_client, evento):
            try:
                m = extrair_mensagem(evento)
            except Exception:
                logger.exception("Mensagem recebida em formato inesperado")
                return
            if m is not None:
                ao_receber_mensagem(m)

    # ------------------------------------------------------------------ ciclo de vida

    def iniciar(self) -> None:
        """connect() da neonize bloqueia; roda numa thread separada."""
        self._thread = threading.Thread(target=self.cliente.connect, name="neonize", daemon=True)
        self._thread.start()

    def aguardar_conexao(self, timeout: float | None) -> bool:
        return self.conectado.wait(timeout=timeout)

    def meu_numero(self) -> str:
        try:
            return self.cliente.get_me().JID.User
        except Exception:
            return ""

    def desvincular(self) -> None:
        self.cliente.logout()

    def encerrar(self) -> None:
        try:
            self.cliente.disconnect()
        except Exception:
            pass

    # ------------------------------------------------------------------ envio

    def tem_whatsapp(self, telefone: str):
        """Devolve o JID certo do número (resolve o 9º dígito de números antigos) ou None se não tiver WhatsApp."""
        self._exigir_conexao()
        respostas = self.cliente.is_on_whatsapp("+" + telefone)
        for r in respostas:
            if getattr(r, "IsIn", False):
                return r.JID
        return None

    def enviar_texto(self, destino, texto: str) -> str | None:
        self._exigir_conexao()
        try:
            resp = self.cliente.send_message(destino, texto)
        except Exception as erro:
            self._converter_erro(erro)
            raise
        return getattr(resp, "ID", None)

    def enviar_pdf(self, destino, dados: bytes, nome_arquivo: str) -> str | None:
        self._exigir_conexao()
        try:
            msg = self.cliente.build_document_message(dados, filename=nome_arquivo, title=nome_arquivo, mimetype="application/pdf")
            resp = self.cliente.send_message(destino, msg)
        except Exception as erro:
            self._converter_erro(erro)
            raise
        return getattr(resp, "ID", None)

    def _exigir_conexao(self) -> None:
        if not self.conectado.is_set():
            raise NaoConectado("WhatsApp desconectado")

    def _converter_erro(self, erro: Exception) -> None:
        # Mesma regra do whats-manha: só "não conectado" é falha garantidamente ANTES do envio.
        texto = str(erro).lower()
        if "client is nil" in texto or "not connected" in texto:
            self.conectado.clear()
            raise NaoConectado(str(erro)) from erro


def extrair_mensagem(evento) -> MensagemRecebida | None:
    """Só conversas privadas, recebidas (não enviadas por nós), com texto e com número de telefone conhecido."""
    from neonize.utils import extract_text

    origem = evento.Info.MessageSource
    if origem.IsFromMe or origem.IsGroup or origem.Chat.Server not in ("s.whatsapp.net", "lid"):
        return None
    texto = (extract_text(evento.Message) or "").strip()
    if not texto:
        return None
    telefone = None
    # Conversas novas podem vir com LID (id anônimo); o telefone fica no Sender/SenderAlt.
    for jid in (origem.Chat, origem.Sender, getattr(origem, "SenderAlt", None)):
        if jid is not None and getattr(jid, "Server", "") == "s.whatsapp.net" and str(getattr(jid, "User", "")).isdigit():
            telefone = jid.User
            break
    if telefone is None:
        return None
    return MensagemRecebida(telefone, texto[:1000], evento.Info.ID or None)
