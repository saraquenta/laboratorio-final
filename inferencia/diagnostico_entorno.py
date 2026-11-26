"""Diagnóstico de entorno (Bono +5: gestión de entornos venv / conda / mamba en producción).

Imprime y guarda en .txt y .json: SO, Python, sys.executable, entorno activo, PyTorch, CUDA, GPU,
Ultralytics, ONNXRuntime (+ proveedores), OpenCV, NumPy, FastAPI y librerías OCR
(fast-plate-ocr, pytesseract + binario Tesseract, EasyOCR).

Uso (en cada entorno):
    python diagnostico_entorno.py --salida ../docs/evidencias
    conda run -n placas-conda python diagnostico_entorno.py --salida /workspace/evidencias
    mamba run -n placas-mamba python diagnostico_entorno.py --salida /workspace/evidencias
"""
from __future__ import annotations

import argparse
import datetime as dt
import importlib
import json
import os
import platform
import shutil
import subprocess
import sys
from pathlib import Path


def version(modulo: str):
    try:
        m = importlib.import_module(modulo)
        return getattr(m, "__version__", "instalado (sin __version__)")
    except Exception as e:
        return f"no instalado ({type(e).__name__})"


def nombre_entorno() -> tuple[str, str]:
    if os.getenv("CONDA_DEFAULT_ENV") and os.getenv("CONDA_PREFIX") and Path(sys.prefix) == Path(os.environ["CONDA_PREFIX"]):
        tipo = "mamba" if "mamba" in os.environ["CONDA_DEFAULT_ENV"].lower() else "conda"
        return tipo, os.environ["CONDA_DEFAULT_ENV"]
    if (Path(sys.prefix) / "conda-meta").exists():
        nombre = Path(sys.prefix).name
        return ("mamba" if "mamba" in nombre.lower() else "conda"), nombre
    if sys.prefix != getattr(sys, "base_prefix", sys.prefix):
        return "venv", Path(sys.prefix).name
    return "sistema", "base"


def diagnostico() -> dict:
    tipo, nombre = nombre_entorno()
    d = {
        "fecha": dt.datetime.now().isoformat(timespec="seconds"),
        "tipo_entorno": tipo,
        "nombre_entorno": nombre,
        "so": platform.platform(),
        "maquina": platform.machine(),
        "python": sys.version.split()[0],
        "sys_executable": sys.executable,
        "sys_prefix": sys.prefix,
        "runpod_pod_id": os.getenv("RUNPOD_POD_ID"),
    }
    try:
        import torch
        d["pytorch"] = torch.__version__
        d["cuda_disponible"] = torch.cuda.is_available()
        d["cuda_version"] = torch.version.cuda
        d["cudnn"] = torch.backends.cudnn.version() if torch.cuda.is_available() else None
        d["gpu"] = torch.cuda.get_device_name(0) if torch.cuda.is_available() else None
        d["gpu_memoria_gb"] = round(torch.cuda.get_device_properties(0).total_memory / 1e9, 1) if torch.cuda.is_available() else None
    except Exception as e:
        d["pytorch"] = f"no instalado ({type(e).__name__})"
        d["cuda_disponible"] = False
    d["ultralytics"] = version("ultralytics")
    d["onnxruntime"] = version("onnxruntime")
    try:
        import onnxruntime as ort
        d["onnxruntime_proveedores"] = ort.get_available_providers()
    except Exception:
        d["onnxruntime_proveedores"] = []
    d["opencv"] = version("cv2")
    d["numpy"] = version("numpy")
    d["fastapi"] = version("fastapi")
    d["uvicorn"] = version("uvicorn")
    d["fast_plate_ocr"] = version("fast_plate_ocr")
    d["easyocr"] = version("easyocr")
    d["pytesseract"] = version("pytesseract")
    tesseract = shutil.which("tesseract") or str(Path(sys.prefix) / "bin" / "tesseract")
    try:
        salida = subprocess.run([tesseract, "--version"], capture_output=True, text=True, timeout=10)
        d["tesseract_binario"] = (salida.stdout or salida.stderr).splitlines()[0]
    except Exception:
        d["tesseract_binario"] = "no disponible"
    try:
        salida = subprocess.run(["nvidia-smi", "--query-gpu=name,driver_version,memory.total", "--format=csv,noheader"],
                                capture_output=True, text=True, timeout=10)
        d["nvidia_smi"] = salida.stdout.strip() or None
    except Exception:
        d["nvidia_smi"] = None
    return d


def main():
    ap = argparse.ArgumentParser(description="Diagnóstico del entorno de Python")
    ap.add_argument("--salida", default=".", help="carpeta donde guardar diagnostico_entorno_<entorno>.txt/.json")
    args = ap.parse_args()
    d = diagnostico()
    carpeta = Path(args.salida)
    carpeta.mkdir(parents=True, exist_ok=True)
    base = carpeta / f"diagnostico_entorno_{d['tipo_entorno']}_{d['nombre_entorno']}"
    lineas = ["=" * 64, f" DIAGNÓSTICO DE ENTORNO · {d['tipo_entorno'].upper()} ({d['nombre_entorno']})", "=" * 64]
    ancho = max(len(k) for k in d)
    lineas += [f"{k.ljust(ancho)} : {v}" for k, v in d.items()]
    texto = "\n".join(lineas)
    print(texto)
    base.with_suffix(".txt").write_text(texto + "\n", encoding="utf-8")
    base.with_suffix(".json").write_text(json.dumps(d, indent=2, ensure_ascii=False), encoding="utf-8")
    print(f"\nGuardado en {base}.txt y {base}.json")


if __name__ == "__main__":
    main()
