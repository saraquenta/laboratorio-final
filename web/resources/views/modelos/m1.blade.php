@extends('modelos.laboratorio')
@section('controles')
    <label class="form-label small mt-1">Lector OCR (cada uno en su entorno del bono +5)</label>
    <select name="lector" class="form-select">
        <option value="fastocr">fast-plate-ocr · entorno venv (recomendado)</option>
        <option value="tesseract">Tesseract · entorno conda</option>
        <option value="easyocr">EasyOCR · entorno mamba</option>
        <option value="todos">Comparativa de los 3 lectores</option>
    </select>
@endsection
@section('explicacion')
    <ol class="ps-3 mb-2">
        <li><strong>Detección:</strong> YOLOv9-t (ONNX, 384×384) localiza la placa.</li>
        <li><strong>Recorte</strong> de la región de la placa.</li>
        <li><strong>Lectura</strong> con el lector elegido (el servidor ejecuta Tesseract y EasyOCR en sus propios entornos conda/mamba).</li>
        <li><strong>Normalización boliviana</strong> <code>^\d{3,4}[A-Z]{3}$</code> con corrección O↔0, I↔1, B↔8, S↔5.</li>
    </ol>
    <p class="mb-0">Con el botón de búsqueda puede ver si la placa está registrada en la base de datos.</p>
@endsection
