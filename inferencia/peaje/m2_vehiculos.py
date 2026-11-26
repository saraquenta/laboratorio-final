"""M2 · Segmentación de instancias de vehículos (categoría -> tarifa).

Prioridad de modelos (fallback automático, informado en /health):
1. Pesos propios m2_vehiculos_seg.pt (YOLO11s-seg entrenado en Colab con dataset de Roboflow).
2. YOLOE-11l-seg con vocabulario abierto (prompts de texto: reconoce "minibus"/"van" sin entrenar).
3. YOLO11s-seg COCO (car, bus, truck, motorcycle) — no distingue minibús.
"""
from __future__ import annotations

import numpy as np

from . import config
from .utilidades import caja_int, mascara_de_poligono, nms_simple

CATEGORIAS = ("auto", "minibus", "camion", "bus", "moto")

# Normalización de nombres de clase (datasets de Roboflow en inglés/español)
NORMALIZAR = {
    "auto": "auto", "car": "auto", "auto particular": "auto", "automovil": "auto", "automóvil": "auto",
    "vagoneta": "auto", "sedan": "auto", "suv": "auto", "jeep": "auto", "pickup": "auto", "camioneta": "auto",
    "taxi": "auto", "vehicle": "auto",
    "minibus": "minibus", "minibús": "minibus", "van": "minibus", "microbus": "minibus", "minivan": "minibus",
    "bus": "bus", "autobus": "bus", "autobús": "bus", "coach": "bus",
    "camion": "camion", "camión": "camion", "truck": "camion", "cargo truck": "camion", "lorry": "camion",
    "trailer": "camion", "tractor": "camion",
    "moto": "moto", "motorcycle": "moto", "motorbike": "moto", "motocicleta": "moto", "bike": "moto",
}
PROMPTS_VEHICULO = {"car": "auto", "sedan": "auto", "suv": "auto", "minibus": "minibus", "van": "minibus",
                    "bus": "bus", "truck": "camion", "cargo truck": "camion", "motorcycle": "moto"}
PROMPTS_LLANTA = ["wheel", "tire", "car wheel"]
COCO_A_CLASE = {"car": "auto", "bus": "bus", "truck": "camion", "motorcycle": "moto"}


def _dispositivo():
    try:
        import torch
        return 0 if torch.cuda.is_available() else "cpu"
    except Exception:  # pragma: no cover
        return "cpu"


def normalizar_clase(nombre: str) -> str | None:
    return NORMALIZAR.get(str(nombre).strip().lower())


def _resultado_a_dets(r, mapa) -> list[dict]:
    dets: list[dict] = []
    if r.boxes is None or len(r.boxes) == 0:
        return dets
    alto, ancho = r.orig_shape
    clases = r.boxes.cls.cpu().numpy().astype(int)
    confs = r.boxes.conf.cpu().numpy()
    cajas = r.boxes.xyxy.cpu().numpy()
    polis = r.masks.xy if r.masks is not None else [None] * len(clases)
    for c, s, b, poly in zip(clases, confs, cajas, polis):
        etiqueta = mapa(r.names[int(c)])
        if etiqueta is None:
            continue
        mask = mascara_de_poligono(poly, alto, ancho) if poly is not None and len(poly) >= 3 else None
        if mask is None:
            x1, y1, x2, y2 = caja_int(b)
            mask = np.zeros((alto, ancho), bool)
            mask[y1:y2, x1:x2] = True
        dets.append({"clase": etiqueta, "conf": float(s), "box": [float(v) for v in b], "mask": mask})
    return dets


