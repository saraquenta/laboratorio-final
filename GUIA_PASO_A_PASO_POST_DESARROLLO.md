# Guía paso a paso post-desarrollo · Sistema Inteligente de Control de Peaje

Siga los pasos **en este orden exacto**. Cada paso termina con un bloque **✅ Verificación**: no avance hasta que todo lo de ese bloque se cumpla. Los bloques **⚠️ Errores comunes** dicen qué hacer si algo falla.

| # | Paso | Tiempo aprox. | Resultado |
|---|---|---|---|
| 1 | Subir el proyecto a GitHub | 10 min | Repo público `saraquenta/laboratorio-final` |
| 2 | Datasets en Roboflow | 40-60 min | `ROBOFLOW_API_KEY` + workspace/project/version de M2, M3 y M4 |
| 3 | Entrenamiento en Google Colab | 3-4 h (GPU) | `m2_vehiculos_seg.pt`, `m3_llantas_pose.pt` (+ `m4`), métricas |
| 4 | RunPod + entornos + Ollama | 40-60 min | `https://<POD_ID>-8000.proxy.runpod.net/health` en verde |
| 5 | Pusher | 5 min | 4 claves de Pusher |
| 6 | Render (web + PostgreSQL) | 20-30 min | `https://<app>.onrender.com` con el docente como administrador |
| 7 | Google Cloud (OAuth web + Android) | 20 min | Login con Google funcionando |
| 8 | App móvil (`.apk`) | 15 min | APK instalado y probado |
| 9 | Arduino Uno | 20 min | LEDs/buzzer respondiendo a la web |
| 10 | Verificación final, Drive y video | 2 h | Carpeta de Drive + video de 8-12 min |

> **Terminología usada:** «PowerShell» = terminal de Windows en esta PC. «Terminal del Pod» = terminal web de RunPod (Linux). Reemplace siempre lo que está entre `< >`.

---

## Paso 1 — Subir el proyecto limpio a GitHub

El repositorio local ya está inicializado en `C:\Users\Katerin\Lab-peaje-final\sistema-peaje-ia` con `origin = https://github.com/saraquenta/laboratorio-final.git` y commits por fase.

1. Abra PowerShell y entre a la carpeta:

```powershell
cd C:\Users\Katerin\Lab-peaje-final\sistema-peaje-ia
```

2. Verifique que no haya cambios pendientes ni archivos prohibidos:

```powershell
git status
```

```powershell
git ls-files | Select-String -Pattern '\.env$','\.pt$','\.onnx$','\.jks$','google-services','client_secret','\.apk$','\.sqlite$'
```

   - El primer comando debe decir `nothing to commit, working tree clean`.
   - El segundo **no debe imprimir nada** (solo `.env.example` está permitido y no coincide con el patrón `\.env$`).

3. En el navegador, entre a https://github.com/saraquenta/laboratorio-final
   - Si el repositorio **no existe**: GitHub → **New repository** → nombre `laboratorio-final` → **Public** → **NO** marque «Add a README» → **Create repository**.
   - Si **ya existe y tiene commits** (por ejemplo un README creado desde la web), ejecute antes:

```powershell
git pull origin main --allow-unrelated-histories --no-rebase
```

4. Suba todo:

```powershell
git push -u origin main
```

   Se abrirá una ventana del **Git Credential Manager**: elija **Sign in with your browser** e inicie sesión con la cuenta `saraquenta`.

5. Confirme que el repositorio es **público**: GitHub → repo → **Settings → General → Danger Zone → Change repository visibility → Public** (si ya dice *Public*, no haga nada).

**✅ Verificación**
- Abra https://github.com/saraquenta/laboratorio-final en una **ventana de incógnito**: debe verse sin iniciar sesión.
- Se ven las carpetas `entrenamiento/ inferencia/ web/ movil/ hardware/ docs/` y el `README.md` con el diagrama.
- `web/public/evidencias_iniciales/` contiene `bolivia_01.jpg` … `bolivia_19.jpg`.
- No existe ningún archivo `.env`, `.pt`, `.onnx` ni `.apk` en el repo.

**⚠️ Errores comunes**
- `rejected (fetch first)` → el remoto tiene commits: ejecute el `git pull … --allow-unrelated-histories` del punto 3 y vuelva a hacer `push`.
- `Permission denied (403)` → inició sesión con otra cuenta. Panel de control de Windows → **Administrador de credenciales → Credenciales de Windows** → elimine `git:https://github.com` y repita el `push`.

---

## Paso 2 — Datasets en Roboflow

1. Cree una cuenta en https://roboflow.com (puede usar Google) y un **workspace** (ej. `saraquenta-peaje`).
2. Obtenga la clave: **Settings (engranaje) → API Keys → Private API Key → Copy**. Guárdela en un bloc de notas: es `ROBOFLOW_API_KEY`. **Nunca** la pegue en el código ni en Git.

### 2.1 M2 · Segmentación de vehículos (auto / minibús / camión / bus / moto)

1. Vaya a https://universe.roboflow.com y busque, con el filtro **Instance Segmentation**: `vehicle segmentation`, `car bus truck segmentation`, `van segmentation`, `minibus`.
2. Elija proyectos con **polígonos** (no solo cajas), idealmente ≥ 1 000 imágenes, con clases tipo `car`, `bus`, `truck`, `van`/`minibus` (y `motorcycle` opcional). Lo ideal es combinar **uno general** (car/bus/truck) y **uno con van/minibus**.
3. En cada proyecto: **Fork Project** (queda en su workspace) o use el proyecto público directamente.
4. Entre a **Versions** (si no hay, **Generate → Create**), luego **Download Dataset → Format: YOLOv8 → Show download code**. Del código copie los tres valores:
   - `rf.workspace("XXXX")` → **workspace**
   - `.project("YYYY")` → **project**
   - `.version(N)` → **version**
5. Anótelos como `M2 → (workspace, project, version)`.

