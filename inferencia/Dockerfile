# Imagen alternativa del servidor de inferencia (RunPod "Custom template" o cualquier host con GPU).
# Incluye el entorno principal (pip) + Tesseract del sistema. Ollama se ejecuta aparte
# (o con iniciar_ollama.sh dentro del contenedor si se usa como Pod).
FROM pytorch/pytorch:2.5.1-cuda12.4-cudnn9-runtime

ENV DEBIAN_FRONTEND=noninteractive \
    PYTHONUNBUFFERED=1 \
    MODELOS_DIR=/app/modelos \
    PUERTO=8000

RUN apt-get update && apt-get install -y --no-install-recommends \
        libgl1 libglib2.0-0 git curl zstd tesseract-ocr \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY requirements-venv.txt .
RUN pip install --no-cache-dir -r requirements-venv.txt pytesseract==0.3.13

COPY . .
# Modelos de M1 verificados por SHA-256 + pesos YOLO de respaldo
RUN python descargar_modelos.py --precargar-yolo || true

EXPOSE 8000
HEALTHCHECK --interval=30s --timeout=5s --start-period=180s CMD curl -fsS http://127.0.0.1:8000/health || exit 1
CMD ["python", "-m", "uvicorn", "app:app", "--host", "0.0.0.0", "--port", "8000", "--workers", "1"]
