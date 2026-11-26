"""Servidor de inferencia unificado · Sistema Inteligente de Control de Peaje (IAM-811).

FastAPI + Uvicorn en 0.0.0.0:8000 (RunPod: https://<POD_ID>-8000.proxy.runpod.net,
Colab: túnel cloudflared). Todos los endpoints (excepto /health y /) exigen el header X-API-Token.

Endpoints:
  GET  /health          estado, GPU, modelos (propios o fallback), Ollama, versiones, latencia base
  POST /inferir         pipeline completo M1 + M2 + M3 + M4
  POST /inferir/m1      placas + OCR (lector=fastocr|tesseract|easyocr|todos)  · alias /inferir-placa
  POST /inferir/m2      segmentación de vehículos
  POST /inferir/m3      keypoints de llantas + ejes + vista
  POST /inferir/m4      pasajeros (privacidad estricta)
  POST /llm/chat        proxy a Ollama (qwen2.5:7b por defecto) en el mismo Pod
La imagen se envía como multipart/form-data (campo "imagen") o como JPEG raw en el cuerpo.
"""
from __future__ import annotations

import os
import platform
import sys
import threading
import time
from contextlib import asynccontextmanager

import numpy as np
from fastapi import Body, Depends, FastAPI, Header, HTTPException, Request
from fastapi.responses import JSONResponse
from starlette.concurrency import run_in_threadpool

from peaje import config, dibujo, llm
from peaje.utilidades import a_base64, caja_int, decodificar

LOCK = threading.Lock()          # una inferencia a la vez sobre la GPU
INICIO = time.time()


