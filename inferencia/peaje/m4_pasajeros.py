"""M4 · Identificación y conteo de pasajeros por segmentación de instancias (Bono +5).

PRIVACIDAD ESTRICTA:
- Solo se cuentan instancias "person" cuya máscara cae dentro del vehículo.
- NO hay reconocimiento facial, NO se identifican personas y NO se guardan recortes.
- En la imagen anotada, toda persona (dentro o fuera del vehículo) se DIFUMINA; las de dentro
  además llevan una máscara semitransparente y el número de conteo.
"""
from __future__ import annotations

import numpy as np

from . import config
from .utilidades import caja_int, contenida, mascara_de_poligono


class M4Pasajeros:
    def __init__(self, modelo_coco=None):
        self.estado = {"fuente": "no_disponible", "pesos": None, "error": None,
                       "privacidad": "sin reconocimiento facial, sin recortes, rostros difuminados"}
        self.modelo = None
        self.clase_persona = 0
        try:
            import torch
            self.dispositivo = 0 if torch.cuda.is_available() else "cpu"
        except Exception:  # pragma: no cover
            self.dispositivo = "cpu"
        if config.PESO_M4.exists():
            try:
                from ultralytics import YOLO
                self.modelo = YOLO(str(config.PESO_M4))
                self.estado.update(fuente="propio", pesos=config.PESO_M4.name)
            except Exception as e:
                self.estado["error"] = f"Pesos propios inválidos: {e}"
        if self.modelo is None and modelo_coco is not None:
            self.modelo = modelo_coco
            self.estado.update(fuente="fallback_yolo11s_seg_coco", pesos=config.PESO_COCO_SEG.split("/")[-1])
        if self.modelo is not None:
            nombres = {int(k): str(v).lower() for k, v in self.modelo.names.items()}
            self.clase_persona = next((k for k, v in nombres.items() if v in ("person", "persona", "pasajero")), 0)

    def personas(self, img: np.ndarray) -> list[dict]:
        if self.modelo is None:
            raise RuntimeError("M4 sin modelo disponible")
        alto, ancho = img.shape[:2]
        r = self.modelo.predict(img, conf=config.CONF_PERSONA, classes=[self.clase_persona],
                                device=self.dispositivo, verbose=False)[0]
        res = []
        if r.boxes is None or len(r.boxes) == 0:
            return res
        polis = r.masks.xy if r.masks is not None else [None] * len(r.boxes)
        for b, s, poly in zip(r.boxes.xyxy.cpu().numpy(), r.boxes.conf.cpu().numpy(), polis):
            mask = mascara_de_poligono(poly, alto, ancho) if poly is not None and len(poly) >= 3 else None
            if mask is None:
                x1, y1, x2, y2 = caja_int(b)
                mask = np.zeros((alto, ancho), bool)
                mask[y1:y2, x1:x2] = True
            res.append({"conf": float(s), "box": [float(v) for v in b], "mask": mask})
        return res

    def inferir(self, img: np.ndarray, vehiculo: dict | None) -> dict:
        todas = self.personas(img)
        dentro, fuera = [], []
        for p in todas:
            es_pasajero = False
            if vehiculo is not None:
                en_caja = contenida(p["box"], vehiculo["box"]) >= 0.6
                vm = vehiculo.get("mask")
                frac_mascara = float((p["mask"] & vm).sum()) / max(1.0, float(p["mask"].sum())) if vm is not None else 1.0
                es_pasajero = en_caja and frac_mascara >= 0.35
            (dentro if es_pasajero else fuera).append(p)
        conf = round(float(np.mean([p["conf"] for p in dentro])), 3) if dentro else None
        return {
            "conteo": len(dentro),
            "confianza_promedio": conf,
            "personas_fuera_del_vehiculo_difuminadas": len(fuera),
            "nota": "" if vehiculo is not None else "Sin vehículo detectado: no se cuentan pasajeros",
            "privacidad": "Conteo por segmentación; sin reconocimiento facial ni recortes de rostros.",
            "_dentro": dentro,
            "_fuera": fuera,
        }
