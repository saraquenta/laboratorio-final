"""M1 · Detección de placas (YOLOv9-t ONNX) + OCR con validación del formato boliviano.

- Detector: yolo-v9-t-384-license-plates-end2end.onnx (open-image-models), igual que detector.py
  de la guía de tres entornos.
- Lector principal (en proceso, entorno venv): fast-plate-ocr con cct_xs_v2_global.onnx.
- Lectores alternativos (en su propio entorno, vía subproceso): Tesseract (conda) y EasyOCR (mamba).
- Formato boliviano: ^\\d{3,4}[A-Z]{3}$ con corrección posicional de confusiones típicas de OCR.
"""
from __future__ import annotations

import json
import os
import re
import subprocess
import sys
import tempfile
import time
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

import cv2
import numpy as np

from . import config
from .utilidades import caja_int, contenida

FORMATO_BOLIVIA = re.compile(r"^\d{3,4}[A-Z]{3}$")
# En la parte numérica una letra suele ser un dígito mal leído, y viceversa en la parte de letras.
A_DIGITO = {"O": "0", "Q": "0", "D": "0", "U": "0", "I": "1", "L": "1", "J": "1", "Z": "2",
            "S": "5", "B": "8", "G": "6", "T": "7", "A": "4"}
A_LETRA = {"0": "O", "1": "I", "2": "Z", "5": "S", "8": "B", "6": "G", "7": "T", "4": "A", "3": "B"}
LADO = 384


def limpiar(texto: str) -> str:
    return re.sub(r"[^A-Z0-9]", "", (texto or "").upper())


def normalizar_placa(crudo: str) -> tuple[str, bool]:
    """Devuelve (placa_normalizada, cumple_formato_bolivia)."""
    t = limpiar(crudo)
    if FORMATO_BOLIVIA.match(t):
        return t, True
    m = re.search(r"\d{3,4}[A-Z]{3}", t)
    if m:
        return m.group(0), True
    for digitos in (4, 3):
        largo = digitos + 3
        for inicio in range(0, max(0, len(t) - largo) + 1):
            seg = t[inicio:inicio + largo]
            if len(seg) != largo:
                continue
            cand = "".join(A_DIGITO.get(c, c) for c in seg[:digitos]) + "".join(A_LETRA.get(c, c) for c in seg[digitos:])
            if FORMATO_BOLIVIA.match(cand):
                return cand, True
    return t, False


class DetectorPlacas:
    """Mismo preprocesamiento que detector.py (letterbox 384x384, relleno gris 114)."""

    def __init__(self, ruta: Path):
        import onnxruntime as ort
        proveedores = [p for p in ("CUDAExecutionProvider", "CPUExecutionProvider") if p in ort.get_available_providers()]
        self.sesion = ort.InferenceSession(str(ruta), providers=proveedores or ["CPUExecutionProvider"])
        self.entrada = self.sesion.get_inputs()[0].name
        self.proveedores = self.sesion.get_providers()

    def detectar(self, imagen: np.ndarray, umbral: float = 0.35) -> list[tuple[int, int, int, int, float]]:
        alto, ancho = imagen.shape[:2]
        escala = min(LADO / alto, LADO / ancho)
        nuevo_ancho, nuevo_alto = round(ancho * escala), round(alto * escala)
        margen_x, margen_y = (LADO - nuevo_ancho) / 2, (LADO - nuevo_alto) / 2
        lienzo = cv2.resize(imagen, (nuevo_ancho, nuevo_alto), interpolation=cv2.INTER_LINEAR)
        lienzo = cv2.copyMakeBorder(lienzo, round(margen_y - 0.1), round(margen_y + 0.1),
                                    round(margen_x - 0.1), round(margen_x + 0.1),
                                    cv2.BORDER_CONSTANT, value=(114, 114, 114))
        entrada = (lienzo[:, :, ::-1].transpose(2, 0, 1) / 255.0).astype(np.float32)[None]
        salida = self.sesion.run(None, {self.entrada: entrada})[0]
        cajas = []
        for fila in salida:
            _, x1, y1, x2, y2, _, confianza = [float(v) for v in fila[:7]]
            if confianza < umbral:
                continue
            x1, x2 = [(v - margen_x) / escala for v in (x1, x2)]
            y1, y2 = [(v - margen_y) / escala for v in (y1, y2)]
            cajas.append((int(max(0, x1)), int(max(0, y1)), int(min(ancho, x2)), int(min(alto, y2)), confianza))
        return cajas