> El notebook 02 **remapea automáticamente** los nombres (`car→auto`, `van→minibus`, `truck→camion`, `motorcycle→moto`…). No hace falta renombrar clases en Roboflow.

### 2.2 M3 · Keypoints de llantas (5 puntos)

Los datasets públicos de keypoints de llantas casi nunca usan los 5 puntos del docente, por eso el flujo recomendado es **auto-etiquetado asistido + corrección en Roboflow**:

1. Reúna 150-300 fotos **laterales** de vehículos (autos, minibuses, buses, camiones de 2 a 6 ejes). Pueden salir del dataset de M2 (descárguelo en formato YOLOv8 como zip) o de Roboflow Universe buscando `truck side view`, `vehicle side view`.
2. En Colab, notebook **03**, ejecute la sección **B (auto-etiquetado)** poniendo `AUTOETIQUETAR = True` y `USAR_ROBOFLOW = False`: sube su `.zip` de fotos y descarga `dataset_llantas.zip`.
3. En Roboflow: **Create New Project → Project Type: Keypoint Detection** → nombre `llantas-keypoints` → clase `llanta`.
4. Defina el **esqueleto** con 5 puntos **en este orden exacto**: `centro`, `contacto`, `superior`, `izquierda`, `derecha` (conexiones centro→contacto, centro→superior, centro→izquierda, centro→derecha).
5. **Upload** → arrastre `dataset_llantas.zip` → **Save and Continue**. Revise imágenes y corrija puntos mal ubicados (**Annotate**).
6. **Generate → New Version**: Preprocessing *Resize 640×640 (Stretch)*; Augmentation **sin** flip horizontal (el notebook ya usa `flip_idx`). **Create**.
7. Copie `workspace`, `project` (`llantas-keypoints`) y `version` del código de descarga (formato **YOLOv8**).

### 2.3 M4 · Pasajeros

1. En Roboflow Universe busque: `car occupant`, `passenger detection`, `driver passenger`, `seatbelt detection`, `people in car`.
2. Sirve **Object Detection** (para medir el error de conteo) o **Instance Segmentation** (además permite *fine-tuning* del modelo de segmentación).
3. Copie `workspace`, `project`, `version` (formato YOLOv8).

**✅ Verificación**
- Tiene anotados: `ROBOFLOW_API_KEY` y tres tripletas (workspace, project, version) para M2, M3 y M4.
- En el proyecto de M3, la vista **Health Check / Annotate** muestra 5 puntos por llanta en el orden correcto.

**⚠️ Errores comunes**
- El proyecto de M2 tiene solo cajas (Object Detection) → no sirve para `yolo11s-seg`; elija uno de **Instance Segmentation**.
- Roboflow pide verificar el correo antes de descargar → hágalo desde su bandeja de entrada.

---

## Paso 3 — Entrenamiento y evaluación en Google Colab (GPU T4)

### 3.1 Preparación (una sola vez)

1. Abra https://colab.research.google.com → **Archivo → Abrir cuaderno → pestaña GitHub** → escriba `saraquenta/laboratorio-final` → Enter → aparecerán los notebooks de `entrenamiento/`.
2. En cada notebook: **Entorno de ejecución → Cambiar tipo de entorno de ejecución → T4 GPU → Guardar**.
3. Guarde la clave como secreto: panel izquierdo **🔑 Secretos → Añadir nuevo secreto** → Nombre `ROBOFLOW_API_KEY`, Valor = su clave → active **Acceso del cuaderno**.
4. **Archivo → Guardar una copia en Drive** (así sus cambios no se pierden).

### 3.2 Orden de ejecución

| Orden | Notebook | Qué editar antes de ejecutar | Duración en T4 |
|---|---|---|---|
| 1 | `01_m1_placas_bolivia_ocr.ipynb` | Nada (usa las 19 fotos del repo y su *ground truth*) | 10-15 min |
| 2 | `02_m2_segmentacion_vehiculos_yoloseg.ipynb` | Celda `DATASETS = [...]` con sus tripletas de M2 | 40-90 min |
| 3 | `03_m3_keypoints_llantas_yolopose.ipynb` | `RF_WORKSPACE, RF_PROJECT, RF_VERSION` de M3 | 30-60 min |
| 4 | `04_m4_segmentacion_pasajeros.ipynb` | `RF_WORKSPACE, RF_PROJECT, RF_VERSION` de M4 | 20-40 min |

En cada uno: **Entorno de ejecución → Ejecutar todas** (Ctrl+F9). Si Colab pide permiso para el secreto o para Drive, acepte.

> **Fotos bolivianas en el notebook 01:** ya están en el repositorio (`web/public/evidencias_iniciales`) y el notebook las clona automáticamente. Si quiere usar otras, ponga `USAR_FOTOS_PROPIAS = True` y súbalas en esa celda.

### 3.3 Guardar los pesos y obtener los enlaces de descarga directa

Los notebooks 02, 03 (y 04 si hizo *fine-tuning*) copian el peso a **Google Drive → `MyDrive/peaje_ia/modelos/`**:

1. En https://drive.google.com abra esa carpeta → clic derecho sobre `m2_vehiculos_seg.pt` → **Compartir → Acceso general: Cualquier persona con el enlace (Lector)** → **Copiar enlace**.
2. El enlace tiene la forma `https://drive.google.com/file/d/<ID>/view?usp=sharing`. Copie el `<ID>` y arme la **URL directa**:

```
https://drive.usercontent.google.com/download?id=<ID>&export=download&confirm=t
```

3. Repita para `m3_llantas_pose.pt` (y `m4_pasajeros_seg.pt` si existe). Estas URLs serán `M2_URL`, `M3_URL` (y `M4_URL`) en RunPod.

> Alternativa estable: celda opcional de **Hugging Face** (`SUBIR_HF = True` + secreto `HF_TOKEN`) que imprime `https://huggingface.co/<usuario>/peaje-ia-modelos/resolve/main/m2_vehiculos_seg.pt`.

