<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo', 'Panel') · Control de Peaje IA</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'><rect width='16' height='16' rx='3' fill='%230f2a4a'/><path d='M3 11h10M5 5h6v6H5z' stroke='%23f2b705' stroke-width='1.6' fill='none'/></svg>">
    @php
        $configJs = [
            'pusherKey' => config('broadcasting.default') === 'pusher' ? config('broadcasting.connections.pusher.key') : null,
            'pusherCluster' => config('broadcasting.connections.pusher.options.cluster'),
            'usuario' => ['nombre' => auth()->user()?->nombre, 'rol' => auth()->user()?->rol],
        ];
    @endphp
    <script>window.PEAJE = {!! json_encode($configJs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!};</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $usuario = auth()->user();
    $alertasActivas = \App\Models\Alerta::query()->where('atendida', false)->count();
    $menu = [
        'Inferencia' => [
            ['panel', 'bi-speedometer2', 'General (tiempo real)', 'panel'],
            ['modelos.show', 'bi-123', 'M1 · Placas OCR', 'modelos/m1', ['modelo' => 'm1']],
            ['modelos.show', 'bi-truck', 'M2 · Segmentación', 'modelos/m2', ['modelo' => 'm2']],
            ['modelos.show', 'bi-record-circle', 'M3 · Ejes / llantas', 'modelos/m3', ['modelo' => 'm3']],
            ['modelos.show', 'bi-people', 'M4 · Pasajeros', 'modelos/m4', ['modelo' => 'm4']],
        ],
        'Operación' => [
            ['pasos.index', 'bi-clock-history', 'Historial de pasos', 'pasos*'],
            ['alertas.index', 'bi-bell', 'Alertas', 'alertas*'],
            ['chat', 'bi-robot', 'Asistente IA', 'chat'],
        ],
        'Administración' => [
            ['vehiculos.index', 'bi-car-front', 'Vehículos', 'vehiculos*'],
            ['tarifas.index', 'bi-cash-coin', 'Tarifas', 'tarifas*'],
            ['casetas.index', 'bi-signpost-2', 'Casetas', 'casetas*'],
            ['usuarios.index', 'bi-person-lock', 'Usuarios (lista blanca)', 'usuarios*', [], true],
            ['estado', 'bi-activity', 'Estado del sistema', 'estado*'],
        ],
    ];
@endphp
<body data-autenticado="1" data-pagina="@yield('pagina')">
<aside class="sidebar">
    <div class="p-3 d-flex align-items-center gap-2 marca"><i class="bi bi-sign-turn-right-fill fs-3"></i>
        <div><div>Control de Peaje IA</div><div class="small fw-normal text-white-50">IAM-811 · Bolivia</div></div></div>
    @foreach ($menu as $seccion => $items)
        <div class="seccion">{{ $seccion }}</div>
        <nav class="nav flex-column">
            @foreach ($items as $it)
                @continue(($it[5] ?? false) && ! $usuario->esAdmin())
                <a class="nav-link {{ request()->is($it[3]) ? 'active' : '' }}" href="{{ route($it[0], $it[4] ?? []) }}">
                    <i class="bi {{ $it[1] }}"></i> {{ $it[2] }}
                    @if ($it[0] === 'alertas.index')
                        <span class="badge rounded-pill text-bg-danger {{ $alertasActivas ? '' : 'd-none' }}" data-badge-alertas>{{ $alertasActivas }}</span>
                    @endif
                </a>
            @endforeach
        </nav>
    @endforeach
    <div class="p-3 mt-3 small text-white-50">
        <div class="d-flex gap-2 align-items-center mb-1"><span class="led azul"></span><span class="led verde"></span><span class="led rojo"></span> LEDs (espejo del Arduino)</div>
        <div id="indicador-tiempo-real"><i class="bi bi-broadcast"></i> Pusher…</div>
    </div>
</aside>

<div class="contenido">
    <header class="barra-superior px-3 py-2 d-flex align-items-center gap-2 sticky-top">
        <button class="btn btn-outline-secondary d-lg-none" id="btn-menu" aria-label="Menú"><i class="bi bi-list"></i></button>
        <ul class="nav pestanas-inferencia d-none d-md-flex">
            <li class="nav-item"><a class="nav-link {{ request()->is('panel') ? 'active' : '' }}" href="{{ route('panel') }}"><i class="bi bi-speedometer2"></i> General</a></li>
            @foreach (['m1' => 'M1 Placas', 'm2' => 'M2 Vehículos', 'm3' => 'M3 Ejes', 'm4' => 'M4 Pasajeros'] as $m => $t)
                <li class="nav-item"><a class="nav-link {{ request()->is('modelos/'.$m) ? 'active' : '' }}" href="{{ route('modelos.show', $m) }}">{{ $t }}</a></li>
            @endforeach
        </ul>
        <div class="ms-auto d-flex align-items-center gap-2">
            <span class="small d-none d-xl-inline" data-arduino-estado></span>
            <button class="btn btn-sm btn-outline-primary" data-arduino="conectar" title="Web Serial API · Chrome/Edge"><i class="bi bi-usb-symbol"></i> <span class="d-none d-sm-inline">Conectar Arduino Uno (USB)</span></button>
            <button class="btn btn-sm btn-outline-secondary d-none" data-arduino="desconectar"><i class="bi bi-x-circle"></i> Arduino</button>
            <div class="dropdown">
                <button class="btn btn-sm btn-light dropdown-toggle d-flex align-items-center gap-2" data-bs-toggle="dropdown">
                    @if ($usuario->avatar)<img src="{{ $usuario->avatar }}" width="26" height="26" class="rounded-circle" alt="" referrerpolicy="no-referrer">@else<i class="bi bi-person-circle"></i>@endif
                    <span class="d-none d-sm-inline">{{ \Illuminate\Support\Str::limit($usuario->nombre ?: $usuario->email, 22) }}</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    <span class="dropdown-item-text small">{{ $usuario->email }}<br><span class="badge text-bg-{{ $usuario->esAdmin() ? 'warning' : 'info' }}">{{ $usuario->rol }}</span></span>
                    <div class="dropdown-divider"></div>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="dropdown-item"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</button></form>
                </div>
            </div>
        </div>
    </header>

    <main class="p-3 p-lg-4">
        @foreach (['ok' => 'success', 'error' => 'danger'] as $clave => $color)
            @if (session($clave))
                <div class="alert alert-{{ $color }} alert-dismissible fade show">{{ session($clave) }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
            @endif
        @endforeach
        @if ($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif
        @yield('contenido')
    </main>
</div>

{{-- Asistente guía: burbuja flotante persistente en todas las vistas --}}
@unless (request()->is('chat'))
    <button id="chat-burbuja-boton" class="chat-burbuja-boton" title="Asistente IA del peaje"><i class="bi bi-robot"></i></button>
    <div id="chat-burbuja-panel" class="chat-burbuja-panel" data-chat="raiz">
        <div class="chat-cabecera d-flex align-items-center gap-2">
            <i class="bi bi-robot fs-5"></i><div class="flex-grow-1"><div class="fw-bold">Asistente del peaje</div><div class="small text-white-50">Ollama (RunPod) · solo temas del sistema</div></div>
            <button class="btn btn-sm btn-link text-white" data-chat="limpiar" title="Nueva conversación"><i class="bi bi-arrow-counterclockwise"></i></button>
            <button class="btn btn-sm btn-link text-white" data-chat="cerrar"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="chat-mensajes" data-chat="mensajes"></div>
        @include('partials.chat-entrada')
    </div>
@endunless

<div id="contenedor-avisos" class="position-fixed top-0 end-0 p-3" style="z-index: 1080"></div>

<div class="modal fade" id="modal-evidencia" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title"><i class="bi bi-image"></i> Evidencia del paso</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"></div>
    </div></div>
</div>
@stack('scripts')
</body>
</html>
