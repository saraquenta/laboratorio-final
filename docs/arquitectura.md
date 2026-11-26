# Arquitectura · Sistema Inteligente de Control de Peaje

Todo corre en la nube: **nada depende de la PC local** (salvo el Arduino Uno, que se enchufa por USB al navegador del operador y lo controla la propia página web HTTPS mediante Web Serial API).

## Diagrama general

```mermaid
flowchart LR
    subgraph DATOS["Datos y entrenamiento"]
        RF[("Roboflow Universe<br/>datasets M2 / M3 / M4")]
        FOTOS[["19 fotos reales de<br/>placas bolivianas"]]
        COLAB["Google Colab · GPU T4<br/>01 OCR · 02 YOLO11s-seg<br/>03 YOLO11s-pose · 04 pasajeros"]
        PESOS[("Pesos .pt<br/>Google Drive / Hugging Face")]
        RF --> COLAB
        FOTOS --> COLAB
        COLAB --> PESOS
    end

    subgraph RUNPOD["RunPod · Pod GPU (puerto HTTP 8000)"]
        direction TB
        API["FastAPI + Uvicorn (venv peaje-venv)<br/>/health · /inferir · /inferir/m1..m4 · /llm/chat<br/>X-API-Token · threading.Lock"]
        M1["M1 YOLOv9-t ONNX<br/>+ fast-plate-ocr"]
        M2["M2 YOLO11s-seg propio<br/>(fallback YOLOE-11l-seg)"]
        M3["M3 YOLO11s-pose 5 kps<br/>(fallback YOLOE zero-shot)"]
        M4["M4 YOLO11s-seg person<br/>privacidad: difuminado"]
        CONDA["conda: placas-conda<br/>Tesseract"]
        MAMBA["mamba: placas-mamba<br/>EasyOCR"]
        OLLAMA["Ollama 127.0.0.1:11434<br/>qwen2.5:7b"]
        API --> M1 & M2 & M3 & M4
        API -. subproceso .-> CONDA
        API -. subproceso .-> MAMBA
        API --> OLLAMA
    end
    PESOS -- "M2_URL / M3_URL<br/>setup_runpod.sh" --> RUNPOD
    COLABSRV["Plan B: Colab<br/>servidor_inferencia_colab.ipynb<br/>+ túnel cloudflared"] -. mismo app.py .- API

    subgraph RENDER["Render (HTTPS)"]
        WEB["Laravel 12 · Docker (PHP 8.4 + Apache)<br/>Panel Blade: General · M1 · M2 · M3 · M4<br/>CRUDs · Historial · Alertas · Estado<br/>AgentePeajeService · API REST /api/v1 (Sanctum)"]
        PG[("PostgreSQL<br/>usuarios · vehiculos · casetas · tarifas<br/>pasos · alertas · evidencias · configuraciones")]
        WEB <--> PG
    end

    WEB -- "HTTPS + X-API-Token<br/>INFERENCE_URL editable en caliente" --> API
    GOOGLE["Google OAuth 2.0<br/>(lista blanca)"] <--> WEB
    PUSHER["Pusher Channels<br/>canal privado 'peaje'"]
    WEB -- "PasoRegistrado · AlertaCreada<br/>InferenciaIniciada" --> PUSHER

    subgraph CLIENTES["Clientes"]
        NAV["Navegador Chrome/Edge<br/>panel web + chatbot"]
        APK["App Flutter (APK)<br/>Modo Caseta 2-5 fps · Modo Consulta"]
        ARD["Arduino Uno<br/>LED azul D8 · verde D9 · rojo D10<br/>buzzer D11"]
    end
    NAV <-- HTTPS --> WEB
    PUSHER -- "WebSocket (Echo)" --> NAV
    APK -- "HTTPS Bearer<br/>/pasos/frame · /agente/chat" --> WEB
    APK -- "Google Sign-In<br/>ID token" --> GOOGLE
    NAV -- "Web Serial API · USB<br/>B / G / R / I" --> ARD
```

## Flujo de un paso (cámara del celular → Arduino)

```mermaid
sequenceDiagram
    autonumber
    participant App as App Flutter (Modo Caseta)
    participant Web as Laravel (Render)
    participant P as Pusher
    participant Panel as Panel web + Arduino
    participant GPU as FastAPI (RunPod)
    participant BD as PostgreSQL
    App->>Web: POST /api/v1/pasos/frame (frame JPEG, caseta, modo=continuo)
    Web->>P: inferencia.iniciada
    P-->>Panel: evento → Web Serial 'B' (LED azul)
    Web->>GPU: POST /inferir (X-API-Token)
    GPU-->>Web: placa · categoría · ejes · keypoints · pasajeros · imagen anotada
    Web->>BD: normaliza placa, busca vehículo y tarifa (categoría + ejes), descuenta saldo
    Web->>BD: guarda evidencia + paso (+ alerta si evasión / sin saldo / ilegible)
    Web->>P: paso.registrado (+ alerta.creada)
    P-->>Panel: feed + contadores en vivo · Web Serial 'G' o 'R'
    Web-->>App: resultado (placa, categoría, ejes, pasajeros, Bs, estado)
```

## Decisiones de diseño

| Tema | Decisión | Motivo |
|---|---|---|
| Inferencia | Un único FastAPI con M1-M4 y Ollama en el mismo Pod | Un solo puerto público (8000) y un solo token; latencia baja entre modelos |
| Fallback de modelos | YOLOE-11l-seg (vocabulario abierto) y yolo11s-seg | El sistema funciona antes de terminar el entrenamiento; `/health` lo informa |
| Entornos (bono) | venv (servidor + fast-plate-ocr), conda (Tesseract), mamba (EasyOCR) | Tesseract es binario (conda); EasyOCR arrastra PyTorch (mamba resuelve rápido) |
| Configuración | `INFERENCE_URL/TOKEN/OLLAMA_MODEL` en tabla `configuraciones` | Cambiar RunPod ↔ Colab sin redeploy |
| Evidencias | Imagen anotada en tabla `evidencias` (base64) | El disco de Render es efímero; se incluye en la exportación de BD |
| Tiempo real | Pusher con `ShouldBroadcastNow` | Sin workers de cola en Render; si Pusher falla el paso se registra igual |
| Agente | Datos por consultas deterministas; LLM solo para explicar | Jamás inventa placas ni montos; respaldo si Ollama cae |
| Hardware | Arduino Uno por Web Serial desde el panel HTTPS | Cero servidores locales; recibe también eventos de la app vía Pusher |
| Privacidad M4 | Conteo por segmentación, personas difuminadas, sin recortes | Requisito estricto: sin reconocimiento facial |
| Anti-duplicados | Misma placa + caseta en 60 s no se cobra dos veces | El video a 2-5 fps ve el mismo vehículo muchas veces |