### 3.4 Evidencias para la carpeta de Drive

Al final de cada notebook se descarga un `.zip`:

| Notebook | Archivo | Contenido clave |
|---|---|---|
| 01 | `m1_resultados.zip` | `m1_tabla_precision_tiempos.csv` (precisión exacta, similitud, % formato Bolivia y ms por lector), detalle por imagen, gráfico y galería |
| 02 | `m2_resultados.zip` | `m2_metricas.csv` (mAP50 / mAP50-95 box y mask), matriz de confusión, curvas |
| 03 | `m3_resultados.zip` | `m3_metricas.csv` (mAP50 pose, **MAE de ejes**), curvas |
| 04 | `m4_resultados.zip` | `m4_metricas.csv` (MAE de conteo), `m4_privacidad.png` |

Tome además **capturas** de las tablas de métricas y de la matriz de confusión.

**✅ Verificación**
- Al abrir cada URL directa en una ventana de incógnito, el navegador **descarga** el `.pt` (no muestra una página de Drive).
- Tiene los 4 zips de resultados.

**⚠️ Errores comunes**
- `ROBOFLOW_API_KEY` vacío → no activó **Acceso del cuaderno** en el secreto.
- `CUDA out of memory` → en la celda de entrenamiento cambie `batch=16` por `batch=8`.
- Colab se desconecta a mitad de un entrenamiento largo → baje `EPOCAS` (ej. 40) y vuelva a ejecutar; los pesos parciales quedan en `/content/runs/.../weights/last.pt`.
- Instancias de una clase = 0 en el notebook 02 → ese dataset usa otro nombre; agréguelo al diccionario `NORMALIZAR` (en minúsculas).

---

## Paso 4 — Servidor GPU en RunPod + entornos (venv / conda / mamba) + Ollama

### 4.1 Crear el token de la API

En PowerShell genere un token aleatorio y guárdelo (será `API_TOKEN` en RunPod **e** `INFERENCE_TOKEN` en Render):

```powershell
-join ((48..57) + (65..90) + (97..122) | Get-Random -Count 40 | ForEach-Object { [char]$_ })
```

### 4.2 Crear el Pod

1. https://www.runpod.io → cree cuenta → **Billing** → cargue crédito (mínimo USD 10).
2. **Pods → Deploy**:
   - **GPU:** RTX A4000 (16 GB) o RTX 4090 / RTX A5000 (24 GB). Evite GPUs de < 16 GB (Ollama + YOLO no caben).
   - **Template:** `RunPod Pytorch 2.4.0` (`runpod/pytorch:2.4.0-py3.11-cuda12.4.1-devel-ubuntu22.04`). Debe ser **py3.11**.
   - **Edit Template:**
     - Container Disk: **30 GB** · Volume Disk: **60 GB** (montado en `/workspace`).
     - **Expose HTTP Ports:** `8888,8000`
     - **Environment Variables:** `API_TOKEN` = su token · `M2_URL` / `M3_URL` / `M4_URL` = URLs directas del paso 3 · `OLLAMA_MODEL` = `qwen2.5:7b`.
   - Tipo de instancia: **On-Demand** (no *Spot*: se puede interrumpir en plena demostración).
3. **Deploy On-Demand** y espere a que el Pod diga **Running**.

### 4.3 Instalar todo

1. En el Pod: **Connect → Start Web Terminal → Connect to Web Terminal** (o *Jupyter Lab → Terminal*).
2. Ejecute:

```bash
cd /workspace
git clone https://github.com/saraquenta/laboratorio-final.git
cd /workspace/laboratorio-final/inferencia
mkdir -p /workspace/logs
bash setup_runpod.sh 2>&1 | tee /workspace/logs/setup.log
```

`setup_runpod.sh` hace, en orden: paquetes del sistema → **Miniforge (conda + mamba)** → **venv `peaje-venv`** (`requirements-venv.txt`) → **conda `placas-conda`** (Tesseract) → **mamba `placas-mamba`** (EasyOCR) → modelos ONNX con **verificación SHA-256** + pesos propios desde `M2_URL/M3_URL/M4_URL` + `yolo11s-seg.pt` / `yoloe-11l-seg.pt` → **Ollama + `qwen2.5:7b`** → **`diagnostico_entorno.py` en los 3 entornos** → **Uvicorn en `0.0.0.0:8000`**. La primera vez tarda 15-30 min.

3. Al final verá:

```
 INFERENCE_URL   = https://<POD_ID>-8000.proxy.runpod.net
 INFERENCE_TOKEN = <su token>
```

Cópielos: van al panel web (paso 6).

### 4.4 Verificaciones en el Pod

```bash
# Los 3 entornos del bono +5
/workspace/miniforge3/bin/conda env list
ls -l /workspace/evidencias
cat /workspace/evidencias/diagnostico_entorno_*.txt

# Ollama con el modelo descargado
ollama list
curl -s http://127.0.0.1:11434/api/tags | head -c 300; echo

# API local
curl -s http://127.0.0.1:8000/health | head -c 800; echo
```

Descargue la evidencia del bono de entornos: **Jupyter Lab** (puerto 8888) → navegue a `/workspace/evidencias/` → clic derecho sobre cada `diagnostico_entorno_*.txt` y `.json` → **Download**. También es útil `/workspace/logs/setup.log`.

> También puede ejecutar el notebook `inferencia/servidor_inferencia_runpod.ipynb` en Jupyter Lab: hace lo mismo celda por celda y prueba las 5 rutas con una foto boliviana.

### 4.5 Verificación desde su navegador

Abra `https://<POD_ID>-8000.proxy.runpod.net/health`.

