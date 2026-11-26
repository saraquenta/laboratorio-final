@extends('layouts.app')
@section('titulo', 'Asistente IA')
@section('contenido')
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card" data-chat="raiz">
                <div class="card-header d-flex align-items-center gap-2"><i class="bi bi-robot"></i> Asistente guía del sistema de peaje
                    <button class="btn btn-sm btn-outline-secondary ms-auto" data-chat="limpiar"><i class="bi bi-arrow-counterclockwise"></i> Nueva conversación</button></div>
                <div class="chat-mensajes completo" data-chat="mensajes"></div>
                @include('partials.chat-entrada')
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card mb-3"><div class="card-header"><i class="bi bi-lightbulb"></i> Prueba estas consultas</div>
                <div class="card-body small">
                    <p class="fw-semibold mb-1">Navegación</p>
                    <ul class="mb-2"><li>«Llévame a M1»</li><li>«Abre el reconocimiento de ejes»</li><li>«Quiero ver M4»</li><li>«Ir a alertas»</li></ul>
                    <p class="fw-semibold mb-1">Placas (con referencia exacta)</p>
                    <ul class="mb-2"><li>«¿Pasó la 5705KUE?» → registrada con paso</li><li>«¿Y la 5710ZXL?» → registrada sin paso</li>
                        <li>«Busca 503XKE» → no registrada (evasión)</li><li>«¿Pasó la 57O5KUE?» → corrección OCR O↔0</li><li>«5706KUE» → ¿Quisiste decir…?</li><li>📷 Adjunte una foto de placa</li></ul>
                    <p class="fw-semibold mb-1">Consultas</p>
                    <ul class="mb-2"><li>«¿Cuánto paga un camión de 3 ejes?»</li><li>«Resumen de hoy»</li><li>«Alertas activas»</li></ul>
                    <p class="fw-semibold mb-1">Fuera de dominio (se rechaza)</p>
                    <ul class="mb-0"><li>«Dame una receta de salteñas»</li><li>«¿Quién ganó el mundial?»</li></ul>
                </div></div>
            <div class="card"><div class="card-body small text-secondary">
                <i class="bi bi-cpu"></i> Las búsquedas usan la base de datos (respuestas exactas, nunca inventadas). Las preguntas generales sobre el sistema las responde un LLM open-source (<strong>Ollama</strong>) que corre en el Pod de RunPod; si no está disponible, el asistente sigue respondiendo con su respaldo determinista.
            </div></div>
        </div>
    </div>
@endsection
