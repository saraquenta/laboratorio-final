# Sistema Inteligente de Control de Peaje 🇧🇴

**IAM-811 Machine Learning y Aprendizaje Profundo · Laboratorio final (entrega individual, 120/100)**

Sistema de peaje que, a partir de la cámara de un celular o de una foto, **lee la placa boliviana (M1)**, **segmenta y clasifica el vehículo (M2)**, **cuenta los ejes con keypoints de llantas (M3)** y **cuenta pasajeros con privacidad estricta (M4)**, calcula la **tarifa en Bs**, registra el paso en tiempo real, dispara **alertas** (evasión / sin saldo / placa ilegible) en la web, en la app y en un **Arduino Uno**, y ofrece un **asistente IA** (LLM open-source en RunPod) que guía al usuario dentro del sistema.

> 📘 **Guía para dejarlo funcionando en la nube:** [`GUIA_PASO_A_PASO_POST_DESARROLLO.md`](GUIA_PASO_A_PASO_POST_DESARROLLO.md)
> 🏗️ Arquitectura detallada (Mermaid): [`docs/arquitectura.md`](docs/arquitectura.md) · API: [`docs/openapi.yaml`](docs/openapi.yaml) · Postman: [`docs/postman_collection.json`](docs/postman_collection.json)

## Arquitectura (todo en la nube)

```mermaid
flowchart LR
    RF[(Roboflow)] --> CO[Colab T4<br/>entrenamiento] --> PE[(pesos .pt)]
    PE --> RP[RunPod GPU :8000<br/>FastAPI M1-M4 + Ollama qwen2.5:7b]
    WEB[Render · Laravel 12 Docker<br/>+ PostgreSQL] -- HTTPS + X-API-Token --> RP
    WEB --> PU[Pusher] --> NAV[Panel web<br/>Chrome/Edge]
    APK[App Flutter APK] -- HTTPS Bearer --> WEB
    G[Google OAuth<br/>lista blanca] --- WEB
    G --- APK
    NAV -- Web Serial USB --> ARD[Arduino Uno<br/>3 LEDs + buzzer]
```

| Capa | Tecnología | Dónde corre |
|---|---|---|
| Datasets | Roboflow Universe | Nube (Roboflow) |
| Entrenamiento | 4 notebooks (YOLO11s-seg, YOLO11s-pose, OCR) | Google Colab GPU T4 |
| Inferencia + LLM | FastAPI/Uvicorn, Ultralytics, ONNXRuntime, fast-plate-ocr, Tesseract, EasyOCR, **Ollama** | **RunPod** (plan B: Colab + cloudflared) |
| Web + API + BD | **Laravel 12** (PHP 8.4, Blade, Bootstrap 5, Sanctum, Socialite), PostgreSQL | **Render** (Docker, HTTPS) |
| Tiempo real | Pusher Channels + Laravel Echo | Pusher |
| Móvil | Flutter (Android APK), `google_sign_in`, `camera` | Celular del operador |
| Hardware | Arduino Uno + 3 LEDs + buzzer | USB al navegador (Web Serial API) |

## Funcionalidades

- **5 pestañas de inferencia:** **General** (pipeline completo M1+M2+M3+M4 en tiempo real) y **M1, M2, M3, M4** (un laboratorio por modelo, con las 19 fotos reales de placas bolivianas precargadas).
- **Login exclusivo con Google** (web y app) + **lista blanca** (`usuarios`) con roles `administrador` / `operador`; cuentas no autorizadas → **HTTP 403 «Acceso denegado: cuenta no autorizada»**. El docente `doc.alvaro.pinto.ma@unifranz.edu.bo` se precarga como administrador.
- **CRUD** de vehículos, tarifas (Bs por categoría y ejes), casetas y usuarios; historial de pasos con modal de evidencia; alertas en tiempo real.
- **Asistente guía estricto** (burbuja en todas las vistas + `/chat`): navega a pestañas («llévame a M1»), busca placas con **referencias exactas** y corrección OCR (`O↔0, I↔1, B↔8, S↔5, 3↔8` + Levenshtein ≤ 2 → «¿Quisiste decir…?»), clasifica en 4 estados y **rechaza todo tema ajeno al peaje**. Usa **Ollama (qwen2.5:7b) en RunPod**, con respaldo determinista.
- **Configuración en caliente** de `INFERENCE_URL`, `INFERENCE_TOKEN` y `OLLAMA_MODEL` (cambiar RunPod ↔ Colab sin redeploy).
- `php artisan peaje:exportar-bd` → dump **JSON + SQL** para Google Drive.

## Puntos adicionales (+20)