class LectorFastOCR:
    def __init__(self):
        from fast_plate_ocr import LicensePlateRecognizer
        self.lector = LicensePlateRecognizer(onnx_model_path=str(config.OCR_ONNX),
                                             plate_config_path=str(config.OCR_CONFIG))
        try:
            import fast_plate_ocr
            self.version = getattr(fast_plate_ocr, "__version__", "")
        except Exception:  # pragma: no cover
            self.version = ""

    def leer(self, recorte_bgr: np.ndarray) -> tuple[str, float | None]:
        rgb = cv2.cvtColor(recorte_bgr, cv2.COLOR_BGR2RGB)
        probs = None
        if hasattr(self.lector, "run_one"):
            pred = self.lector.run_one(rgb, return_confidence=True)
            texto = getattr(pred, "plate", pred)
            probs = getattr(pred, "char_probs", None)
        else:  # versiones antiguas: run() devuelve (placas, probabilidades)
            res = self.lector.run(rgb, return_confidence=True)
            if isinstance(res, tuple):
                textos, probs = res
                texto = textos[0]
                probs = probs[0] if probs is not None else None
            else:
                texto = res[0]
        texto = str(texto).replace("_", "")
        conf = float(np.mean(np.asarray(probs, dtype=float))) if probs is not None and np.size(probs) else None
        return texto, conf