**✅ Verificación**
- `"estado": "ok"` y `"plataforma": "runpod"`.
- `"modelos_cargados"`: `m1` = `yolov9-t-onnx+fast-plate-ocr`; `m2`/`m3` = `propio` (o `fallback_yoloe…` si aún no subió pesos); `m4` = `fallback_yolo11s_seg_coco` o `propio`.
- `"ollama_disponible": true`, `"ollama_modelo": "qwen2.5:7b"`, `"ollama_modelo_descargado": true`.
- `"versiones"`: `cuda_disponible: true` y el nombre de la GPU.
- `modelos.m1.entornos_ocr`: `venv`, `conda` y `mamba` con `"existe": true`.
- `/workspace/evidencias` tiene 3 `.txt` + 3 `.json`.

**⚠️ Errores comunes**
- **502 / 404 en la URL pública** → el puerto 8000 no está en *Expose HTTP Ports* (Pod → ⋮ → Edit Pod) o Uvicorn no arrancó: `tail -n 80 /workspace/logs/inferencia.log`.
- `m2: fallback…` aunque puso `M2_URL` → la URL no es de descarga directa (bajó una página HTML). Revise con `ls -lh /workspace/laboratorio-final/inferencia/modelos/` (debe pesar ~20 MB) y vuelva a ejecutar `python descargar_modelos.py` con el venv: `/workspace/entornos/peaje-venv/bin/python descargar_modelos.py`, luego `bash iniciar_servidor.sh`.
- `ollama_disponible: false` → `bash iniciar_ollama.sh` y revise `/workspace/logs/ollama.log`.
- `SHA-256 no coincide` → descarga corrupta: borre `modelos/*.onnx` y repita `descargar_modelos.py`.

### 4.6 Después de reiniciar o detener el Pod

`/workspace` se conserva, pero los procesos no. En la terminal del Pod:

```bash
cd /workspace/laboratorio-final/inferencia && git pull && bash iniciar_servidor.sh
```

(Reinstala Ollama si hace falta, lo levanta y arranca Uvicorn.) El `POD_ID` **no cambia** al detener/reanudar; **sí cambia** si crea un Pod nuevo → actualice `INFERENCE_URL` en el panel web (paso 6.6).

### 4.7 Plan B: Google Colab (si RunPod falla)

1. Abra `inferencia/servidor_inferencia_colab.ipynb` en Colab (GPU T4) → **Ejecutar todas**.
2. Copie `INFERENCE_URL` (`https://xxxx.trycloudflare.com`) e `INFERENCE_TOKEN` impresos.
3. Panel web → **Estado del sistema** → pegue ambos → **Guardar y aplicar** (sin redeploy).
4. Deje corriendo la última celda (*keep-alive*) durante la demostración. La URL cambia en cada ejecución.

---

## Paso 5 — Pusher (tiempo real)

1. https://pusher.com → **Sign up** (gratis) → **Channels → Create app**:
   - Name: `peaje-ia` · Cluster: **`sa1` (São Paulo)** · Frontend: *Vanilla JS* · Backend: *Laravel*.
2. Pestaña **App Keys**: copie `app_id`, `key`, `secret`, `cluster`.
3. (Opcional) **App Settings**: deje *Enable client events* desactivado (no se usa).

| Variable en Render | Valor de Pusher |
|---|---|
| `PUSHER_APP_ID` | `app_id` |
| `PUSHER_APP_KEY` | `key` |
| `PUSHER_APP_SECRET` | `secret` |
| `PUSHER_APP_CLUSTER` | `sa1` |

**✅ Verificación:** después del paso 6, en el panel web el indicador del menú lateral dice **«Pusher: en vivo»** y en Pusher → **Debug Console** aparecen eventos `paso.registrado` al procesar una imagen.

---

## Paso 6 — Despliegue de la web y la base de datos en Render

> Google OAuth necesita la URL de Render y Render necesita las claves de Google. Por eso primero se despliega **sin** Google (paso 6) y luego se completan las variables (paso 7).

### 6.1 Crear todo con el Blueprint (recomendado)

1. https://dashboard.render.com → **Sign in with GitHub** (cuenta `saraquenta`) → autorice el acceso al repo `laboratorio-final`.
2. **New + → Blueprint** → elija `saraquenta/laboratorio-final` → Render detecta `render.yaml` y muestra **peaje-db** (PostgreSQL free) y **peaje-ia-web** (Web Service Docker free).
3. **Blueprint Name:** `peaje-ia`. Complete las variables que pide (las demás ya vienen en `render.yaml`):

| Variable | Valor ahora | Valor final |
|---|---|---|
| `APP_URL` | `https://peaje-ia-web.onrender.com` | La URL real que asigne Render (6.2) |
| `ADMIN_EMAIL` | `saraquenta2@gmail.com` | igual |
| `GOOGLE_CLIENT_ID` | (vacío) | Paso 7 |
| `GOOGLE_CLIENT_SECRET` | (vacío) | Paso 7 |
| `GOOGLE_REDIRECT_URI` | `https://peaje-ia-web.onrender.com/auth/google/callback` | `<APP_URL>/auth/google/callback` |
| `GOOGLE_ANDROID_CLIENT_IDS` | (vacío) | Paso 7 (opcional) |
| `PUSHER_APP_ID` / `PUSHER_APP_KEY` / `PUSHER_APP_SECRET` | Paso 5 | igual |
| `INFERENCE_URL` | `https://<POD_ID>-8000.proxy.runpod.net` | igual |
| `INFERENCE_TOKEN` | su token del paso 4.1 | igual |

4. **Apply**. Render crea la base y empieza el primer *build* (8-12 min: compila PHP, Composer y Vite).

### 6.2 Fijar la URL definitiva

1. Render → **peaje-ia-web**: arriba aparece la URL (`https://peaje-ia-web.onrender.com` o con sufijo, ej. `https://peaje-ia-web-x1y2.onrender.com`).
2. Si difiere, **Environment** → edite `APP_URL` y `GOOGLE_REDIRECT_URI` → **Save, rebuild and deploy**.

### 6.3 Tabla completa de variables del Web Service

