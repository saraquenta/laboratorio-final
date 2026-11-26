"""Descarga los modelos de M1 con verificación SHA-256 y, opcionalmente, los pesos propios M2/M3/M4.

Uso:
    python descargar_modelos.py                       # solo modelos ONNX de M1 (obligatorio)
    M2_URL=https://... M3_URL=https://... python descargar_modelos.py
    python descargar_modelos.py --precargar-yolo      # además descarga yolo11s-seg.pt y yoloe-11l-seg.pt

Las URLs de M2_URL / M3_URL / M4_URL deben ser enlaces de descarga DIRECTA
(Hugging Face ".../resolve/main/archivo.pt" o Google Drive "https://drive.google.com/uc?export=download&id=...").
Solo usa bibliotecas estándar para poder correr en cualquier entorno.
"""
from __future__ import annotations

import argparse
import hashlib
import os
import shutil
import sys
import urllib.request
from pathlib import Path

CARPETA = Path(os.getenv("MODELOS_DIR", Path(__file__).resolve().parent / "modelos"))

# URLs y SHA-256 de placas_entornos_v2.html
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
PESOS_PROPIOS = {"M2_URL": "m2_vehiculos_seg.pt", "M3_URL": "m3_llantas_pose.pt", "M4_URL": "m4_pasajeros_seg.pt"}


def sha256(ruta: Path) -> str:
    h = hashlib.sha256()
    with open(ruta, "rb") as f:
        for bloque in iter(lambda: f.read(1 << 20), b""):
            h.update(bloque)
    return h.hexdigest()


def descargar(url: str, destino: Path) -> None:
    tmp = destino.with_suffix(destino.suffix + ".part")
    peticion = urllib.request.Request(url, headers={"User-Agent": "peaje-ia-descargador/1.0"})
    with urllib.request.urlopen(peticion, timeout=120) as r, open(tmp, "wb") as f:
        shutil.copyfileobj(r, f)
    tmp.replace(destino)


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--precargar-yolo", action="store_true", help="descarga también yolo11s-seg.pt y yoloe-11l-seg.pt")
    args = ap.parse_args()
    CARPETA.mkdir(parents=True, exist_ok=True)
    errores = 0
    print(f"Carpeta de modelos: {CARPETA}")
    for nombre, (url, esperado) in ARCHIVOS_M1.items():
        destino = CARPETA / nombre
        if destino.exists() and sha256(destino) == esperado:
            print(f"[OK]   {nombre} ya existe y su SHA-256 coincide")
            continue
        print(f"[...]  descargando {nombre}")
        descargar(url, destino)
        obtenido = sha256(destino)
        if obtenido != esperado:
            print(f"[ERROR] SHA-256 no coincide para {nombre}\n  esperado {esperado}\n  obtenido {obtenido}")
            destino.unlink(missing_ok=True)
            errores += 1
        else:
            print(f"[OK]   {nombre} verificado ({obtenido[:16]}...)")
    for variable, nombre in PESOS_PROPIOS.items():
        url = os.getenv(variable, "").strip()
        if not url:
            print(f"[--]   {variable} vacío: {nombre} no se descarga (se usará el fallback preentrenado)")
            continue
        print(f"[...]  descargando pesos propios {nombre}")
        try:
            descargar(url, CARPETA / nombre)
            tam = (CARPETA / nombre).stat().st_size / 1e6
            if tam < 1:
                raise ValueError(f"archivo de {tam:.2f} MB: probablemente no es un enlace de descarga directa")
            print(f"[OK]   {nombre} ({tam:.1f} MB) sha256={sha256(CARPETA / nombre)[:16]}...")
        except Exception as e:
            print(f"[ERROR] {nombre}: {e}")
            (CARPETA / nombre).unlink(missing_ok=True)
            errores += 1
    if args.precargar_yolo:
        try:
            from ultralytics import YOLO, YOLOE
            YOLO(str(CARPETA / "yolo11s-seg.pt"))
            m = YOLOE(str(CARPETA / "yoloe-11l-seg.pt"))
            nombres = ["car", "van", "wheel"]
            try:
                m.set_classes(nombres, m.get_text_pe(nombres))
            except TypeError:
                m.set_classes(nombres)
            print("[OK]   yolo11s-seg.pt y yoloe-11l-seg.pt (+ codificador de texto) precargados")
        except Exception as e:
            print(f"[AVISO] No se pudieron precargar los pesos YOLO: {e}")
    return 1 if errores else 0


if __name__ == "__main__":
    sys.exit(main())