class M1Placas:
    nombre = "M1 · YOLOv9-t ONNX + fast-plate-ocr"

    def __init__(self):
        self.estado = {"cargado": False, "detector": config.DETECTOR_PLACAS.name, "ocr": "fast-plate-ocr",
                       "error": None}
        self.detector: DetectorPlacas | None = None
        self.lector: LectorFastOCR | None = None
        try:
            self.detector = DetectorPlacas(config.DETECTOR_PLACAS)
            self.estado["proveedores_onnx"] = self.detector.proveedores
            self.lector = LectorFastOCR()
            self.estado["ocr_version"] = self.lector.version
            self.estado["cargado"] = True
        except Exception as e:  # el servidor arranca aunque falte M1 y lo informa en /health
            self.estado["error"] = f"{type(e).__name__}: {e}"

    # ------------------------------------------------------------------ en proceso (venv)
    def inferir(self, img: np.ndarray, caja_vehiculo: list | None = None) -> dict:
        if not self.estado["cargado"]:
            raise RuntimeError("M1 no está cargado: " + str(self.estado["error"]))
        t0 = time.perf_counter()
        cajas = self.detector.detectar(img, config.UMBRAL_PLACA)
        candidatos = []
        for x1, y1, x2, y2, conf_det in cajas:
            if x2 - x1 < 8 or y2 - y1 < 4:
                continue
            # margen pequeño alrededor de la placa para no cortar caracteres
            mx, my = int(0.04 * (x2 - x1)), int(0.08 * (y2 - y1))
            recorte = img[max(0, y1 - my):y2 + my, max(0, x1 - mx):x2 + mx]
            crudo, conf_ocr = self.lector.leer(recorte)
            texto, valido = normalizar_placa(crudo)
            dentro = caja_vehiculo is None or contenida([x1, y1, x2, y2], caja_vehiculo) > 0.6
            puntaje = conf_det * (1.6 if valido else 1.0) * (1.3 if dentro else 1.0)
            candidatos.append({
                "texto": texto, "texto_crudo": crudo, "formato_bolivia": valido,
                "confianza": round(conf_ocr if conf_ocr is not None else conf_det, 3),
                "confianza_deteccion": round(conf_det, 3),
                "confianza_lectura": None if conf_ocr is None else round(conf_ocr, 3),
                "bbox": caja_int([x1, y1, x2, y2]), "_puntaje": puntaje,
            })
        candidatos.sort(key=lambda c: -c["_puntaje"])
        for c in candidatos:
            c.pop("_puntaje", None)
        return {
            "placa": candidatos[0] if candidatos else None,
            "otras_placas": candidatos[1:],
            "lector": "fast-plate-ocr",
            "entorno": "venv",
            "latencia_ms": round((time.perf_counter() - t0) * 1000, 1),
        }

    # ------------------------------------------------------------------ comparativa de entornos (bono +5)
    @staticmethod
    def _python_de(entorno: str) -> str:
        return {"venv": config.PY_PLACAS_VENV or sys.executable,
                "conda": config.PY_PLACAS_CONDA,
                "mamba": config.PY_PLACAS_MAMBA}[entorno]

    @staticmethod
    def entornos_disponibles() -> dict:
        res = {}
        for entorno, script in (("venv", "placas_fastocr.py"), ("conda", "placas_tesseract.py"), ("mamba", "placas_easyocr.py")):
            py = M1Placas._python_de(entorno)
            res[entorno] = {"python": py, "existe": Path(py).exists(), "script": script}
        return res

    def leer_con_entorno(self, img: np.ndarray, entorno: str) -> dict:
        """Ejecuta el script del lector dentro de su propio entorno (venv/conda/mamba) como subproceso."""
        script = {"venv": "placas_fastocr.py", "conda": "placas_tesseract.py", "mamba": "placas_easyocr.py"}[entorno]
        nombre_lector = {"venv": "fast-plate-ocr", "conda": "Tesseract", "mamba": "EasyOCR"}[entorno]
        python = self._python_de(entorno)
        base = {"lector": nombre_lector, "entorno": entorno, "python": python}
        if not Path(python).exists():
            return base | {"error": f"No existe el Python del entorno {entorno}: {python}. Ejecute setup_runpod.sh.",
                           "placa": None}
        with tempfile.NamedTemporaryFile(suffix=".jpg", delete=False) as tmp:
            cv2.imwrite(tmp.name, img)
            ruta = tmp.name
        t0 = time.perf_counter()
        try:
            env = dict(os.environ, MODELOS_DIR=str(config.MODELOS_DIR), PYTHONIOENCODING="utf-8")
            proc = subprocess.run([python, str(config.SCRIPTS_ENTORNOS / script), ruta], capture_output=True,
                                  text=True, timeout=config.TIMEOUT_ENTORNO, env=env, cwd=str(config.SCRIPTS_ENTORNOS))
            if proc.returncode != 0:
                return base | {"error": (proc.stderr or proc.stdout)[-800:], "placa": None}
            datos = json.loads(proc.stdout.strip().splitlines()[-1])
        except subprocess.TimeoutExpired:
            return base | {"error": "Tiempo de espera agotado en el entorno " + entorno, "placa": None}
        except Exception as e:
            return base | {"error": f"{type(e).__name__}: {e}", "placa": None}
        finally:
            try:
                os.unlink(ruta)
            except OSError:
                pass
        placas = []
        for p in datos.get("placas", []):
            texto, valido = normalizar_placa(p.get("texto", ""))
            conf_l = p.get("confianza_lectura")
            conf_d = p.get("confianza_deteccion")
            placas.append({
                "texto": texto, "texto_crudo": p.get("texto", ""), "formato_bolivia": valido,
                "confianza": round((conf_l if conf_l is not None else (conf_d or 0)) / 100, 3),
                "confianza_deteccion": None if conf_d is None else round(conf_d / 100, 3),
                "confianza_lectura": None if conf_l is None else round(conf_l / 100, 3),
                "bbox": p.get("bbox"),
            })
        placas.sort(key=lambda p: (not p["formato_bolivia"], -(p["confianza"] or 0)))
        return base | {
            "placa": placas[0] if placas else None,
            "otras_placas": placas[1:],
            "ejecutable": datos.get("ejecutable"),
            "python_version": datos.get("python"),
            "libreria": datos.get("libreria"),
            "milisegundos_script": datos.get("milisegundos"),
            "latencia_ms": round((time.perf_counter() - t0) * 1000, 1),
        }

    def comparar(self, img: np.ndarray, lectores: list[str]) -> list[dict]:
        entornos = {"fastocr": "venv", "tesseract": "conda", "easyocr": "mamba"}
        with ThreadPoolExecutor(max_workers=3) as ex:
            futuros = [ex.submit(self.leer_con_entorno, img, entornos[l]) for l in lectores]
            return [f.result() for f in futuros]