Ya las define `render.yaml`; revíselas en **peaje-ia-web → Environment**:

| Variable | Valor |
|---|---|
| `APP_NAME` | `Control de Peaje IA` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | generada por Render (el contenedor la convierte a `base64:` de 32 bytes). Alternativa: `php artisan key:generate --show` en `web/` y pegar `base64:…` |
| `APP_URL` | `https://<app>.onrender.com` |
| `FORCE_HTTPS` | `true` |
| `APP_LOCALE` / `APP_TIMEZONE` | `es` / `America/La_Paz` |
| `LOG_CHANNEL` | `stderr` |
| `DB_CONNECTION` | `pgsql` |
| `DB_URL` | *from database* `peaje-db` → `connectionString` (equivale a `DATABASE_URL`, la **Internal Database URL**) |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `database` / `database` / `sync` |
| `ADMIN_EMAIL` | `saraquenta2@gmail.com` |
| `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` / `GOOGLE_REDIRECT_URI` / `GOOGLE_ANDROID_CLIENT_IDS` | Paso 7 |
| `BROADCAST_CONNECTION` | `pusher` |
| `PUSHER_APP_ID` / `PUSHER_APP_KEY` / `PUSHER_APP_SECRET` / `PUSHER_APP_CLUSTER` | Paso 5 (`sa1`) |
| `INFERENCE_URL` / `INFERENCE_TOKEN` / `OLLAMA_MODEL` | RunPod / token / `qwen2.5:7b` |

### 6.4 (Alternativa manual sin Blueprint)

1. **New + → PostgreSQL**: Name `peaje-db`, Database `peaje`, User `peaje`, Plan **Free** → Create. Copie la **Internal Database URL**.
2. **New + → Web Service** → repo `laboratorio-final` → Language **Docker** → **Dockerfile Path** `./web/Dockerfile` → **Docker Build Context Directory** `./web` → Plan Free → **Health Check Path** `/up`.
3. Cargue todas las variables de la tabla 6.3 (en `DB_URL` pegue la Internal Database URL) → **Create Web Service**.

### 6.5 Revisar los logs del despliegue

**peaje-ia-web → Logs**. Debe ver, en orden:

```
== Esperando la base de datos y ejecutando migraciones ==
  ... create_users_table ... DONE
  ... create_peaje_tables ... DONE
== Seeder idempotente (docente administrador, casetas, tarifas, 19 placas bolivianas) ==
  Database\Seeders\UsuarioSeeder ... DONE
  Database\Seeders\VehiculoBoliviaSeeder ... DONE
== Cachés de configuración, rutas y vistas ==
Usuarios en lista blanca: [{"email":"doc.alvaro.pinto.ma@unifranz.edu.bo","rol":"administrador","activo":true},{"email":"saraquenta2@gmail.com","rol":"administrador","activo":true}]
== Iniciando Apache en el puerto 10000 ==
==> Your service is live 🎉
```

**✅ Verificación**
- `https://<app>.onrender.com/up` muestra *Application up*.
- `https://<app>.onrender.com/login` muestra el botón «Iniciar sesión con Google» (avisará «Falta configurar GOOGLE_CLIENT_ID» hasta el paso 7).
- La línea **«Usuarios en lista blanca»** del log contiene `doc.alvaro.pinto.ma@unifranz.edu.bo` con `"rol":"administrador","activo":true`. **Esto es lo que se debe comprobar antes de la clase.**

### 6.6 Cambiar la URL de inferencia sin redeploy

Con sesión de administrador: **Estado del sistema** → `INFERENCE_URL` / `INFERENCE_TOKEN` / `OLLAMA_MODEL` → **Guardar y aplicar**. La tarjeta superior consulta `/health` en vivo (GPU, modelos, Ollama, entornos OCR).

**⚠️ Errores comunes**
- **Build falla en `npm run build`** → revise que `web/package-lock.json` esté en el repo (`git ls-files web/package-lock.json`).
- **`could not translate host name` / migraciones reintentando** → `DB_URL` no apunta a la *Internal* URL o la base está en otra región: cree ambos en la misma región.
- **`No application encryption key`** → `APP_KEY` vacía: use *Generate* en Render o pegue la de `php artisan key:generate --show`.
- **Página sin estilos / URLs `http://`** → `FORCE_HTTPS=true` y `APP_URL` con `https://`.
- **Primer acceso tarda ~50 s** → el plan gratuito suspende el servicio tras 15 min sin tráfico. Abra la web unos minutos **antes** de la clase y de grabar.
- La base **free de Render expira** pasados 30 días (Render avisa por correo): créela cerca de la fecha de entrega.

---

## Paso 7 — Google Cloud Console (OAuth 2.0 Web + Android)

### 7.1 Proyecto y pantalla de consentimiento

1. https://console.cloud.google.com → selector de proyectos → **Proyecto nuevo** → `peaje-ia` → Crear → selecciónelo.
2. Menú → **APIs y servicios → Pantalla de consentimiento de OAuth** (o **Google Auth Platform → Branding**) → **Comenzar**:
   - Nombre de la app: `Control de Peaje IA` · Correo de asistencia: `saraquenta2@gmail.com`.
   - Público (*Audience*): **Externo**.
   - Información de contacto: su correo → acepte la política → **Crear**.
3. **Público (*Audience*) → Publicar app → Confirmar** (pasa a *En producción*; con los permisos básicos `email`/`profile` no requiere verificación). Si prefiere dejarla *En prueba*, agregue en **Usuarios de prueba**: `saraquenta2@gmail.com`, `doc.alvaro.pinto.ma@unifranz.edu.bo` y la cuenta no autorizada que usará para demostrar el 403.

### 7.2 Client ID **Web** (para la web y para el ID token de la app)

