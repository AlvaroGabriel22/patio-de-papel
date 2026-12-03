"""Uso:
  python -m patio_conector              conecta o WhatsApp (QR code no painel na 1ª vez), envia a
                                        recaptação pendente, ouve respostas por LISTEN_MINUTES e desliga
  python -m patio_conector --testar-ia  só escreve uma mensagem de exemplo com a IA configurada (não envia nada)
"""

import logging
import signal
import sys

from dotenv import load_dotenv

from .ai import Escritor
from .api import ApiError, PatioApi
from .config import Config
from .runner import Conector
from .whatsapp import CanalWhatsApp


def main() -> int:
    load_dotenv()
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
    logging.getLogger("whatsmeow").setLevel(logging.WARNING)
    try:
        cfg = Config.from_env()
    except ValueError as erro:
        logging.error(str(erro))
        return 2

    escritor = Escritor(
        cfg.ai_provider, ollama_url=cfg.ollama_url, ollama_model=cfg.ollama_model,
        openai_base_url=cfg.openai_base_url, openai_api_key=cfg.openai_api_key, openai_model=cfg.openai_model,
        timeout=cfg.ai_timeout,
    )
    if "--testar-ia" in sys.argv:
        return testar_ia(cfg, escritor)

    conector = Conector(
        PatioApi(cfg.api_url, cfg.token), escritor, CanalWhatsApp,
        session_dir=cfg.session_dir, listen_minutes=cfg.listen_minutes, ai_provider=cfg.ai_provider, ai_model=cfg.ai_model,
    )
    signal.signal(signal.SIGTERM, lambda *_: conector.parar.set())
    try:
        resumo = conector.executar()
    except KeyboardInterrupt:
        conector.parar.set()
        return 130
    except ApiError as erro:
        logging.error(str(erro))
        return 1
    logging.info("Fim: %s enviados, %s falhas, %s sem WhatsApp. %s",
                 resumo["enviados"], resumo["falhas"], resumo["pulados"], resumo["motivo"] or "")
    return 0


def testar_ia(cfg: Config, escritor: Escritor) -> int:
    """Pega a persona e os fatos do painel e mostra a mensagem que sairia para "Maria" (não envia nada)."""
    try:
        ctx = PatioApi(cfg.api_url, cfg.token).config()
    except ApiError as erro:
        logging.error(str(erro))
        return 1
    logging.info("Testando %s / %s…", cfg.ai_provider, cfg.ai_model)
    texto = escritor.escrever(ctx["persona_prompt"], ctx["facts"], "Maria")
    if texto is None:
        logging.error("A IA não produziu um texto aprovado pelas regras; na recaptação sairia o texto modelo do painel.")
        return 1
    print("\n" + ctx["envelope"].replace("{mensagem}", texto) + "\n")
    logging.info("OK: texto aprovado pelas regras (sem preço, desconto, link ou urgência inventados).")
    return 0


if __name__ == "__main__":
    sys.exit(main())