| Bono | Implementación |
|---|---|
| **+5 Entornos venv / conda / mamba en producción** | `inferencia/requirements-venv.txt` (servidor + fast-plate-ocr), `environment-conda.yml` (Tesseract), `environment-mamba.yml` (EasyOCR). El servidor en RunPod ejecuta cada lector en su entorno (pestaña M1 → «Comparativa»). `diagnostico_entorno.py` guarda `.txt`/`.json` por entorno. |
| **+5 Inferencia en vivo en RunPod** | `inferencia/app.py` en `https://<POD_ID>-8000.proxy.runpod.net`, `setup_runpod.sh`, `servidor_inferencia_runpod.ipynb`; intercambiable con Colab (`servidor_inferencia_colab.ipynb` + cloudflared). |
| **+5 Pasajeros por segmentación (M4)** | YOLO11s-seg `person` dentro de la máscara del vehículo → `pasajeros` en el JSON, columna `pasos.pasajeros`, visible en web y móvil. Sin reconocimiento facial, sin recortes, personas difuminadas. |
| **+5 Hardware de alertas** | Arduino Uno (`hardware/arduino_uno_alerta_peaje`) con LEDs azul/verde/rojo + buzzer, controlado desde el panel HTTPS por **Web Serial API** (B/G/R/I con `ACK`). |

## Estructura del repositorio

```
sistema-peaje-ia/
├── entrenamiento/          4 notebooks Colab (01 OCR Bolivia · 02 YOLO11s-seg · 03 YOLO11s-pose · 04 pasajeros) + ground truth de las 19 placas
├── inferencia/             FastAPI unificado (app.py + paquete peaje/), scripts_entornos/, requirements-venv.txt,
│                           environment-conda.yml, environment-mamba.yml, diagnostico_entorno.py, descargar_modelos.py,
│                           setup_runpod.sh, iniciar_servidor.sh, iniciar_ollama.sh, Dockerfile, notebooks RunPod/Colab, tests/
├── web/                    Laravel 12 (app/, routes/, resources/views, database/seeders con 19 fotos, tests/), Dockerfile, docker/start.sh
├── movil/                  App Flutter (Modo Caseta, Modo Consulta, Google Sign-In)
├── hardware/arduino_uno_alerta_peaje/   Firmware .ino + DIAGRAMA_CONEXION.md
├── docs/                   arquitectura.md, openapi.yaml, postman_collection.json
├── render.yaml             Blueprint de Render (Web Service Docker + PostgreSQL)
├── .env.example            Todas las variables del sistema (sin secretos)
└── GUIA_PASO_A_PASO_POST_DESARROLLO.md
```

## Despliegue en Render (resumen)

1. Render → **New → Blueprint** → repositorio `saraquenta/laboratorio-final` (usa `render.yaml`).
2. Complete las variables `sync: false` (Google, Pusher, `INFERENCE_URL`, `INFERENCE_TOKEN`, `APP_URL`, `ADMIN_EMAIL`).
3. El contenedor ejecuta `web/docker/start.sh`: migraciones `--force`, seeder idempotente, cachés y Apache en `$PORT`. HTTPS lo pone Render; Laravel confía en el proxy (`trustProxies('*')`) y fuerza `https`.

Detalle completo, con capturas a revisar y errores comunes, en la guía paso a paso.

## Recrear los entornos (bono +5)

```bash
# 1) VENV · servidor FastAPI + M1..M4 + fast-plate-ocr (en RunPod reutiliza el PyTorch CUDA de la plantilla)
python3.11 -m venv --system-site-packages /workspace/entornos/peaje-venv
/workspace/entornos/peaje-venv/bin/pip install -r inferencia/requirements-venv.txt

# 2) CONDA · Tesseract (binario + tessdata + pytesseract)
conda env create -f inferencia/environment-conda.yml        # crea placas-conda

# 3) MAMBA · EasyOCR (PyTorch)
mamba env create -f inferencia/environment-mamba.yml        # crea placas-mamba

# Evidencia: diagnóstico de cada entorno (.txt y .json)
/workspace/entornos/peaje-venv/bin/python inferencia/diagnostico_entorno.py --salida /workspace/evidencias
conda run -n placas-conda python inferencia/diagnostico_entorno.py --salida /workspace/evidencias
mamba run -n placas-mamba python inferencia/diagnostico_entorno.py --salida /workspace/evidencias
```

`setup_runpod.sh` hace todo lo anterior automáticamente (más modelos con SHA-256, Ollama y Uvicorn).

## Desarrollo local y pruebas

```powershell
# Web (SQLite)
cd web; composer install; npm install; npm run build
copy .env.example .env; php artisan key:generate
php artisan migrate --seed
php artisan test            # 58 pruebas: auth/lista blanca, API, agente, panel, tarifas, exportación

# Inferencia: lógica pura (normalización boliviana y conteo de ejes)
cd ..\inferencia; python -m unittest discover -s tests -v

# Móvil
cd ..\movil; flutter pub get; flutter analyze; flutter test
```

> En producción **nada usa localhost**: la web vive en Render, la inferencia en RunPod, el tiempo real en Pusher y la app apunta a la URL HTTPS de Render.

## Seguridad

- `.gitignore` estricto: sin `.env`, tokens, `client_secret`, `google-services.json`, keystores ni pesos `.pt`/`.onnx`.
- El servidor de inferencia exige `X-API-Token`; Ollama solo escucha en `127.0.0.1` dentro del Pod.
- Login solo con Google + lista blanca; API con tokens Sanctum; canal Pusher privado.
- Las 19 fotos de placas se usan como evidencias iniciales exigidas por el docente; los propietarios del seeder son ficticios.