1. **Clientes (*Credentials*) → Crear cliente (*+ Create credentials → OAuth client ID*)** → Tipo: **Aplicación web** → Nombre `Peaje Web`.
2. **Orígenes autorizados de JavaScript:** `https://<app>.onrender.com`
3. **URI de redirección autorizados:** `https://<app>.onrender.com/auth/google/callback` (exacta, con `https`, sin barra final). Opcional para pruebas locales: `http://127.0.0.1:8000/auth/google/callback`.
4. **Crear** → copie **ID de cliente** (`xxxx.apps.googleusercontent.com`) y **Secreto del cliente**.
5. Render → **peaje-ia-web → Environment**: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI=https://<app>.onrender.com/auth/google/callback` → **Save, rebuild and deploy**.

### 7.3 Client ID **Android** (SHA-1 del keystore)

La app se firma con el keystore de depuración de Flutter (`%USERPROFILE%\.android\debug.keystore`). Obtenga su SHA-1 en PowerShell:

```powershell
& "C:\Program Files\Eclipse Adoptium\jdk-17.0.21.10002-hotspot\bin\keytool.exe" -list -v -keystore "$env:USERPROFILE\.android\debug.keystore" -alias androiddebugkey -storepass android -keypass android
```

(Si cambia de JDK, la ruta de `keytool.exe` está en `flutter doctor -v` → *Java binary at*.) Copie la línea **`SHA1:`**.

1. **Crear cliente** → Tipo: **Android** → Nombre `Peaje Android`.
2. **Nombre del paquete:** `bo.unifranz.peaje.peaje_movil`
3. **Huella digital del certificado SHA-1:** la del comando anterior → **Crear**.
4. (Opcional) Copie su ID de cliente Android en `GOOGLE_ANDROID_CLIENT_IDS` de Render.

> **`google-services.json` no es necesario**: `google_sign_in` 7 usa *Credential Manager* con el **Client ID web** (`GOOGLE_SERVER_CLIENT_ID`) y valida la app por paquete + SHA-1. Si de todas formas lo genera con Firebase, colóquelo en `movil/android/app/google-services.json`: está en `.gitignore` y **no se sube**.

**✅ Verificación**
- En `https://<app>.onrender.com/login` → «Iniciar sesión con Google» con `saraquenta2@gmail.com` → entra al **Panel General**.
- Con una cuenta **no** registrada → página roja **«Acceso denegado: cuenta no autorizada»** (HTTP 403).
- El menú lateral muestra «Usuarios (lista blanca)» (solo administradores).

**⚠️ Errores comunes**
- `Error 400: redirect_uri_mismatch` → la URI en Google no coincide **carácter por carácter** con `GOOGLE_REDIRECT_URI` (revise `https`, dominio y que no haya `/` final).
- `Error 403: access_denied` (app en prueba) → agregue la cuenta en **Usuarios de prueba** o publique la app.
- Tras el login vuelve al login → `APP_URL`/`FORCE_HTTPS` incorrectos (cookies de sesión en `http`): corrija y redeploy.

---

## Paso 8 — Compilación e instalación de la app móvil (`.apk`)

1. En PowerShell:

```powershell
cd C:\Users\Katerin\Lab-peaje-final\sistema-peaje-ia\movil
```

```powershell
flutter pub get
```

```powershell
flutter build apk --release --dart-define=API_BASE_URL=https://<app>.onrender.com --dart-define=GOOGLE_SERVER_CLIENT_ID=<ID_CLIENTE_WEB>.apps.googleusercontent.com
```

   El APK queda en `movil\build\app\outputs\flutter-apk\app-release.apk` (~50 MB).

2. Instalación en el celular Android (cualquiera de las dos):
   - **Cable USB:** active *Opciones de desarrollador → Depuración USB* y ejecute:

```powershell
& "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe" install -r build\app\outputs\flutter-apk\app-release.apk
```

   - **Sin cable:** copie el `.apk` al celular (Drive/WhatsApp/USB), ábralo y permita **Instalar apps desconocidas** para esa aplicación.

3. Pruebas en el celular:
   - Abra **Peaje IA** → **Ajustes rápidos** → debe mostrar su URL de Render → **Probar conexión** → ✅.
   - **Login con cuenta autorizada** → entra a **Modo Caseta** → elija caseta → **Iniciar envío continuo** apuntando a un vehículo (o a una foto/video de un vehículo en el monitor). Debe ver placa, categoría, ejes, pasajeros, Bs y estado; en la web el feed se actualiza solo.
   - **Captura** → registra un paso manual.
   - **Modo Consulta** → «¿pasó la 5705KUE?» y una foto de placa.
   - **Cerrar sesión** → login con una cuenta **no autorizada** → banner rojo **«Acceso denegado: cuenta no autorizada»**.
4. Copie `app-release.apk` a la carpeta de Google Drive (paso 10).

**✅ Verificación:** los 5 puntos del punto 3 funcionan y cada paso enviado desde el celular aparece en **Historial de pasos** con origen `movil`.

**⚠️ Errores comunes**
- **«No credentials available» / el selector de Google se cierra** → el SHA-1 o el paquete del cliente Android no coinciden, o compiló **sin** `GOOGLE_SERVER_CLIENT_ID`. Revise 7.3 y recompile.
- **«Google no devolvió un ID token»** → `GOOGLE_SERVER_CLIENT_ID` debe ser el ID **web**, no el Android.
- **401 «Token de Google no emitido para esta aplicación»** → `GOOGLE_CLIENT_ID` de Render distinto del ID web usado al compilar.
- **Timeout en el primer intento** → Render estaba dormido; espere 1 minuto y repita.
- **`503` en Modo Caseta** → el Pod de RunPod está apagado o `INFERENCE_URL` desactualizada (Estado del sistema).

---

## Paso 9 — Circuito y carga del Arduino Uno

### 9.1 Materiales

Arduino Uno R3 + cable USB A-B · LED azul, verde y rojo (5 mm) · 3 resistencias 220 Ω · 1 buzzer (pasivo preferible) · protoboard · 6 cables macho-macho.

### 9.2 Armado

