#!/usr/bin/env bash
# Arranca (o reinicia) el servidor FastAPI en 0.0.0.0:8000 usando el entorno venv.
# Úselo después de reiniciar el Pod:   bash iniciar_servidor.sh
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
WS="${WORKSPACE:-/workspace}"
VENV="${VENV_DIR:-$WS/entornos/peaje-venv}"
export CONDA_ROOT="${CONDA_ROOT:-$WS/miniforge3}"
export MODELOS_DIR="${MODELOS_DIR:-$DIR/modelos}"
export OLLAMA_MODEL="${OLLAMA_MODEL:-qwen2.5:7b}"
export OLLAMA_MODELS="${OLLAMA_MODELS:-$WS/ollama}"
export PY_PLACAS_CONDA="${PY_PLACAS_CONDA:-$CONDA_ROOT/envs/placas-conda/bin/python}"
export PY_PLACAS_MAMBA="${PY_PLACAS_MAMBA:-$CONDA_ROOT/envs/placas-mamba/bin/python}"
export EASYOCR_GPU="${EASYOCR_GPU:-1}"
mkdir -p "$WS/logs"

# Token: variable API_TOKEN, o el guardado en /workspace/api_token.txt (se genera una vez)
if [ -z "${API_TOKEN:-}" ]; then
  if [ ! -s "$WS/api_token.txt" ]; then
    python3 -c "import secrets; print(secrets.token_urlsafe(32))" > "$WS/api_token.txt"
  fi
  API_TOKEN="$(cat "$WS/api_token.txt")"
fi
export API_TOKEN

# Ollama vuelve a levantarse si el Pod se reinició
bash "$DIR/iniciar_ollama.sh" || echo "AVISO: Ollama no pudo iniciar; el agente usará su respaldo determinista."

pkill -f "uvicorn app:app" 2>/dev/null || true
cd "$DIR"
nohup "$VENV/bin/python" -m uvicorn app:app --host 0.0.0.0 --port 8000 --workers 1 > "$WS/logs/inferencia.log" 2>&1 &
echo "Esperando a que carguen los modelos (puede tardar 1-3 min la primera vez)..."
for _ in $(seq 1 180); do
  curl -fsS http://127.0.0.1:8000/health >/dev/null 2>&1 && break
  sleep 2
done
curl -s http://127.0.0.1:8000/health | head -c 1500; echo
echo
echo "================================================================"
if [ -n "${RUNPOD_POD_ID:-}" ]; then
  echo " INFERENCE_URL   = https://${RUNPOD_POD_ID}-8000.proxy.runpod.net"
fi
echo " INFERENCE_TOKEN = $API_TOKEN"
echo " Logs: tail -f $WS/logs/inferencia.log"
echo "================================================================"