class Motor:
    """Carga los 4 modelos una sola vez. Si algo falla, el servidor arranca igual y lo informa en /health."""

    def __init__(self):
        self.errores: dict[str, str] = {}
        self.latencia_base_ms = None
        self.coco = None
        self.m1 = self.m2 = self.m3 = self.m4 = None
        try:
            from ultralytics import YOLO
            self.coco = YOLO(config.PESO_COCO_SEG)            # yolo11s-seg (COCO): M4 y último fallback de M2
        except Exception as e:
            self.errores["yolo11s-seg"] = f"{type(e).__name__}: {e}"
        from peaje.m1_placas import M1Placas
        from peaje.m2_vehiculos import M2Vehiculos
        from peaje.m3_ejes import M3Ejes
        from peaje.m4_pasajeros import M4Pasajeros
        for nombre, fabrica in (("m1", M1Placas), ("m2", lambda: M2Vehiculos(self.coco)),
                                ("m3", lambda: M3Ejes(self.m2)), ("m4", lambda: M4Pasajeros(self.coco))):
            try:
                setattr(self, nombre, fabrica())
            except Exception as e:
                self.errores[nombre] = f"{type(e).__name__}: {e}"
        self._calentar()

    def _calentar(self):
        lienzo = np.full((480, 640, 3), 127, np.uint8)
        try:
            t0 = time.perf_counter()
            self.pipeline(lienzo, anotar=False)
            self.latencia_base_ms = round((time.perf_counter() - t0) * 1000, 1)
        except Exception as e:
            self.errores["calentamiento"] = f"{type(e).__name__}: {e}"

    # ------------------------------------------------------------------ piezas
    def _requiere(self, nombre):
        m = getattr(self, nombre)
        if m is None:
            raise HTTPException(503, f"{nombre.upper()} no disponible: {self.errores.get(nombre, 'sin modelo')}")
        return m

    def _vehiculos(self, img, cache):
        m2 = self._requiere("m2")
        dets = m2.segmentar(img, cache)
        alto, ancho = img.shape[:2]
        return dets, m2.principal(dets, alto, ancho)

    def _cache_yoloe(self, img, necesita_m2=True, necesita_m3=True):
        m2 = self.m2
        if m2 is None or m2.yoloe is None:
            return None
        usa = (necesita_m2 and m2.propio is None) or (necesita_m3 and self.m3 is not None and self.m3.propio is None)
        return m2.analizar_yoloe(img) if usa else None

    # ------------------------------------------------------------------ endpoints
    def pipeline(self, img, anotar=True) -> dict:
        t0 = time.perf_counter()
        alto, ancho = img.shape[:2]
        with LOCK:
            cache = self._cache_yoloe(img)
            dets, veh = self._vehiculos(img, cache)
            r1 = self._requiere("m1").inferir(img, veh["box"] if veh else None)
            r3 = self._requiere("m3").inferir(img, veh, cache)
            r4 = self._requiere("m4").inferir(img, veh)
        m2 = self.m2
        res = {
            "placa": r1["placa"],
            "vehiculo": m2.a_json(veh, alto, ancho) if veh else None,
            "vehiculos_detectados": [m2.a_json(d, alto, ancho) for d in dets],
            "ejes": r3["ejes"],
            "vista_vehiculo": r3["vista_vehiculo"],
            "nota_ejes": r3["nota"],
            "keypoints": r3["keypoints"],
            "llantas_detalle": r3["llantas_detalle"],
            "pasajeros": {"conteo": r4["conteo"], "confianza_promedio": r4["confianza_promedio"]},
            "fuentes_modelos": self.fuentes(),
        }
        if anotar:
            vis = dibujo.difuminar_personas(img.copy(), r4["_fuera"], resaltar=False)
            vis = dibujo.difuminar_personas(vis, r4["_dentro"], resaltar=True)
            vis = dibujo.vehiculos(vis, dets, veh)
            vis = dibujo.llantas(vis, r3)
            vis = dibujo.placa(vis, r1["placa"])
            p = r1["placa"]
            vis = dibujo.encabezado(vis, [
                f"Placa: {p['texto'] if p else 'NO LEIDA'}  |  Categoria: {veh['clase'] if veh else '-'}",
                f"Ejes: {r3['ejes'] if r3['ejes'] is not None else 'N/D'} ({r3['vista_vehiculo']})  |  Pasajeros: {r4['conteo']}",
            ])
            res["imagen_anotada_base64"] = a_base64(vis, config.MAX_LADO_ANOTADA)
        res["latencia_ms"] = round((time.perf_counter() - t0) * 1000, 1)
        return res

    def solo_m1(self, img, lector: str) -> dict:
        t0 = time.perf_counter()
        m1 = self._requiere("m1")
        lector = (lector or "fastocr").lower()
        if lector in ("todos", "comparar", "comparativa"):
            with LOCK:
                base = m1.inferir(img)
            comparativa = m1.comparar(img, ["fastocr", "tesseract", "easyocr"])
            res = {"placa": base["placa"], "otras_placas": base["otras_placas"], "lector": "comparativa",
                   "comparativa": comparativa}
        elif lector in ("tesseract", "easyocr"):
            r = m1.comparar(img, [lector])[0]
            if r.get("error"):
                raise HTTPException(503, r["error"])
            res = {"placa": r["placa"], "otras_placas": r.get("otras_placas", []), "lector": r["lector"],
                   "entorno": r["entorno"], "python_entorno": r.get("ejecutable") or r.get("python"),
                   "libreria": r.get("libreria")}
        else:
            with LOCK:
                r = m1.inferir(img)
            res = {"placa": r["placa"], "otras_placas": r["otras_placas"], "lector": "fast-plate-ocr",
                   "entorno": "venv", "python_entorno": sys.executable}
        p = res["placa"]
        vis = img.copy()
        for otra in res.get("otras_placas", []):
            vis = dibujo.placa(vis, otra)
        vis = dibujo.placa(vis, p)
        if p and p.get("bbox"):
            x1, y1, x2, y2 = p["bbox"]
            recorte = img[max(0, y1):y2, max(0, x1):x2]
            if recorte.size:
                res["recorte_base64"] = a_base64(recorte, 480, 90)
        vis = dibujo.encabezado(vis, [f"M1 Placa: {p['texto'] if p else 'NO LEIDA'}  |  Bolivia: "
                                      f"{'SI' if p and p['formato_bolivia'] else 'NO'}  |  {res['lector']}"])
        res["imagen_anotada_base64"] = a_base64(vis, config.MAX_LADO_ANOTADA)
        res["latencia_ms"] = round((time.perf_counter() - t0) * 1000, 1)
        return res

    def solo_m2(self, img) -> dict:
        t0 = time.perf_counter()
        alto, ancho = img.shape[:2]
        with LOCK:
            cache = self._cache_yoloe(img, necesita_m2=True, necesita_m3=False)
            dets, veh = self._vehiculos(img, cache)
        m2 = self.m2
        vis = dibujo.vehiculos(img.copy(), dets, veh)
        vis = dibujo.encabezado(vis, [f"M2 Categoria: {veh['clase'] if veh else 'sin vehiculo'}  |  "
                                      f"instancias: {len(dets)}  |  fuente: {m2.estado['fuente']}"])
        return {
            "vehiculo": m2.a_json(veh, alto, ancho) if veh else None,
            "instancias": [m2.a_json(d, alto, ancho) for d in dets],
            "fuente_modelo": m2.estado["fuente"],
            "imagen_anotada_base64": a_base64(vis, config.MAX_LADO_ANOTADA),
            "latencia_ms": round((time.perf_counter() - t0) * 1000, 1),
        }

    def solo_m3(self, img) -> dict:
        t0 = time.perf_counter()
        alto, ancho = img.shape[:2]
        with LOCK:
            cache = self._cache_yoloe(img)
            _, veh = self._vehiculos(img, cache)
            r3 = self._requiere("m3").inferir(img, veh, cache)
        vis = img.copy()
        if veh:
            x1, y1, x2, y2 = caja_int(veh["box"])
            import cv2
            cv2.rectangle(vis, (x1, y1), (x2, y2), (231, 211, 34), 3)
            dibujo.etiqueta(vis, f"{dibujo.ETIQUETA.get(veh['clase'], veh['clase'])} {veh['conf']:.2f}", x1, y1,
                            (180, 160, 20))
        vis = dibujo.llantas(vis, r3)
        vis = dibujo.encabezado(vis, [f"M3 Ejes: {r3['ejes'] if r3['ejes'] is not None else 'N/D'}  |  vista: "
                                      f"{r3['vista_vehiculo']}  |  llantas: {r3['llantas_total']}"])
        return {
            "ejes": r3["ejes"], "vista_vehiculo": r3["vista_vehiculo"], "nota": r3["nota"],
            "keypoints": r3["keypoints"], "llantas_detalle": r3["llantas_detalle"],
            "vehiculo": self.m2.a_json(veh, alto, ancho) if veh else None,
            "fuente_modelo": self.m3.estado["fuente"],
            "imagen_anotada_base64": a_base64(vis, config.MAX_LADO_ANOTADA),
            "latencia_ms": round((time.perf_counter() - t0) * 1000, 1),
        }

    def solo_m4(self, img) -> dict:
        t0 = time.perf_counter()
        alto, ancho = img.shape[:2]
        with LOCK:
            cache = self._cache_yoloe(img, necesita_m2=True, necesita_m3=False)
            _, veh = self._vehiculos(img, cache)
            r4 = self._requiere("m4").inferir(img, veh)
        vis = dibujo.difuminar_personas(img.copy(), r4["_fuera"], resaltar=False)
        vis = dibujo.difuminar_personas(vis, r4["_dentro"], resaltar=True)
        if veh:
            import cv2
            x1, y1, x2, y2 = caja_int(veh["box"])
            cv2.rectangle(vis, (x1, y1), (x2, y2), (255, 255, 255), 2)
        vis = dibujo.encabezado(vis, [f"M4 Pasajeros: {r4['conteo']}  |  privacidad: rostros difuminados, sin recortes"])
        return {
            "pasajeros": {"conteo": r4["conteo"], "confianza_promedio": r4["confianza_promedio"]},
            "personas_fuera_del_vehiculo_difuminadas": r4["personas_fuera_del_vehiculo_difuminadas"],
            "vehiculo": self.m2.a_json(veh, alto, ancho) if veh else None,
            "nota": r4["nota"],
            "privacidad": {"reconocimiento_facial": False, "recortes_guardados": False,
                           "rostros_difuminados": True, "descripcion": r4["privacidad"]},
            "fuente_modelo": self.m4.estado["fuente"],
            "imagen_anotada_base64": a_base64(vis, config.MAX_LADO_ANOTADA),
            "latencia_ms": round((time.perf_counter() - t0) * 1000, 1),
        }

    def fuentes(self) -> dict:
        return {
            "m1": "yolov9-t-onnx+fast-plate-ocr" if self.m1 and self.m1.estado["cargado"] else "no_disponible",
            "m2": self.m2.estado["fuente"] if self.m2 else "no_disponible",
            "m3": self.m3.estado["fuente"] if self.m3 else "no_disponible",
            "m4": self.m4.estado["fuente"] if self.m4 else "no_disponible",
        }


