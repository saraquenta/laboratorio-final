#!/usr/bin/env bash
# Instala (si falta) y levanta Ollama en 127.0.0.1:11434, y descarga el modelo $OLLAMA_MODEL.
# Los modelos se guardan en /workspace/ollama para sobrevivir a reinicios del Pod.
set -euo pipefail
WS="${WORKSPACE:-/workspace}"
export OLLAMA_MODELS="${OLLAMA_MODELS:-$WS/ollama}"
export OLLAMA_MODEL="${OLLAMA_MODEL:-qwen2.5:7b}"
export OLLAMA_HOST="127.0.0.1:11434"
mkdir -p "$OLLAMA_MODELS" "$WS/logs"

if ! command -v ollama >/dev/null 2>&1; then
  echo "Instalando Ollama..."
  curl -fsSL https://ollama.com/install.sh | sh
fi

if ! curl -fsS http://127.0.0.1:11434/api/tags >/dev/null 2>&1; then
  echo "Levantando 'ollama serve'..."
  nohup ollama serve > "$WS/logs/ollama.log" 2>&1 &
  for _ in $(seq 1 60); do
    curl -fsS http://127.0.0.1:11434/api/tags >/dev/null 2>&1 && break
    sleep 1
  done
fi

if ! ollama list | awk '{print $1}' | grep -qx "$OLLAMA_MODEL"; then
  echo "Descargando $OLLAMA_MODEL (~4.7 GB, solo la primera vez)..."
  ollama pull "$OLLAMA_MODEL"
fi
ollama list
# Precarga en GPU para que la primera respuesta del chatbot sea rápida
curl -fsS http://127.0.0.1:11434/api/generate -d "{\"model\":\"$OLLAMA_MODEL\",\"prompt\":\"ok\",\"stream\":false,\"keep_alive\":\"30m\"}" >/dev/null || true
echo "Ollama listo con $OLLAMA_MODEL"
