import hashlib

import pytest

from patio_conector.api import ApiError
from patio_conector.runner import Conector
from patio_conector.whatsapp import MensagemRecebida, NaoConectado

PDF = b"%PDF-1.4 brinde"
ENVELOPE = "{mensagem}\n\nSe quiser voltar para o kit completo: https://site?utm_source=whatsapp\n\nPara não receber mais mensagens, responda SAIR."


def lote(jobs, reason=None):
    return {
        "jobs": jobs, "reason": reason, "persona_prompt": "persona", "facts": {"produto": "Kit"},
        "envelope": ENVELOPE, "interval_seconds": [25, 75],
        "gift": {"url": "/api/connector/gift", "sha256": hashlib.sha256(PDF).hexdigest(), "filename": "Presente.pdf"},
    }


def job(i, phone="5511987654321"):
    return {"id": i, "phone": phone, "first_name": "Ana", "fallback_text": f"Oi, Ana! texto modelo {i}"}


class FakeApi:
    def __init__(self, lotes, logout_apos=None):
        self.lotes = list(lotes)
        self.estados, self.resultados, self.respostas = [], [], []
        self.logout_apos = logout_apos
        self.contatos = {"5511900000000"}
        self.pdf = PDF

    def status(self, state, **extra):
        self.estados.append((state, extra))
        return {"logout": self.logout_apos is not None and len(self.estados) > self.logout_apos}

    def claim(self, limit=5):
        return self.lotes.pop(0) if self.lotes else lote([], "nada_pendente")

    def result(self, job_id, status, **extra):
        self.resultados.append((job_id, status, extra))

    def contacts(self):
        return set(self.contatos)

    def reply(self, phone, text, wa_message_id):
        self.respostas.append((phone, text))
        if text.lower() == "sair":
            return {"stored": True, "optout": True, "confirm_text": "Pronto, saiu."}
        return {"stored": True, "optout": False}

    def gift(self):
        return self.pdf


class FakeCanal:
    def __init__(self, session_dir, **callbacks):
        self.cb = callbacks
        self.enviados = []
        self.sem_whatsapp = set()
        self.falha_texto = None
        self.falha_pdf = None
        self.conecta = True
        self.desvinculou = False

    def iniciar(self):
        self.cb["ao_receber_qr"]("2@QR-DE-TESTE")
        if self.conecta:
            self.cb["ao_conectar"]("5511999990000")

    def aguardar_conexao(self, timeout):
        return self.conecta

    def tem_whatsapp(self, telefone):
        return None if telefone in self.sem_whatsapp else f"jid:{telefone}"

    def enviar_texto(self, destino, texto):
        if self.falha_texto:
            raise self.falha_texto
        self.enviados.append(("texto", destino, texto))
        return "MSG1"

    def enviar_pdf(self, destino, dados, nome):
        if self.falha_pdf:
            raise self.falha_pdf
        self.enviados.append(("pdf", destino, nome, dados))
        return "MSG2"

    def desvincular(self):
        self.desvinculou = True

    def encerrar(self):
        pass


class FakeEscritor:
    def __init__(self, texto="Oi, Ana! Texto da IA com carinho para vocês."):
        self.texto = texto

    def escrever(self, persona, fatos, nome):
        return self.texto


def conector(tmp_path, api, escritor=None, **canal):
    pausas = []
    c = Conector(api, escritor or FakeEscritor(), lambda d, **cb: FakeCanal(d, **cb), session_dir=str(tmp_path),
                 listen_minutes=0, ai_provider="ollama", ai_model="qwen", dormir=pausas.append, heartbeat_segundos=999)
    for k, v in canal.items():
        setattr(c.canal, k, v)
    return c, pausas


def test_fluxo_completo_texto_pdf_e_resultado(tmp_path):
    api = FakeApi([lote([job(1), job(2, "5521987654321")])])
    c, pausas = conector(tmp_path, api)
    resumo = c.executar()

    assert resumo["enviados"] == 2
    assert [e[0] for e in api.estados][:3] == ["starting", "qr", "connected"]
    assert api.estados[1][1]["qr"] == "2@QR-DE-TESTE"
    assert api.estados[-1][0] == "stopped"
    tipos = [(e[0], e[1]) for e in c.canal.enviados]
    assert tipos == [("texto", "jid:5511987654321"), ("pdf", "jid:5511987654321"), ("texto", "jid:5521987654321"), ("pdf", "jid:5521987654321")]
    texto = c.canal.enviados[0][2]
    assert texto.startswith("Oi, Ana! Texto da IA") and texto.endswith("responda SAIR.") and "utm_source=whatsapp" in texto
    assert c.canal.enviados[1][3] == PDF
    assert api.resultados[0] == (1, "sent", {"text": texto, "ai_used": True, "wa_message_id": "MSG1", "error": None})
    assert len(pausas) == 1 and 25 <= pausas[0] <= 75, "pausa entre leads"
    assert resumo["motivo"] == "Nenhum lead pendente no momento."