class M2Vehiculos:
    def __init__(self, modelo_coco=None):
        self.dispositivo = _dispositivo()
        self.propio = None
        self.yoloe = None
        self.coco = modelo_coco
        self.estado = {"fuente": "no_disponible", "pesos": None, "yoloe": False, "error": None}
        from ultralytics import YOLO
        if config.PESO_M2.exists():
            try:
                self.propio = YOLO(str(config.PESO_M2))
                self.estado.update(fuente="propio", pesos=config.PESO_M2.name)
            except Exception as e:
                self.estado["error"] = f"Pesos propios inválidos: {e}"
        if config.USAR_YOLOE:
            try:
                from ultralytics import YOLOE
                nombres = list(PROMPTS_VEHICULO) + PROMPTS_LLANTA
                m = YOLOE(config.PESO_YOLOE)
                try:
                    m.set_classes(nombres, m.get_text_pe(nombres))
                except TypeError:  # versiones nuevas: set_classes(nombres)
                    m.set_classes(nombres)
                self.yoloe = m
                self.estado["yoloe"] = True
                if self.propio is None:
                    self.estado.update(fuente="fallback_yoloe", pesos=config.PESO_YOLOE.split("/")[-1])
            except Exception as e:
                self.estado["error_yoloe"] = f"{type(e).__name__}: {e}"
        if self.propio is None and self.yoloe is None and self.coco is not None:
            self.estado.update(fuente="fallback_coco", pesos=config.PESO_COCO_SEG.split("/")[-1])

    # --------------------------------------------------------------- YOLOE compartido con M3 (llantas)
    def analizar_yoloe(self, img: np.ndarray) -> dict | None:
        """Una sola pasada de YOLOE: vehículos + llantas segmentadas (cache para M2 y M3)."""
        if self.yoloe is None:
            return None
        r = self.yoloe.predict(img, conf=min(config.CONF_VEHICULO, config.CONF_LLANTA), imgsz=config.IMGSZ,
                               device=self.dispositivo, verbose=False)[0]
        vehiculos, llantas = [], []
        if r.boxes is not None and len(r.boxes):
            alto, ancho = r.orig_shape
            clases = r.boxes.cls.cpu().numpy().astype(int)
            confs = r.boxes.conf.cpu().numpy()
            cajas = r.boxes.xyxy.cpu().numpy()
            polis = r.masks.xy if r.masks is not None else [None] * len(clases)
            for c, s, b, poly in zip(clases, confs, cajas, polis):
                nombre = r.names[int(c)]
                if nombre in PROMPTS_VEHICULO and s >= config.CONF_VEHICULO:
                    vehiculos.append({"clase": PROMPTS_VEHICULO[nombre], "conf": float(s),
                                      "box": [float(v) for v in b], "mask": mascara_de_poligono(poly, alto, ancho)})
                elif nombre in PROMPTS_LLANTA and s >= config.CONF_LLANTA and poly is not None and len(poly) >= 3:
                    llantas.append({"conf": float(s), "box": [float(v) for v in b],
                                    "mask": mascara_de_poligono(poly, alto, ancho).astype(np.uint8)})
        return {"vehiculos": nms_simple(vehiculos, 0.7), "llantas": nms_simple(llantas, 0.5)}

    # --------------------------------------------------------------- segmentación
    def segmentar(self, img: np.ndarray, cache_yoloe: dict | None = None) -> list[dict]:
        if self.propio is not None:
            r = self.propio.predict(img, conf=config.CONF_VEHICULO, device=self.dispositivo,
                                    agnostic_nms=True, verbose=False)[0]
            return _resultado_a_dets(r, normalizar_clase)
        if self.yoloe is not None:
            cache = cache_yoloe if cache_yoloe is not None else self.analizar_yoloe(img)
            return cache["vehiculos"] if cache else []
        if self.coco is not None:
            r = self.coco.predict(img, conf=config.CONF_VEHICULO, device=self.dispositivo,
                                  agnostic_nms=True, verbose=False)[0]
            return _resultado_a_dets(r, lambda n: COCO_A_CLASE.get(n))
        raise RuntimeError("M2 sin modelo disponible")

    @staticmethod
    def principal(dets: list[dict], alto: int, ancho: int) -> dict | None:
        """Vehículo principal = el más cercano a la cámara (mayor área de máscara ponderada por confianza)."""
        if not dets:
            return None
        return max(dets, key=lambda d: float(d["mask"].sum()) * (0.5 + d["conf"]))

    @staticmethod
    def a_json(d: dict, alto: int, ancho: int) -> dict:
        return {
            "categoria": d["clase"],
            "confianza": round(d["conf"], 3),
            "area_mascara": round(float(d["mask"].sum()) / float(alto * ancho), 4),
            "bbox": caja_int(d["box"]),
        }
