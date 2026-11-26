@extends('layouts.app')
@section('titulo', 'Estado del sistema')
@section('contenido')
    <div class="d-flex align-items-center gap-2 mb-3">
        <h1 class="h4 mb-0"><i class="bi bi-activity"></i> Estado del sistema</h1>
        <button class="btn btn-sm btn-outline-primary ms-auto" id="btn-recargar-salud"><i class="bi bi-arrow-repeat"></i> Volver a consultar</button>
    </div>
    <div class="card mb-3">
        <div class="card-header"><i class="bi bi-gpu-card"></i> Servidor de inferencia (RunPod / Colab) · <code>{{ $configuracion['INFERENCE_URL']['valor'] ?: 'sin configurar' }}/health</code></div>
        <div class="card-body" id="salud-inferencia"></div>
    </div>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><i class="bi bi-sliders"></i> Configuración en caliente (sin redeploy)</div>
                <div class="card-body">
                    <table class="table table-sm small">
                        <thead><tr><th>Clave</th><th>Valor actual</th><th>Origen</th></tr></thead>
                        <tbody>@foreach ($configuracion as $k => $c)<tr><td><code>{{ $k }}</code></td><td class="text-break">{{ $c['mostrar'] }}</td><td><span class="badge text-bg-{{ $c['origen'] === 'panel' ? 'primary' : 'secondary' }}">{{ $c['origen'] }}</span></td></tr>@endforeach</tbody>
                    </table>
                    @if (auth()->user()->esAdmin())
                        <form method="POST" action="{{ route('estado.guardar') }}" class="row g-2">
                            @csrf
                            <div class="col-12"><label class="form-label small">INFERENCE_URL (RunPod: https://&lt;POD_ID&gt;-8000.proxy.runpod.net · Colab: https://xxxx.trycloudflare.com)</label>
                                <input type="url" name="INFERENCE_URL" class="form-control" value="{{ old('INFERENCE_URL', $configuracion['INFERENCE_URL']['valor']) }}" placeholder="https://abc123-8000.proxy.runpod.net"></div>
                            <div class="col-md-7"><label class="form-label small">INFERENCE_TOKEN (vacío = conservar el actual)</label>
                                <input type="password" name="INFERENCE_TOKEN" class="form-control" autocomplete="new-password" placeholder="••••••••"></div>
                            <div class="col-md-5"><label class="form-label small">OLLAMA_MODEL</label>
                                <input name="OLLAMA_MODEL" class="form-control" value="{{ old('OLLAMA_MODEL', $configuracion['OLLAMA_MODEL']['valor']) }}"></div>
                            <div class="col-12 d-flex gap-2 mt-2">
                                <button class="btn btn-primary"><i class="bi bi-save"></i> Guardar y aplicar</button>
                                <button class="btn btn-outline-secondary" name="restablecer" value="1" onclick="return confirm('¿Volver a los valores del entorno de Render?')">Restablecer a .env</button>
                            </div>
                        </form>
                    @else
                        <div class="alert alert-secondary small mb-0">Solo el rol <strong>administrador</strong> puede cambiar la configuración.</div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><i class="bi bi-diagram-3"></i> Servicios</div>
                <ul class="list-group list-group-flush small">
                    <li class="list-group-item d-flex justify-content-between">Base de datos <span class="badge text-bg-info">{{ $bd }}</span></li>
                    <li class="list-group-item d-flex justify-content-between">Pusher (tiempo real) <span class="badge text-bg-{{ $pusher['activo'] ? 'success' : 'warning' }}">{{ $pusher['activo'] ? 'activo · '.$pusher['cluster'] : 'no configurado' }}</span></li>
                    <li class="list-group-item d-flex justify-content-between">Google OAuth <span class="badge text-bg-{{ $google ? 'success' : 'warning' }}">{{ $google ? 'configurado' : 'falta' }}</span></li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">Arduino Uno (Web Serial) <span data-arduino-estado></span></li>
                    <li class="list-group-item d-flex justify-content-between">HTTPS forzado <span class="badge text-bg-{{ request()->isSecure() ? 'success' : 'secondary' }}">{{ request()->isSecure() ? 'sí' : 'no (local)' }}</span></li>
                </ul>
            </div>
            @if (auth()->user()->esAdmin())
                <div class="card mt-3">
                    <div class="card-header"><i class="bi bi-database-down"></i> Exportar base de datos (para Google Drive)</div>
                    <div class="card-body small">
                        <p class="text-secondary">Mismo resultado que <code>php artisan peaje:exportar-bd</code> (sin secretos ni imágenes base64).</p>
                        <a href="{{ route('estado.exportar', 'json') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-filetype-json"></i> Descargar JSON</a>
                        <a href="{{ route('estado.exportar', 'sql') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-filetype-sql"></i> Descargar SQL</a>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
