@extends('layouts.app')
@section('titulo', $meta['titulo'])
@section('pagina', 'modelo-'.$modelo)
@section('contenido')
    <div class="mb-3">
        <h1 class="h4 mb-1"><i class="bi {{ $meta['icono'] }}"></i> {{ $meta['titulo'] }}</h1>
        <div class="text-secondary small">{{ $meta['descripcion'] }}</div>
    </div>
    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-image"></i> Imagen de entrada</div>
                <div class="card-body">
                    <form id="form-modelo" data-modelo="{{ $modelo }}">
                        <div class="zona-imagen p-3 mb-2">
                            <div data-vista-previa><i class="bi bi-cloud-arrow-up fs-1 text-secondary"></i><div class="small text-secondary">Clic o arrastre una imagen</div></div>
                        </div>
                        <input type="file" name="imagen" accept="image/*" class="d-none">
                        @include('partials.galeria')
                        @yield('controles')
                        <button class="btn btn-primary w-100 mt-2" type="submit"><i class="bi bi-cpu"></i> Ejecutar {{ strtoupper($modelo) }} en RunPod</button>
                    </form>
                </div>
            </div>
            <div class="card mt-3">
                <div class="card-header"><i class="bi bi-info-circle"></i> ¿Cómo funciona?</div>
                <div class="card-body small">@yield('explicacion')</div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card mb-3">
                <div class="card-header"><i class="bi bi-clipboard-data"></i> Resultado</div>
                <div class="card-body">
                    <div id="resultado-modelo"><div class="text-secondary">Seleccione una imagen y ejecute el modelo.</div></div>
                    <div id="imagen-modelo" class="mt-3"></div>
                </div>
            </div>
            <details class="card"><summary class="card-header" style="cursor:pointer"><i class="bi bi-braces"></i> Respuesta JSON del endpoint <code>POST {{ $modelo === 'm1' ? '/inferir/m1' : '/inferir/'.$modelo }}</code></summary>
                <pre class="json-salida m-2" id="json-modelo">—</pre></details>
        </div>
    </div>
@endsection