MOTOR: Motor | None = None


@asynccontextmanager
async def ciclo_de_vida(_app: FastAPI):
    global MOTOR
    MOTOR = await run_in_threadpool(Motor)
    publica = f"https://{os.environ['RUNPOD_POD_ID']}-{config.PUERTO}.proxy.runpod.net" \
        if os.getenv("RUNPOD_POD_ID") else os.getenv("URL_PUBLICA", f"http://<host>:{config.PUERTO}")
    print("=" * 70)
    print("Servidor de inferencia listo:", publica)
    print("Fuentes de modelos:", MOTOR.fuentes())
    if config.TOKEN_GENERADO:
        print("API_TOKEN generado (cópielo en INFERENCE_TOKEN del panel):", config.API_TOKEN)
    if MOTOR.errores:
        print("Advertencias:", MOTOR.errores)
    print("=" * 70, flush=True)
    yield


app = FastAPI(title="API de inferencia · Control de Peaje (M1-M4 + Ollama)", version="1.0.0",
              lifespan=ciclo_de_vida)


def verificar_token(x_api_token: str | None = Header(default=None), authorization: str | None = Header(default=None)):
    token = x_api_token or (authorization[7:] if authorization and authorization.lower().startswith("bearer ") else None)
    if token != config.API_TOKEN:
        raise HTTPException(status_code=401, detail="Token inválido o ausente (header X-API-Token)")


