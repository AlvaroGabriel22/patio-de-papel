"""Configuração vinda do ambiente (.env)."""

from dataclasses import dataclass
import os


@dataclass(frozen=True)
class Config:
    api_url: str
    token: str
    ai_provider: str
    ollama_url: str
    ollama_model: str
    openai_base_url: str
    openai_api_key: str
    openai_model: str
    ai_timeout: int
    session_dir: str
    listen_minutes: int

    @classmethod
    def from_env(cls) -> "Config":
        provider = os.getenv("AI_PROVIDER", "ollama").strip().lower()
        if provider not in ("ollama", "openai", "none"):
            raise ValueError("AI_PROVIDER deve ser ollama, openai ou none")
        cfg = cls(
            api_url=os.getenv("PATIO_API_URL", "").rstrip("/"),
            token=os.getenv("PATIO_CONNECTOR_TOKEN", "").strip(),
            ai_provider=provider,
            ollama_url=os.getenv("OLLAMA_URL", "http://localhost:11434").rstrip("/"),
            ollama_model=os.getenv("OLLAMA_MODEL", "qwen3-vl:2b"),
            openai_base_url=os.getenv("OPENAI_BASE_URL", "https://api.groq.com/openai/v1").rstrip("/"),
            openai_api_key=os.getenv("OPENAI_API_KEY", "").strip(),
            openai_model=os.getenv("OPENAI_MODEL", "llama-3.3-70b-versatile"),
            ai_timeout=int(os.getenv("AI_TIMEOUT_SECONDS", "90")),
            session_dir=os.getenv("SESSION_DIR", "./data"),
            listen_minutes=max(0, int(os.getenv("LISTEN_MINUTES", "10"))),
        )
        if not cfg.api_url or not cfg.token:
            raise ValueError("Configure PATIO_API_URL e PATIO_CONNECTOR_TOKEN (gere o token no painel → WhatsApp)")
        if provider == "openai" and not cfg.openai_api_key:
            raise ValueError("AI_PROVIDER=openai precisa de OPENAI_API_KEY")
        return cfg

    @property
    def ai_model(self) -> str:
        return {"ollama": self.ollama_model, "openai": self.openai_model}.get(self.ai_provider, "-")
