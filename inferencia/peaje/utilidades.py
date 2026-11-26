"""Utilidades comunes: lectura de imágenes, codificación base64 y geometría de cajas."""
from __future__ import annotations

import base64

import cv2
import numpy as np


def decodificar(datos: bytes) -> np.ndarray:
    img = cv2.imdecode(np.frombuffer(datos, np.uint8), cv2.IMREAD_COLOR)
    if img is None:
        raise ValueError("No se pudo decodificar la imagen (use JPG, PNG o WebP).")
    return img


def a_base64(img: np.ndarray, max_lado: int = 1280, calidad: int = 82) -> str:
    alto, ancho = img.shape[:2]
    escala = min(1.0, max_lado / max(alto, ancho))
    if escala < 1.0:
        img = cv2.resize(img, (int(ancho * escala), int(alto * escala)), interpolation=cv2.INTER_AREA)
    ok, buf = cv2.imencode(".jpg", img, [cv2.IMWRITE_JPEG_QUALITY, calidad])
    if not ok:
        raise ValueError("No se pudo codificar la imagen anotada.")
    return "data:image/jpeg;base64," + base64.b64encode(buf.tobytes()).decode()


def caja_int(b) -> list[int]:
    return [int(round(float(v))) for v in b[:4]]


def iou(a, b) -> float:
    x1, y1 = max(a[0], b[0]), max(a[1], b[1])
    x2, y2 = min(a[2], b[2]), min(a[3], b[3])
    inter = max(0.0, x2 - x1) * max(0.0, y2 - y1)
    union = (a[2] - a[0]) * (a[3] - a[1]) + (b[2] - b[0]) * (b[3] - b[1]) - inter
    return inter / union if union > 0 else 0.0


def contenida(a, b) -> float:
    """Fracción de la caja a que cae dentro de la caja b."""
    x1, y1 = max(a[0], b[0]), max(a[1], b[1])
    x2, y2 = min(a[2], b[2]), min(a[3], b[3])
    inter = max(0.0, x2 - x1) * max(0.0, y2 - y1)
    area = max(1e-6, (a[2] - a[0]) * (a[3] - a[1]))
    return inter / area


def nms_simple(items: list[dict], umbral: float = 0.6, clave: str = "conf") -> list[dict]:
    """Elimina duplicados entre prompts (p. ej. 'wheel' y 'tire' sobre la misma llanta)."""
    res: list[dict] = []
    for d in sorted(items, key=lambda x: -x[clave]):
        if all(iou(d["box"], r["box"]) < umbral for r in res):
            res.append(d)
    return res


def mascara_de_poligono(poly, alto: int, ancho: int) -> np.ndarray:
    m = np.zeros((alto, ancho), np.uint8)
    if poly is not None and len(poly) >= 3:
        cv2.fillPoly(m, [np.asarray(poly, dtype=np.int32)], 1)
    return m.astype(bool)
