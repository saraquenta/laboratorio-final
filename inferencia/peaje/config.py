"""Configuración central del servidor de inferencia (RunPod / Colab).

Todo se controla con variables de entorno para que el mismo código funcione en
RunPod (GPU), Google Colab (túnel cloudflared) o un contenedor Docker.
"""
from __future__ import annotations

import os
import secrets
from pathlib import Path

BASE = Path(__file__).resolve().parent.parent            # carpeta inferencia/
MODELOS_DIR = Path(os.getenv("MODELOS_DIR", str(BASE / "modelos"))).resolve()
SCRIPTS_ENTORNOS = BASE / "scripts_entornos"
MODELOS_DIR.mkdir(parents=True, exist_ok=True)

# ---------------------------------------------------------------- servidor
PUERTO = int(os.getenv("PUERTO", "8000"))
HOST = os.getenv("HOST", "0.0.0.0")                     # 0.0.0.0 obligatorio para el proxy de RunPod
API_TOKEN = os.getenv("API_TOKEN") or os.getenv("INFERENCE_TOKEN") or ""
TOKEN_GENERADO = False
if not API_TOKEN:
    API_TOKEN = secrets.token_urlsafe(24)
    TOKEN_GENERADO = True
MAX_BYTES_IMAGEN = int(os.getenv("MAX_BYTES_IMAGEN", str(15 * 1024 * 1024)))

# ---------------------------------------------------------------- Ollama (LLM open-source en el mismo Pod)
OLLAMA_URL = os.getenv("OLLAMA_URL", "http://127.0.0.1:11434").rstrip("/")
OLLAMA_MODEL = os.getenv("OLLAMA_MODEL", "qwen2.5:7b")
OLLAMA_TIMEOUT = float(os.getenv("OLLAMA_TIMEOUT", "180"))

# ---------------------------------------------------------------- M1: placas (detector ONNX + OCR)
DETECTOR_PLACAS = MODELOS_DIR / "yolo-v9-t-384-license-plates-end2end.onnx"
OCR_ONNX = MODELOS_DIR / "cct_xs_v2_global.onnx"
OCR_CONFIG = MODELOS_DIR / "cct_xs_v2_global_plate_config.yaml"
UMBRAL_PLACA = float(os.getenv("UMBRAL_PLACA", "0.35"))

# URLs y SHA-256 tomados de la guía "Placas con Tres Entornos" (placas_entornos_v2.html)
ARCHIVOS_M1 = {
    "yolo-v9-t-384-license-plates-end2end.onnx": (
        "https://github.com/ankandrew/open-image-models/releases/download/assets/yolo-v9-t-384-license-plates-end2end.onnx",
        "888397b96d761c89db40bc9c305838e8652660f5e282c2cadebbe8d2951a77a8",
    ),
    "cct_xs_v2_global.onnx": (
        "https://github.com/ankandrew/cnn-ocr-lp/releases/download/arg-plates/cct_xs_v2_global.onnx",
        "8031afb5fdc6b4d80462c9d542f1284ebd2cfddf5dbacd62609848d7e2855f44",
    ),
    "cct_xs_v2_global_plate_config.yaml": (
        "https://github.com/ankandrew/cnn-ocr-lp/releases/download/arg-plates/cct_xs_v2_global_plate_config.yaml",
        "0335c74a305173bb6f393efed0fde03cadeaa0b649ed8e19f431016d8232d0a6",
    ),
}

# Entornos de los lectores OCR (bono +5: venv / conda / mamba)
_RAIZ_CONDA = Path(os.getenv("CONDA_ROOT", "/workspace/miniforge3"))
PY_PLACAS_VENV = os.getenv("PY_PLACAS_VENV", "")         # vacío = el mismo Python del servidor (venv)
PY_PLACAS_CONDA = os.getenv("PY_PLACAS_CONDA", str(_RAIZ_CONDA / "envs" / "placas-conda" / "bin" / "python"))
PY_PLACAS_MAMBA = os.getenv("PY_PLACAS_MAMBA", str(_RAIZ_CONDA / "envs" / "placas-mamba" / "bin" / "python"))
TIMEOUT_ENTORNO = int(os.getenv("TIMEOUT_ENTORNO", "240"))

# ---------------------------------------------------------------- M2 / M3 / M4
PESO_M2 = MODELOS_DIR / os.getenv("PESO_M2", "m2_vehiculos_seg.pt")
PESO_M3 = MODELOS_DIR / os.getenv("PESO_M3", "m3_llantas_pose.pt")
PESO_M4 = MODELOS_DIR / os.getenv("PESO_M4", "m4_pasajeros_seg.pt")
PESO_YOLOE = str(MODELOS_DIR / os.getenv("PESO_YOLOE", "yoloe-11l-seg.pt"))
PESO_COCO_SEG = str(MODELOS_DIR / os.getenv("PESO_COCO_SEG", "yolo11s-seg.pt"))
USAR_YOLOE = os.getenv("USAR_YOLOE", "1") == "1"

IMGSZ = int(os.getenv("IMGSZ", "1024"))
CONF_VEHICULO = float(os.getenv("CONF_VEHICULO", "0.30"))
CONF_LLANTA = float(os.getenv("CONF_LLANTA", "0.15"))
CONF_PERSONA = float(os.getenv("CONF_PERSONA", "0.35"))
MAX_LADO_ANOTADA = int(os.getenv("MAX_LADO_ANOTADA", "1280"))
