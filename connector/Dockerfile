# Conector de WhatsApp do Pátio de Papel. Roda na sua máquina (ou numa VPS), nunca na Hostinger Premium.
# libmagic: a neonize usa para detectar o tipo dos arquivos enviados.
FROM python:3.12-slim
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1
RUN apt-get update && apt-get install -y --no-install-recommends libmagic1 && rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY requirements.txt requirements-dev.txt ./
RUN pip install --no-cache-dir -r requirements.txt -r requirements-dev.txt
COPY patio_conector ./patio_conector
COPY tests ./tests
COPY pytest.ini ./
RUN useradd -m conector && mkdir -p /data && chown conector /data
USER conector
ENV SESSION_DIR=/data
CMD ["python", "-m", "patio_conector"]