def test_sem_ia_usa_texto_modelo(tmp_path):
    api = FakeApi([lote([job(1)])])
    c, _ = conector(tmp_path, api, FakeEscritor(None))
    c.executar()
    assert c.canal.enviados[0][2].startswith("Oi, Ana! texto modelo 1")
    assert api.resultados[0][2]["ai_used"] is False


def test_numero_sem_whatsapp_e_pulado(tmp_path):
    api = FakeApi([lote([job(1)])])
    c, _ = conector(tmp_path, api)
    c.canal.sem_whatsapp = {"5511987654321"}
    c.executar()
    assert api.resultados == [(1, "skipped", {"error": "Número sem WhatsApp"})]
    assert c.canal.enviados == []


def test_desconectado_antes_do_envio_e_falha_segura(tmp_path):
    api = FakeApi([lote([job(1)])])
    c, _ = conector(tmp_path, api)
    c.canal.falha_texto = NaoConectado("not connected")
    c.executar()
    assert api.resultados[0][1] == "failed"


def test_erro_durante_envio_vira_incerto_e_nao_repete(tmp_path):
    api = FakeApi([lote([job(1)])])
    c, _ = conector(tmp_path, api)
    c.canal.falha_texto = TimeoutError("timeout")
    c.executar()
    assert api.resultados[0][1] == "unknown"
    assert "sem confirmação" in api.resultados[0][2]["error"]


def test_pdf_falhou_mas_texto_foi(tmp_path):
    api = FakeApi([lote([job(1)])])
    c, _ = conector(tmp_path, api)
    c.canal.falha_pdf = RuntimeError("upload")
    c.executar()
    assert api.resultados[0][1] == "sent"
    assert "PDF não foi" in api.resultados[0][2]["error"]


def test_brinde_corrompido_interrompe(tmp_path):
    api = FakeApi([lote([job(1)])])
    api.pdf = b"outro arquivo"
    c, _ = conector(tmp_path, api)
    with pytest.raises(ApiError):
        c.executar()
    assert c.canal.enviados == []


def test_brinde_fica_em_cache(tmp_path):
    api = FakeApi([lote([job(1)])])
    c, _ = conector(tmp_path, api)
    c.executar()
    api2 = FakeApi([lote([job(2)])])
    api2.pdf = b"nao deveria baixar"
    c2, _ = conector(tmp_path, api2)
    c2.executar()
    assert c2.canal.enviados[1][3] == PDF


def test_qr_nao_lido_nao_envia_nada(tmp_path):
    api = FakeApi([lote([job(1)])])
    c, _ = conector(tmp_path, api, conecta=False)
    c.canal.conecta = False
    resumo = c.executar(aguardar_conexao_segundos=0)
    assert "não conectou" in resumo["motivo"]
    assert api.resultados == []


def test_painel_pede_desvincular(tmp_path):
    api = FakeApi([lote([job(1)])], logout_apos=2)
    c, _ = conector(tmp_path, api)
    c.executar()
    assert c.canal.desvinculou
    assert ("logged_out", {"ai_provider": "ollama", "ai_model": "qwen", "version": "1.0.0"}) in api.estados
    assert api.resultados == [], "não envia nada depois de desvincular"


def test_respostas_so_de_leads_e_saida_da_lista(tmp_path):
    api = FakeApi([])
    c, _ = conector(tmp_path, api)
    c.executar()
    c.canal.enviados.clear()
    c._mensagem(MensagemRecebida("5521911112222", "oi, tudo bem?", "X1"))   # contato pessoal: ignorado
    c._mensagem(MensagemRecebida("5511900000000", "Que lindo!", "X2"))
    c._mensagem(MensagemRecebida("5511900000000", "sair", "X3"))
    assert api.respostas == [("5511900000000", "Que lindo!"), ("5511900000000", "sair")]
    assert c.canal.enviados == [("texto", "jid:5511900000000", "Pronto, saiu.")]


def test_situacao_do_lead_chega_na_ia(tmp_path):
    vistos = []

    class Escritor:
        def escrever(self, persona, fatos, nome):
            vistos.append(fatos["situacao"])
            return None

    j = job(1)
    j["situacao"] = "Deixou o WhatsApp no site e já baixou o presente grátis"
    api = FakeApi([lote([j])])
    c, _ = conector(tmp_path, api, Escritor())
    c.executar()
    assert vistos == ["Deixou o WhatsApp no site e já baixou o presente grátis"]
