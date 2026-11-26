# Carpeta de modelos (no se sube a Git)

`.gitignore` excluye todos los pesos (`*.pt`, `*.onnx`, ...). Esta carpeta se llena en el Pod con:

```bash
python descargar_modelos.py --precargar-yolo
```

| Archivo | Origen | Uso |
|---|---|---|
| `yolo-v9-t-384-license-plates-end2end.onnx` | open-image-models (SHA-256 `888397b9…`) | M1 detector de placas |
| `cct_xs_v2_global.onnx` + `cct_xs_v2_global_plate_config.yaml` | fast-plate-ocr (SHA-256 `8031afb5…` / `0335c74a…`) | M1 OCR |
| `m2_vehiculos_seg.pt` | Notebook `02_m2_...` (Colab) → `M2_URL` | M2 propio (si falta: YOLOE-11l-seg) |
| `m3_llantas_pose.pt` | Notebook `03_m3_...` (Colab) → `M3_URL` | M3 propio (si falta: YOLOE zero-shot) |
| `m4_pasajeros_seg.pt` (opcional) | Notebook `04_m4_...` → `M4_URL` | M4 propio (si falta: yolo11s-seg COCO) |
| `yolo11s-seg.pt`, `yoloe-11l-seg.pt` | Ultralytics (descarga automática) | Fallback preentrenado |
| `easyocr/` | EasyOCR (primera ejecución) | Lector del entorno mamba |
