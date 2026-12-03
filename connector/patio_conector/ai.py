"""Texto da recaptação escrito pela IA (Ollama local ou API compatível com OpenAI), com travas.

A IA só escreve o miolo da mensagem. Link do site e "responda SAIR" são colocados pela API (envelope),
então um modelo criativo demais nunca remove o link nem a opção de sair.
Se a IA falhar ou escrever algo fora das regras, usa o texto modelo do painel.
"""

import json
import logging
import re

import requests

logger = logging.getLogger(__name__)

MIN_CHARS = 40
MAX_CHARS = 600
# Nada de preço, porcentagem, link, desconto inventado ou urgência falsa.
PROIBIDO = re.compile(
    r"R\$|\d+\s*%|https?://|www\.|\.com\b|desconto|cupom|promo[cç][aã]o|[uú]ltim[oa]s?\s+(dia|hora|chance|unidade)|"
    r"acaba(ndo)?\b|s[oó] hoje|corr[ae]\b",
    re.IGNORECASE,
)


def limpar(texto: str) -> str:
    texto = re.sub(r"<think>.*?</think>", "", texto, flags=re.S | re.I)  # modelos que "pensam" em voz alta
    texto = texto.strip().strip('"“”\'').strip()
    return re.sub(r"\n{3,}", "\n\n", texto)


def validar(texto: str) -> str | None:
    """Devolve o texto limpo se ele respeita as regras; senão None (usa o modelo)."""
    texto = limpar(texto or "")
    if not (MIN_CHARS <= len(texto) <= MAX_CHARS):
        return None
    if PROIBIDO.search(texto):
        return None
    if texto.count("\n") > 6:
        return None
    return texto


def montar_prompt(persona: str, fatos: dict, primeiro_nome: str) -> list[dict]:
    nome = primeiro_nome or "(sem nome; cumprimente sem nome)"
    return [
        {"role": "system", "content": persona},
        {"role": "user", "content": (
            "Fatos (use só estes, não invente outros):\n"
            + json.dumps(fatos, ensure_ascii=False, indent=1)
            + f"\n\nPrimeiro nome da pessoa: {nome}\n\nEscreva a mensagem agora."
        )},
    ]


class SemResposta(RuntimeError):
    pass


class Escritor:
    def __init__(self, provider: str, *, ollama_url: str = "", ollama_model: str = "", openai_base_url: str = "",
                 openai_api_key: str = "", openai_model: str = "", timeout: int = 90, http=None):
        self.provider = provider
        self.ollama_url, self.ollama_model = ollama_url, ollama_model
        self.openai_base_url, self.openai_api_key, self.openai_model = openai_base_url, openai_api_key, openai_model
        self.timeout = timeout
        self.http = http or requests

    def escrever(self, persona: str, fatos: dict, primeiro_nome: str) -> str | None:
        if self.provider == "none":
            return None
        mensagens = montar_prompt(persona, fatos, primeiro_nome)
        try:
            bruto = self._ollama(mensagens) if self.provider == "ollama" else self._openai(mensagens)
        except SemResposta as erro:
            logger.warning("%s Usando o texto modelo.", erro)
            return None
        except Exception as erro:  # IA fora do ar não pode travar o envio: cai no texto modelo
            logger.warning("IA indisponível (%s); usando o texto modelo.", type(erro).__name__)
            return None
        texto = validar(bruto)
        if texto is None:
            logger.warning("Texto da IA fora das regras; usando o texto modelo.")
        return texto

    def _ollama(self, mensagens: list[dict]) -> str:
        res = self.http.post(f"{self.ollama_url}/api/chat", json={
            "model": self.ollama_model, "messages": mensagens, "stream": False, "think": False,
            "options": {"temperature": 0.7, "num_predict": 1024},
        }, timeout=self.timeout)
        res.raise_for_status()
        dados = res.json()
        texto = dados.get("message", {}).get("content", "")
        if not texto.strip():
            if dados.get("message", {}).get("thinking") or dados.get("done_reason") == "length":
                raise SemResposta(
                    f"O modelo {self.ollama_model} gastou a resposta inteira 'pensando' e não escreveu a mensagem. "
                    "Use um modelo sem raciocínio, ex.: gemma3:4b ou llama3.2:3b (ollama pull gemma3:4b)."
                )
            raise SemResposta(f"O modelo {self.ollama_model} devolveu uma resposta vazia.")
        return texto

    def _openai(self, mensagens: list[dict]) -> str:
        res = self.http.post(f"{self.openai_base_url}/chat/completions", json={
            "model": self.openai_model, "messages": mensagens, "temperature": 0.7, "max_tokens": 300,
        }, headers={"Authorization": f"Bearer {self.openai_api_key}"}, timeout=self.timeout)
        res.raise_for_status()
        return res.json()["choices"][0]["message"]["content"]
