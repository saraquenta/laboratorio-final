#!/usr/bin/env bash
# =============================================================================
#  setup_runpod.sh · Instalación completa del servidor de inferencia en un Pod de RunPod
#
#  1. Paquetes del sistema (libGL, zstd para Ollama)
#  2. Miniforge (conda + mamba) en /workspace/miniforge3 (persistente)
#  3. Entorno VENV  peaje-venv   -> servidor FastAPI + M1..M4 + fast-plate-ocr
#  4. Entorno CONDA placas-conda -> Tesseract
#  5. Entorno MAMBA placas-mamba -> EasyOCR
#  6. Modelos ONNX de M1 con verificación SHA-256 (+ pesos propios M2/M3/M4 si hay URLs)
#  7. Ollama + modelo qwen2.5:7b (solo escucha en 127.0.0.1:11434)
#  8. diagnostico_entorno.py en los 3 entornos -> /workspace/evidencias (bono +5)
#  9. Arranca Uvicorn en 0.0.0.0:8000 (expuesto como https://<POD_ID>-8000.proxy.runpod.net)
#
#  Uso (terminal web del Pod, plantilla PyTorch):
#     cd /workspace/laboratorio-final/inferencia
#     export API_TOKEN="un-token-largo-y-secreto"        # el mismo que INFERENCE_TOKEN en Render
#     export M2_URL="https://.../m2_vehiculos_seg.pt"    # opcional (enlace de descarga directa)
#     export M3_URL="https://.../m3_llantas_pose.pt"     # opcional
#     bash setup_runpod.sh
# =============================================================================
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
WS="${WORKSPACE:-/workspace}"
CONDA_ROOT="${CONDA_ROOT:-$WS/miniforge3}"
VENV="${VENV_DIR:-$WS/entornos/peaje-venv}"
EVID="$WS/evidencias"
LOGS="$WS/logs"
export OLLAMA_MODELS="${OLLAMA_MODELS:-$WS/ollama}"
export OLLAMA_MODEL="${OLLAMA_MODEL:-qwen2.5:7b}"
export MODELOS_DIR="${MODELOS_DIR:-$DIR/modelos}"
mkdir -p "$EVID" "$LOGS" "$WS/entornos" "$MODELOS_DIR" "$OLLAMA_MODELS"

paso() { echo; echo "=================== $* ==================="; }

paso "1/9 Paquetes del sistema"
if command -v apt-get >/dev/null 2>&1; then
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -qq
  apt-get install -y -qq libgl1 libglib2.0-0 curl wget zstd ca-certificates git >/dev/null
fi

paso "2/9 Miniforge (conda + mamba)"
if [ ! -x "$CONDA_ROOT/bin/conda" ]; then
  wget -q -O /tmp/miniforge.sh "https://github.com/conda-forge/miniforge/releases/latest/download/Miniforge3-Linux-x86_64.sh"
  bash /tmp/miniforge.sh -b -p "$CONDA_ROOT"
fi
"$CONDA_ROOT/bin/conda" --version
"$CONDA_ROOT/bin/mamba" --version | head -1

paso "3/9 Entorno VENV peaje-venv (servidor + fast-plate-ocr)"
PY_BASE="$(command -v python3.11 || command -v python3)"
if [ ! -x "$VENV/bin/python" ]; then
  # --system-site-packages reutiliza el PyTorch con CUDA de la plantilla de RunPod (evita incompatibilidades)
  "$PY_BASE" -m venv --system-site-packages "$VENV"
fi
"$VENV/bin/pip" install -q --upgrade pip
"$VENV/bin/pip" install -q -r "$DIR/requirements-venv.txt"
"$VENV/bin/python" -c "import torch; print('torch', torch.__version__, 'CUDA', torch.cuda.is_available())" || {
  echo "PyTorch no está en la plantilla: instalando torch con CUDA 12.4"
  "$VENV/bin/pip" install -q torch==2.5.1 torchvision==0.20.1 --index-url https://download.pytorch.org/whl/cu124
}

paso "4/9 Entorno CONDA placas-conda (Tesseract)"
if [ ! -d "$CONDA_ROOT/envs/placas-conda" ]; then
  "$CONDA_ROOT/bin/conda" env create -q -f "$DIR/environment-conda.yml"
fi

paso "5/9 Entorno MAMBA placas-mamba (EasyOCR)"
if [ ! -d "$CONDA_ROOT/envs/placas-mamba" ]; then
  "$CONDA_ROOT/bin/mamba" env create -q -y -f "$DIR/environment-mamba.yml"
fi
"$CONDA_ROOT/bin/conda" env list

paso "6/9 Modelos (SHA-256) y pesos propios"
"$VENV/bin/python" "$DIR/descargar_modelos.py" --precargar-yolo
ls -lh "$MODELOS_DIR"

paso "7/9 Ollama + $OLLAMA_MODEL"
bash "$DIR/iniciar_ollama.sh"

paso "8/9 Diagnóstico de los 3 entornos (evidencia bono +5)"
cd "$DIR"
"$VENV/bin/python" diagnostico_entorno.py --salida "$EVID" || true
"$CONDA_ROOT/bin/conda" run -n placas-conda python diagnostico_entorno.py --salida "$EVID" || true
"$CONDA_ROOT/bin/mamba" run -n placas-mamba python diagnostico_entorno.py --salida "$EVID" || true
# Prueba rápida de los 3 lectores con una imagen pública
wget -q -O /tmp/prueba_auto.jpg "https://ultralytics.com/images/bus.jpg" || true
if [ -f /tmp/prueba_auto.jpg ]; then
  cd "$DIR/scripts_entornos"
  "$VENV/bin/python" placas_fastocr.py /tmp/prueba_auto.jpg | head -c 300; echo
  "$CONDA_ROOT/envs/placas-conda/bin/python" placas_tesseract.py /tmp/prueba_auto.jpg | head -c 300; echo
  "$CONDA_ROOT/envs/placas-mamba/bin/python" placas_easyocr.py /tmp/prueba_auto.jpg | head -c 300; echo
  cd "$DIR"
fi
ls -l "$EVID"

paso "9/9 Servidor FastAPI en 0.0.0.0:8000"
bash "$DIR/iniciar_servidor.sh"
