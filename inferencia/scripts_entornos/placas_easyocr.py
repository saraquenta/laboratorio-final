"""Lee placas con EasyOCR (entorno mamba).

Uso: python placas_easyocr.py ruta/imagen.jpg
La primera ejecución descarga los modelos de EasyOCR (~94 MB) en modelos/easyocr.
Variable EASYOCR_GPU=1 para usar la GPU del Pod.
"""
import json
import os
import sys
import time
import warnings

warnings.filterwarnings("ignore")
import easyocr  # noqa: E402

from detector import CARPETA, detectar, leer_imagen, resultado  # noqa: E402

PERMITIDOS = "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789"


def principal():
    if len(sys.argv) != 2:
        sys.exit("Uso: python placas_easyocr.py ruta/imagen.jpg")
    inicio = time.perf_counter()
    imagen = leer_imagen(sys.argv[1])
    cajas = detectar(imagen)
    lector = easyocr.Reader(["en"], gpu=os.getenv("EASYOCR_GPU", "0") == "1", verbose=False,
                            model_storage_directory=str(CARPETA / "easyocr"))
    textos, confianzas = [], []
    for x1, y1, x2, y2, _ in cajas:
        lecturas = lector.readtext(imagen[y1:y2, x1:x2], allowlist=PERMITIDOS)
        # Conserva solo el texto más alto: los caracteres de la placa, no las leyendas pequeñas.
        if lecturas:
            altura = lambda l: max(p[1] for p in l[0]) - min(p[1] for p in l[0])  # noqa: E731
            maxima = max(altura(l) for l in lecturas)
            lecturas = [l for l in lecturas if altura(l) >= maxima * 0.6]
        lecturas.sort(key=lambda l: l[0][0][0])
        textos.append("".join(texto for _, texto, _ in lecturas))
        confianzas.append(sum(c for _, _, c in lecturas) / len(lecturas) if lecturas else None)
    placas, anotada = resultado(imagen, cajas, textos, confianzas)
    print(json.dumps({
        "lector": "EasyOCR (red CRNN en PyTorch)",
        "placas": placas,
        "imagen": anotada,
        "python": sys.version.split()[0],
        "ejecutable": sys.executable,
        "libreria": f"EasyOCR {easyocr.__version__}",
        "milisegundos": round((time.perf_counter() - inicio) * 1000),
    }))


if __name__ == "__main__":
    principal()
