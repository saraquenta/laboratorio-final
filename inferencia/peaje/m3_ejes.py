"""M3 · Keypoints de llantas (YOLO-pose) + conteo de ejes.

Reutiliza la definición y la lógica del notebook del docente
(keypoints_llantas_yolo_detectron2_v3.ipynb):
- 5 keypoints por llanta: centro, contacto, superior, izquierda, derecha (flip_idx = [0, 1, 2, 4, 3]).
- limpiar_llantas: descarta detecciones contenidas en otras (aro dentro de la llanta).
- analizar_ejes: solo llantas del lado cercano, separación mínima entre ejes, mínimo 2 ejes;
  en vista frontal/posterior los ejes NO son determinables -> ejes = None.

Fuente de llantas: pesos propios m3_llantas_pose.pt o, como fallback, zero-shot con YOLOE-seg
(máscara de la llanta -> 5 keypoints geométricos).
"""
from __future__ import annotations

import cv2
import numpy as np

from . import config
from .utilidades import caja_int

KPT_NOMBRES = ["centro", "contacto", "superior", "izquierda", "derecha"]
FLIP_IDX = [0, 1, 2, 4, 3]
ESQUELETO = [(0, 1), (0, 2), (0, 3), (0, 4)]
UMBRAL_CONTENCION = 0.7    # una detección contenida en otra (p. ej. el aro dentro de la llanta) se descarta
UMBRAL_CERCANA = 0.65      # altura visible mínima (respecto a la mayor) para considerar la llanta del lado cercano
SEPARACION_EJE = 0.6       # distancia mínima en x entre ejes, en diámetros (ruedas dobles = un solo eje)


def kps_de_mascara(mask: np.ndarray):
    """5 keypoints a partir del contorno de la llanta: centro (elipse ajustada) y 4 extremos."""
    cnts, _ = cv2.findContours(mask.astype(np.uint8), cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_NONE)
    if not cnts:
        return None
    c = max(cnts, key=cv2.contourArea)
    if cv2.contourArea(c) < 8:
        return None
    pts = c.reshape(-1, 2).astype(float)
    if len(pts) >= 5:
        (cx, cy), _, _ = cv2.fitEllipse(c)
    else:
        cx, cy = pts.mean(0)
    k = np.array([[cx, cy], pts[pts[:, 1].argmax()], pts[pts[:, 1].argmin()],
                  pts[pts[:, 0].argmin()], pts[pts[:, 0].argmax()]])
    return np.concatenate([k, np.ones((5, 1))], axis=1)       # (5, 3): x, y, confianza


def altura_visible(l) -> float:
    return max(1.0, l["kps"][1, 1] - l["kps"][2, 1])           # contacto.y - superior.y


def _contenida(a, b) -> float:
    x1, y1 = max(a[0], b[0]), max(a[1], b[1])
    x2, y2 = min(a[2], b[2]), min(a[3], b[3])
    inter = max(0, x2 - x1) * max(0, y2 - y1)
    return inter / max(1e-6, (a[2] - a[0]) * (a[3] - a[1]))


def limpiar_llantas(llantas: list[dict]) -> list[dict]:
    orden = sorted(llantas, key=lambda l: -(l["box"][2] - l["box"][0]) * (l["box"][3] - l["box"][1]))
    res: list[dict] = []
    for l in orden:
        if all(_contenida(l["box"], r["box"]) < UMBRAL_CONTENCION for r in res):
            res.append(l)
    return res


def analizar_ejes(caja_vehiculo, ls: list[dict]):
    """Devuelve (ejes, vista, nota, cercanas). ejes = None si no es determinable."""
    if not ls:
        return None, "indeterminada", "Sin llantas detectadas: se usarán los ejes registrados o la tarifa base", []
    hmax = max(altura_visible(l) for l in ls)
    cercanas = [l for l in ls if altura_visible(l) >= UMBRAL_CERCANA * hmax]
    x1, y1, x2, y2 = caja_vehiculo
    proporcion = (x2 - x1) / max(1.0, y2 - y1)
    # Vista frontal/posterior: 2 llantas angostas (elipses de canto) a la misma altura y caja poco alargada
    if len(cercanas) == 2 and proporcion < 1.6:
        a, b = cercanas
        angostas = all((l["kps"][4, 0] - l["kps"][3, 0]) / altura_visible(l) < 0.65 for l in cercanas)
        misma_altura = abs(a["kps"][1, 1] - b["kps"][1, 1]) < 0.15 * hmax
        if angostas and misma_altura:
            return None, "frontal/posterior", "No determinable en esta vista", cercanas
    cercanas = sorted(cercanas, key=lambda l: l["kps"][0, 0])
    xs = [l["kps"][0, 0] for l in cercanas]
    diam = float(np.median([altura_visible(l) for l in cercanas]))
    ejes = 1 + sum(1 for p, q in zip(xs, xs[1:]) if q - p > SEPARACION_EJE * diam)
    redondez = np.median([(l["kps"][4, 0] - l["kps"][3, 0]) / altura_visible(l) for l in cercanas])
    vista = "lateral" if redondez > 0.8 else "3/4"
    nota = ""
    if ejes < 2:
        ejes, nota = 2, "Mínimo asumido (solo se detectó 1 eje)"
    return int(ejes), vista, nota, cercanas