def motor() -> Motor:
    if MOTOR is None:
        raise HTTPException(503, "Modelos cargando, intente en unos segundos")
    return MOTOR


async def leer_imagen(request: Request) -> tuple[np.ndarray, dict]:
    campos = dict(request.query_params)
    tipo = request.headers.get("content-type", "")
    datos = None
    if tipo.startswith("multipart/form-data"):
        form = await request.form()
        for clave, valor in form.multi_items():
            if hasattr(valor, "read"):
                if datos is None:
                    datos = await valor.read()
            else:
                campos[clave] = valor
    else:
        datos = await request.body()
    if not datos:
        raise HTTPException(400, "Imagen vacía: envíe multipart/form-data (campo 'imagen') o JPEG raw")
    if len(datos) > config.MAX_BYTES_IMAGEN:
        raise HTTPException(413, "Imagen demasiado grande")
    try:
        return decodificar(datos), campos
    except ValueError as e:
        raise HTTPException(400, str(e))


def _versiones() -> dict:
    v = {"python": sys.version.split()[0], "so": platform.platform()}
    try:
        import torch
        v.update(torch=torch.__version__, cuda_disponible=torch.cuda.is_available(), cuda=torch.version.cuda,
                 gpu=torch.cuda.get_device_name(0) if torch.cuda.is_available() else None)
    except Exception as e:
        v["torch"] = f"no disponible ({e})"
    for paquete, modulo in (("ultralytics", "ultralytics"), ("onnxruntime", "onnxruntime"), ("opencv", "cv2"),
                            ("fastapi", "fastapi"), ("numpy", "numpy")):
        try:
            v[paquete] = __import__(modulo).__version__
        except Exception:
            v[paquete] = None
    return v


