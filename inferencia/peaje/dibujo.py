"""Dibujo de la imagen anotada (máscaras, placa, keypoints de llantas y pasajeros difuminados)."""
from __future__ import annotations

import cv2
import numpy as np

from .m3_ejes import ESQUELETO

# Colores BGR por categoría (sin tildes: las fuentes Hershey de OpenCV no las tienen)
COLORES = {"auto": (219, 152, 52), "bus": (60, 76, 231), "minibus": (113, 204, 46),
           "camion": (18, 156, 243), "moto": (182, 89, 155)}
ETIQUETA = {"auto": "Auto", "bus": "Bus", "minibus": "Minibus", "camion": "Camion", "moto": "Moto"}
KPT_COLORES = [(255, 255, 255), (0, 0, 255), (255, 200, 0), (0, 255, 0), (255, 0, 255)]   # BGR


def _grosor(img) -> int:
    return max(2, int(round(max(img.shape[:2]) / 450)))


def etiqueta(img, texto, x, y, color, escala=None):
    g = _grosor(img)
    esc = escala or g * 0.33
    gt = max(1, g // 2)
    (tw, th), _ = cv2.getTextSize(texto, cv2.FONT_HERSHEY_SIMPLEX, esc, gt)
    y = max(th + 8, int(y))
    cv2.rectangle(img, (int(x), y - th - 8), (int(x) + tw + 8, y), color, -1)
    cv2.putText(img, texto, (int(x) + 4, y - 5), cv2.FONT_HERSHEY_SIMPLEX, esc, (255, 255, 255), gt, cv2.LINE_AA)


def vehiculos(img, dets, principal=None, alpha=0.40):
    if not dets:
        return img
    capa = img.copy()
    for d in dets:
        capa[d["mask"]] = COLORES.get(d["clase"], (200, 200, 200))
    img = cv2.addWeighted(capa, alpha, img, 1 - alpha, 0)
    g = _grosor(img)
    for d in dets:
        col = COLORES.get(d["clase"], (200, 200, 200))
        cnts, _ = cv2.findContours(d["mask"].astype(np.uint8), cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
        cv2.drawContours(img, cnts, -1, col, g)
        x1, y1, x2, y2 = map(int, d["box"])
        estilo = g + 1 if d is principal else max(1, g - 1)
        cv2.rectangle(img, (x1, y1), (x2, y2), col, estilo)
        etiqueta(img, f"{ETIQUETA.get(d['clase'], d['clase'])} {d['conf']:.2f}", x1, y1, col)
    return img


def placa(img, p: dict | None):
    if not p or not p.get("bbox"):
        return img
    x1, y1, x2, y2 = p["bbox"]
    col = (94, 197, 34) if p.get("formato_bolivia") else (0, 165, 255)
    cv2.rectangle(img, (x1, y1), (x2, y2), col, _grosor(img) + 1)
    texto = (p.get("texto") or "?") + f" {p.get('confianza') or 0:.2f}"
    etiqueta(img, texto, x1, y1 - 2, col)
    return img


def llantas(img, m3: dict):
    g = _grosor(img)
    for l in m3.get("llantas_detalle", []):
        k = np.array(l["kps"], dtype=float)
        x1, y1, x2, y2 = l["bbox"]
        col = (0, 255, 255) if l.get("lado_cercano") else (160, 160, 160)
        cv2.rectangle(img, (x1, y1), (x2, y2), col, max(1, g // 2))
        for a, b in ESQUELETO:
            cv2.line(img, tuple(map(int, k[a, :2])), tuple(map(int, k[b, :2])), col, max(1, g // 2), cv2.LINE_AA)
        for i in range(len(k)):
            cv2.circle(img, tuple(map(int, k[i, :2])), g + 2, KPT_COLORES[i], -1, cv2.LINE_AA)
            cv2.circle(img, tuple(map(int, k[i, :2])), g + 2, (0, 0, 0), 1, cv2.LINE_AA)
    kp = m3.get("keypoints", [])
    for i, (x, y, _) in enumerate(kp):
        if i:
            px, py, _ = kp[i - 1]
            cv2.line(img, (int(px), int(py)), (int(x), int(y)), (80, 63, 244), g, cv2.LINE_AA)
        etiqueta(img, f"K{i + 1}", x - 15, y - 2 * g - 12, (80, 63, 244))
    return img


def difuminar_personas(img, personas: list[dict], resaltar: bool, alpha=0.45):
    """Difumina toda la silueta de cada persona (privacidad); los pasajeros además llevan máscara y número."""
    if not personas:
        return img
    k = max(31, (max(img.shape[:2]) // 25) | 1)
    borrosa = cv2.GaussianBlur(img, (k, k), 0)
    for p in personas:
        img[p["mask"]] = borrosa[p["mask"]]
    if resaltar:
        capa = img.copy()
        for p in personas:
            capa[p["mask"]] = (180, 105, 255)
        img = cv2.addWeighted(capa, alpha, img, 1 - alpha, 0)
        for i, p in enumerate(personas, 1):
            x1, y1, _, _ = map(int, p["box"])
            etiqueta(img, f"Pasajero {i}", x1, y1, (180, 105, 255))
    return img


def encabezado(img, lineas: list[str]):
    g = _grosor(img)
    esc = g * 0.38
    alto_linea = int(30 * esc) + 10
    alto = alto_linea * len(lineas) + 10
    capa = img.copy()
    cv2.rectangle(capa, (0, 0), (img.shape[1], alto), (20, 20, 20), -1)
    img = cv2.addWeighted(capa, 0.65, img, 0.35, 0)
    for i, t in enumerate(lineas):
        cv2.putText(img, t, (10, alto_linea * (i + 1)), cv2.FONT_HERSHEY_SIMPLEX, esc, (255, 255, 255),
                    max(1, g // 2), cv2.LINE_AA)
    return img