def dentro_de_vehiculo(l, caja) -> bool:
    """El centro de la llanta debe estar dentro del vehículo y en su parte baja (lógica del docente)."""
    cx, cy = l["kps"][0, :2]
    x1, y1, x2, y2 = caja
    w, h = x2 - x1, y2 - y1
    return x1 - 0.05 * w <= cx <= x2 + 0.05 * w and y1 + 0.35 * h <= cy <= y2 + 0.10 * h


class M3Ejes:
    def __init__(self, m2=None):
        self.m2 = m2
        self.propio = None
        self.estado = {"fuente": "no_disponible", "pesos": None, "error": None,
                       "keypoints": KPT_NOMBRES, "flip_idx": FLIP_IDX}
        if config.PESO_M3.exists():
            try:
                from ultralytics import YOLO
                self.propio = YOLO(str(config.PESO_M3))
                self.estado.update(fuente="propio", pesos=config.PESO_M3.name)
            except Exception as e:
                self.estado["error"] = f"Pesos propios inválidos: {e}"
        if self.propio is None and m2 is not None and m2.yoloe is not None:
            self.estado.update(fuente="fallback_yoloe_zero_shot", pesos=config.PESO_YOLOE.split("/")[-1])
        self.dispositivo = m2.dispositivo if m2 is not None else "cpu"

    def detectar_llantas(self, img: np.ndarray, cache_yoloe: dict | None = None) -> list[dict]:
        if self.propio is not None:
            r = self.propio.predict(img, conf=config.CONF_LLANTA, device=self.dispositivo, verbose=False)[0]
            llantas = []
            if r.keypoints is not None and r.boxes is not None and len(r.boxes):
                xy = r.keypoints.xy.cpu().numpy()
                kc = r.keypoints.conf.cpu().numpy() if r.keypoints.conf is not None else np.ones(xy.shape[:2])
                for b, s, p, c in zip(r.boxes.xyxy.cpu().numpy(), r.boxes.conf.cpu().numpy(), xy, kc):
                    llantas.append({"conf": float(s), "box": [float(v) for v in b],
                                    "kps": np.concatenate([p, c[:, None]], 1)})
            return llantas
        if self.m2 is not None and self.m2.yoloe is not None:
            cache = cache_yoloe if cache_yoloe is not None else self.m2.analizar_yoloe(img)
            llantas = []
            for s in (cache or {}).get("llantas", []):
                k = kps_de_mascara(s["mask"])
                if k is not None:
                    k[:, 2] = s["conf"]
                    llantas.append({"conf": s["conf"], "box": s["box"], "kps": k})
            return llantas
        raise RuntimeError("M3 sin modelo disponible (suba m3_llantas_pose.pt o habilite YOLOE)")

    def inferir(self, img: np.ndarray, vehiculo: dict | None, cache_yoloe: dict | None = None) -> dict:
        alto, ancho = img.shape[:2]
        llantas = limpiar_llantas(self.detectar_llantas(img, cache_yoloe))
        if vehiculo is not None:
            caja = vehiculo["box"]
            asociadas = [l for l in llantas if dentro_de_vehiculo(l, caja)]
        else:
            asociadas = llantas
            if llantas:
                xs = [v for l in llantas for v in (l["box"][0], l["box"][2])]
                ys = [v for l in llantas for v in (l["box"][1], l["box"][3])]
                caja = [min(xs), min(ys) - (max(ys) - min(ys)) * 2, max(xs), max(ys)]
            else:
                caja = [0, 0, ancho, alto]
        ejes, vista, nota, cercanas = analizar_ejes(caja, asociadas)
        ids_cercanas = {id(l) for l in cercanas}
        detalle = []
        for l in asociadas:
            detalle.append({
                "conf": round(float(l["conf"]), 3),
                "bbox": caja_int(l["box"]),
                "lado_cercano": id(l) in ids_cercanas,
                "kps": [[round(float(x), 1), round(float(y), 1), round(float(c), 3)] for x, y, c in l["kps"]],
            })
        keypoints = [[round(float(l["kps"][0, 0]), 1), round(float(l["kps"][0, 1]), 1), round(float(l["conf"]), 3)]
                     for l in sorted(cercanas, key=lambda l: l["kps"][0, 0])]
        return {"ejes": ejes, "vista_vehiculo": vista, "nota": nota, "keypoints": keypoints,
                "llantas_detalle": detalle, "llantas_total": len(asociadas)}
