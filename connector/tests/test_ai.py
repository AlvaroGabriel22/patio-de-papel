import pytest

from patio_conector.ai import Escritor, validar


BOM = "Oi, Ana! Aqui é da Pátio de Papel. Separei uma atividade de Natal para vocês imprimirem hoje. O kit completo continua lá se quiser."


@pytest.mark.parametrize("texto", [
    "Oi, Ana! Só hoje: 50% de desconto no kit, corre!",
    "Oi, Ana! O kit está por R$ 9,90. Aproveita!",
    "Oi, Ana! Veja em https://outrosite.com o presente que separei para vocês.",
    "Oi, Ana! Use o cupom NATAL para ganhar um presente especial hoje.",
    "Oi, Ana! Últimas horas para garantir o kit de Natal das crianças!",
    "curto",
    "x" * 700,
])
def test_rejeita_texto_fora_das_regras(texto):
    assert validar(texto) is None


def test_aceita_texto_bom_e_limpa_aspas_e_pensamento():
    assert validar(BOM) == BOM
    assert validar(f'<think>vou ser gentil</think>\n"{BOM}"') == BOM


class Resp:
    def __init__(self, data, status=200):
        self.data, self.status_code = data, status

    def raise_for_status(self):
        if self.status_code >= 400:
            raise RuntimeError("http")

    def json(self):
        return self.data


class Http:
    def __init__(self, resp=None, erro=None):
        self.resp, self.erro, self.chamadas = resp, erro, []

    def post(self, url, json=None, headers=None, timeout=None):
        self.chamadas.append({"url": url, "json": json, "headers": headers})
        if self.erro:
            raise self.erro
        return self.resp


def test_ollama_monta_pedido_com_persona_fatos_e_nome():
    http = Http(Resp({"message": {"content": BOM}}))
    e = Escritor("ollama", ollama_url="http://ollama:11434", ollama_model="qwen3-vl:2b", http=http)
    assert e.escrever("PERSONA PATIO", {"produto": "Kit Natal 20 Dias"}, "Ana") == BOM
    pedido = http.chamadas[0]
    assert pedido["url"] == "http://ollama:11434/api/chat"
    assert pedido["json"]["think"] is False and pedido["json"]["stream"] is False
    assert pedido["json"]["messages"][0] == {"role": "system", "content": "PERSONA PATIO"}
    assert "Kit Natal 20 Dias" in pedido["json"]["messages"][1]["content"]
    assert "Ana" in pedido["json"]["messages"][1]["content"]


def test_api_compativel_openai_envia_chave():
    http = Http(Resp({"choices": [{"message": {"content": BOM}}]}))
    e = Escritor("openai", openai_base_url="https://api.groq.com/openai/v1", openai_api_key="k", openai_model="m", http=http)
    assert e.escrever("p", {}, "Ana") == BOM
    assert http.chamadas[0]["url"].endswith("/chat/completions")
    assert http.chamadas[0]["headers"]["Authorization"] == "Bearer k"


def test_ia_fora_do_ar_ou_texto_ruim_volta_none():
    assert Escritor("ollama", http=Http(erro=ConnectionError("recusado"))).escrever("p", {}, "Ana") is None
    assert Escritor("ollama", http=Http(Resp({"message": {"content": "50% OFF só hoje!!"}}))).escrever("p", {}, "Ana") is None
    assert Escritor("none").escrever("p", {}, "Ana") is None


def test_modelo_que_so_pensa_gera_aviso_claro(caplog):
    http = Http(Resp({"message": {"content": "", "thinking": "hmm..."}, "done_reason": "length"}))
    e = Escritor("ollama", ollama_model="qwen3-vl:2b", http=http)
    assert e.escrever("p", {}, "Ana") is None
    assert "gemma3:4b" in caplog.text