Siga `hardware/arduino_uno_alerta_peaje/DIAGRAMA_CONEXION.md`:

| Pin | Conexión |
|---|---|
| D8 | 220 Ω → LED **azul** (pata larga); pata corta → GND |
| D9 | 220 Ω → LED **verde**; pata corta → GND |
| D10 | 220 Ω → LED **rojo**; pata corta → GND |
| D11 | Buzzer (+); buzzer (−) → GND |
| GND | Riel negativo de la protoboard |

### 9.3 Cargar el firmware

1. Instale **Arduino IDE 2** (https://www.arduino.cc/en/software) y conecte el Uno por USB.
2. **Archivo → Abrir** → `C:\Users\Katerin\Lab-peaje-final\sistema-peaje-ia\hardware\arduino_uno_alerta_peaje\arduino_uno_alerta_peaje.ino`.
3. **Herramientas → Placa → Arduino AVR Boards → Arduino Uno** · **Herramientas → Puerto →** `COMx (Arduino Uno)` (clones: instale el driver **CH340** si no aparece).
4. **Subir** (→). Al terminar los LEDs hacen azul → verde → rojo y suena un beep (autoprueba).
5. Prueba local: **Monitor serie** a **9600** baudios, *Sin ajuste de línea* → envíe `B`, `G`, `R`, `I` → debe responder `ACK:B`, etc.
6. **Cierre el Monitor serie** (si queda abierto, el navegador no podrá usar el puerto).

### 9.4 Conectar con la web en Render

1. En la PC del operador abra **Google Chrome o Microsoft Edge** (Firefox/Safari no soportan Web Serial) → `https://<app>.onrender.com/panel`.
2. Botón **«Conectar Arduino Uno (USB)»** → elija el puerto `Arduino Uno (COMx)` / `USB-SERIAL CH340` → **Conectar**.
3. El estado cambia a **«Arduino Uno conectado»**. Pruebe los botones **B · G · R · I** de la tarjeta *Dispositivo de alertas*: el LED físico y el LED espejo de la web deben coincidir y verá `ACK:<cmd>`.
4. Prueba real: en **Probador del pipeline**, procese `bolivia_01.jpg` (registrada con saldo → **verde**) y `bolivia_11.jpg` (no registrada → **rojo** + 3 beeps). Durante la inferencia parpadea el **azul**.
5. Con el panel abierto, envíe un frame desde la **app móvil**: el Arduino también reacciona (evento Pusher → Web Serial).

**✅ Verificación:** B/G/R/I responden con `ACK`, y los pasos registrados desde web y móvil encienden verde/rojo.

**⚠️ Errores comunes**
- El botón no muestra puertos → use Chrome/Edge de escritorio, en `https` (Render) y cierre el Monitor serie del IDE.
- `Failed to open serial port` → otro programa usa el COM (IDE, Cura, etc.).
- Los LEDs encienden al revés → LED invertido (pata larga = ánodo hacia la resistencia/pin).

---

## Paso 10 — Verificación end-to-end, carpeta de Google Drive y guion del video

### 10.1 Checklist final (marque todo)

**Nube, cero `localhost`**
- [ ] La web se abre en `https://<app>.onrender.com` desde el **celular con datos móviles** (no Wi-Fi de casa).
- [ ] **Estado del sistema**: `INFERENCE_URL` = `https://<POD_ID>-8000.proxy.runpod.net` (o `trycloudflare.com`), `/health` en verde, Ollama disponible, Pusher activo, Google configurado.
- [ ] La app fue compilada con `API_BASE_URL=https://…onrender.com` (Ajustes rápidos lo muestra).
- [ ] Ningún componente apunta a `127.0.0.1`, `localhost` ni IPs `192.168.x.x`.

**Las 5 pestañas**
- [ ] **General:** contadores, feed en vivo, probador del pipeline registra un paso y dispara Pusher + Arduino.
- [ ] **M1:** foto boliviana → placa, recorte, formato Bolivia, botón «Buscar en vehículos»; lector **Comparativa** muestra venv/conda/mamba.
- [ ] **M2:** máscara, categoría, % de área y tarifa base.
- [ ] **M3:** keypoints, vista (`lateral` / `3/4` / `frontal/posterior`), ejes y tarifa calculada (use una foto lateral de camión).
- [ ] **M4:** conteo de pasajeros con personas difuminadas e indicador de privacidad.

**Chatbot guía**
- [ ] «llévame a M1» → redirige solo a la pestaña M1.
- [ ] «¿pasó la 5705KUE?» → Estado 1 con tarjetas de referencia clickeables.
- [ ] «¿y la 5710ZXL?» → Estado 2 · «busca 503XKE» → Estado 3 (evasión) · «5751PDE» → Estado 4.
- [ ] «¿pasó la 57O5KUE?» → «¿Quisiste decir **5705KUE**?» (corrección OCR).
- [ ] «dame una receta de salteñas» → rechazo firme de tema fuera del dominio.
- [ ] Una pregunta general («¿qué es un eje?») muestra *LLM open-source (Ollama · RunPod)*.

**Seguridad y roles**
- [ ] Cuenta no autorizada → 403 «Acceso denegado» en web **y** móvil.
- [ ] `doc.alvaro.pinto.ma@unifranz.edu.bo` aparece en **Usuarios (lista blanca)** como administrador activo.

**Exportar la BD**
- [ ] Panel → **Estado del sistema → Exportar base de datos → Descargar JSON** y **Descargar SQL** (equivale a `php artisan peaje:exportar-bd`). Localmente también puede ejecutar `php artisan peaje:exportar-bd` (genera `web/storage/app/exports/peaje_bd_<fecha>.json/.sql`).

### 10.2 Inventario de la carpeta de Google Drive

```
Laboratorio_Final_Peaje_<Apellido>/
├── 00_LEEME.txt                       → URL de la web (Render), URL del repo GitHub, correo admin, cómo probar
├── 01_video_demostracion.mp4          → 8-12 min (guion 10.3)
├── 02_app_movil/
│   └── peaje_ia_app-release.apk
├── 03_base_de_datos/
│   ├── peaje_bd_<fecha>.json
│   └── peaje_bd_<fecha>.sql
├── 04_modelos_y_metricas/
│   ├── m1_resultados.zip  (tabla precisión/tiempos OCR: fast-plate-ocr vs EasyOCR vs Tesseract)
│   ├── m2_resultados.zip  (mAP50, mAP50-95 box/mask, matriz de confusión)
│   ├── m3_resultados.zip  (mAP50 pose, MAE de ejes)
│   ├── m4_resultados.zip  (MAE conteo, demo de privacidad)
│   └── enlaces_pesos.txt  (URLs directas de m2/m3/m4 .pt)
├── 05_entornos_bono/
│   ├── diagnostico_entorno_venv_peaje-venv.txt/.json
│   ├── diagnostico_entorno_conda_placas-conda.txt/.json
│   ├── diagnostico_entorno_mamba_placas-mamba.txt/.json
│   └── setup.log
├── 06_datasets/
│   └── datasets_roboflow.txt  (enlaces Universe + workspace/project/version de M2, M3, M4) + fotos bolivianas
├── 07_capturas/                       → login, 403, 5 pestañas, /health RunPod, Pusher Debug Console, Render logs, Arduino
└── 08_hardware/
    ├── foto_circuito_arduino.jpg
    └── DIAGRAMA_CONEXION.md
```

### 10.3 Guion del video (8-12 min)

Antes de grabar: Pod de RunPod encendido (`/health` en verde), web de Render despierta (ábrala 5 min antes), Arduino conectado, celular con la app instalada y sesión cerrada.

| Minuto | Escena | Qué mostrar y decir |
|---|---|---|
| 0:00-0:40 | Presentación | Nombre, materia, objetivo del sistema y diagrama de `docs/arquitectura.md` (Roboflow → Colab → RunPod → Render → Pusher → App/Arduino). |
| 0:40-1:30 | Repositorio | GitHub público: estructura, `README`, `.gitignore` (sin secretos ni pesos), `render.yaml`. |
| 1:30-2:30 | Login y roles | Web en Render (https): login con Google autorizado ✅; luego cuenta no autorizada → **403 Acceso denegado**; lista blanca con el docente como administrador. |
| 2:30-3:30 | **RunPod (+5)** | Dashboard del Pod (GPU, puerto 8000) → abrir `https://<POD_ID>-8000.proxy.runpod.net/health`: modelos propios, Ollama `qwen2.5:7b`, CUDA. Panel **Estado** con health en vivo y edición de `INFERENCE_URL`. |
| 3:30-4:15 | **Entornos (+5)** | Terminal del Pod: `conda env list` (placas-conda, placas-mamba), `cat /workspace/evidencias/diagnostico_entorno_*.txt`; pestaña **M1 → Comparativa**: los 3 lectores corriendo en venv/conda/mamba. |
| 4:15-5:45 | Pestañas M1-M4 | M1 con 2-3 fotos bolivianas (placa + formato Bolivia + búsqueda en BD); M2 máscara y categoría (minibús); M3 camión lateral: keypoints, ejes, tarifa; **M4 (+5)**: pasajeros con difuminado y privacidad. |
| 5:45-7:15 | **General + Arduino (+5)** | Conectar Arduino Uno por Web Serial; probador del pipeline: `bolivia_01` → verde + beep; `bolivia_11` → rojo + 3 beeps + alerta; contadores y feed en vivo (Pusher). |
| 7:15-8:45 | App móvil | Login Google (y 403 con otra cuenta); **Modo Caseta** en video (2-5 fps) apuntando a vehículos reales o a un video de camiones en el monitor → paso registrado en vivo en la web y LED en el Arduino; **Modo Consulta** con foto de placa. |
| 8:45-10:15 | Chatbot guía | «llévame a M3» (navega solo), «¿pasó la 57O5KUE?» → «¿Quisiste decir 5705KUE?» con referencias clickeables, «busca 503XKE» → evasión, «5751PDE» → no existe, «receta de salteñas» → rechazo; pregunta general respondida por Ollama. |
| 10:15-11:00 | Datos y cierre | Historial con modal de evidencia, alertas «Marcar atendida», exportación JSON/SQL; métricas de Colab (tabla OCR, mAP, MAE); resumen de los 4 bonos (+20). |

**Consejos de grabación:** OBS Studio o la Xbox Game Bar (Win+G); celular con *scrcpy* o grabación de pantalla de Android; micrófono cerca; resolución 1080p.

---

### Apéndice A · Comandos útiles

```bash
# RunPod: reiniciar todo tras un reinicio del Pod
cd /workspace/laboratorio-final/inferencia && git pull && bash iniciar_servidor.sh
# Ver logs en vivo
tail -f /workspace/logs/inferencia.log
# Probar inferencia desde el Pod con una foto boliviana
curl -s -H "X-API-Token: ${API_TOKEN:-$(cat /workspace/api_token.txt)}" -F imagen=@/workspace/laboratorio-final/web/public/evidencias_iniciales/bolivia_02.jpg http://127.0.0.1:8000/inferir/m1 | head -c 600
```

```powershell
# Web local (opcional, para desarrollo)
cd C:\Users\Katerin\Lab-peaje-final\sistema-peaje-ia\web
php artisan test
php artisan peaje:exportar-bd
```

### Apéndice B · Costos y apagado

- **RunPod** cobra por hora mientras el Pod esté *Running*: deténgalo (**Stop**) después de grabar y vuelva a iniciarlo el día de la clase (paso 4.6). **Terminate** borra el Pod (el volumen se pierde si no es *Network Volume*).
- **Render**, **Pusher**, **Roboflow**, **Colab** y **Google Cloud** se usan en sus planes gratuitos.