@app.get("/")
def raiz():
    return {"servicio": "Control de Peaje · inferencia M1-M4 + Ollama", "salud": "/health", "docs": "/docs"}


@app.get("/health")
def health():
    m = MOTOR
    estado_llm = llm.estado()
    modelos = {}
    if m is not None:
        from peaje.m1_placas import M1Placas
        modelos = {
            "m1": (m.m1.estado if m.m1 else {"error": m.errores.get("m1")}) | {"entornos_ocr": M1Placas.entornos_disponibles()},
            "m2": m.m2.estado if m.m2 else {"error": m.errores.get("m2")},
            "m3": m.m3.estado if m.m3 else {"error": m.errores.get("m3")},
            "m4": m.m4.estado if m.m4 else {"error": m.errores.get("m4")},
        }
    usa_fallback = any(str(x.get("fuente", "")).startswith("fallback") for x in modelos.values() if isinstance(x, dict))
    return {
        "estado": "ok" if m is not None else "cargando",
        "plataforma": "runpod" if os.getenv("RUNPOD_POD_ID") else ("colab" if "google.colab" in sys.modules or os.getenv("COLAB_RELEASE_TAG") else "otro"),
        "pod_id": os.getenv("RUNPOD_POD_ID"),
        "modelos_cargados": m.fuentes() if m else {},
        "usa_pesos_propios": {k: v.get("fuente") == "propio" for k, v in modelos.items() if k != "m1"},
        "usa_fallback_preentrenado": usa_fallback,
        "modelos": modelos,
        "errores": m.errores if m else {},
        "latencia_base_ms": m.latencia_base_ms if m else None,
        "uptime_s": round(time.time() - INICIO, 1),
        "versiones": _versiones(),
        **estado_llm,
    }


@app.post("/inferir", dependencies=[Depends(verificar_token)])
async def inferir(request: Request):
    img, _ = await leer_imagen(request)
    return await run_in_threadpool(motor().pipeline, img)


@app.post("/inferir/m1", dependencies=[Depends(verificar_token)])
@app.post("/inferir-placa", dependencies=[Depends(verificar_token)])
async def inferir_m1(request: Request):
    img, campos = await leer_imagen(request)
    return await run_in_threadpool(motor().solo_m1, img, campos.get("lector", "fastocr"))


@app.post("/inferir/m2", dependencies=[Depends(verificar_token)])
async def inferir_m2(request: Request):
    img, _ = await leer_imagen(request)
    return await run_in_threadpool(motor().solo_m2, img)


@app.post("/inferir/m3", dependencies=[Depends(verificar_token)])
async def inferir_m3(request: Request):
    img, _ = await leer_imagen(request)
    return await run_in_threadpool(motor().solo_m3, img)


@app.post("/inferir/m4", dependencies=[Depends(verificar_token)])
async def inferir_m4(request: Request):
    img, _ = await leer_imagen(request)
    return await run_in_threadpool(motor().solo_m4, img)


@app.post("/llm/chat", dependencies=[Depends(verificar_token)])
async def llm_chat(cuerpo: dict = Body(...)):
    mensajes = cuerpo.get("messages") or cuerpo.get("mensajes")
    if not isinstance(mensajes, list) or not mensajes:
        raise HTTPException(422, "Se requiere 'messages': [{role, content}, ...]")
    try:
        return await run_in_threadpool(llm.chat, mensajes, cuerpo.get("model"), cuerpo.get("options"),
                                       cuerpo.get("format"))
    except Exception as e:
        return JSONResponse(status_code=503, content={"detail": f"Ollama no disponible: {type(e).__name__}: {e}"})


@app.get("/llm/estado", dependencies=[Depends(verificar_token)])
def llm_estado():
    return llm.estado()


if __name__ == "__main__":
    import uvicorn
    uvicorn.run(app, host=config.HOST, port=config.PUERTO, log_level="info")
