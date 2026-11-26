@extends('layouts.app')
@section('titulo', 'General')
@section('pagina', 'panel')
@section('contenido')
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <div>
            <h1 class="h4 mb-0"><i class="bi bi-speedometer2"></i> General · Control de peaje en tiempo real</h1>
            <div class="text-secondary small">Pipeline completo M1 (placa) + M2 (categoría) + M3 (ejes) + M4 (pasajeros) → tarifa → registro del paso → Pusher → Arduino.</div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @foreach ([
            ['pasos_hoy', 'Pasos hoy', 'bi-car-front-fill', 'primary', $contadores['pasos_hoy']],
            ['recaudacion_hoy_bs', 'Recaudación hoy', 'bi-cash-stack', 'success', 'Bs '.number_format($contadores['recaudacion_hoy_bs'], 2)],
            ['alertas_activas', 'Alertas activas', 'bi-bell-fill', 'danger', $contadores['alertas_activas']],
            ['pasajeros_hoy', 'Pasajeros detectados', 'bi-people-fill', 'warning', $contadores['pasajeros_hoy']],
        ] as [$k, $t, $i, $c, $v])
            <div class="col-6 col-xl-3">
                <div class="card tarjeta-kpi h-100"><div class="card-body d-flex gap-3 align-items-center">
                    <div class="icono bg-{{ $c }}-subtle text-{{ $c }}"><i class="bi {{ $i }}"></i></div>
                    <div><div class="text-secondary small">{{ $t }}</div><div class="valor" data-kpi="{{ $k }}">{{ $v }}</div></div>
                </div></div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card mb-3">
                <div class="card-header d-flex align-items-center"><i class="bi bi-play-circle me-2"></i> Probador del pipeline completo (registra un paso real)</div>
                <div class="card-body">
                    <form id="form-pipeline">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="zona-imagen p-3" title="Clic o arrastre una imagen">
                                    <div data-vista-previa><i class="bi bi-cloud-arrow-up fs-1 text-secondary"></i><div class="small text-secondary">Clic o arrastre una foto del vehículo</div></div>
                                </div>
                                <input type="file" name="imagen" accept="image/*" class="d-none">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">Caseta</label>
                                <select name="caseta_id" class="form-select mb-2">
                                    @foreach ($casetas as $c)<option value="{{ $c->id }}">{{ $c->codigo }} · {{ $c->nombre }}</option>@endforeach
                                </select>
                                @include('partials.galeria')
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 mt-2"><i class="bi bi-play-fill"></i> Ejecutar pipeline completo y registrar paso</button>
                    </form>
                    <div id="resultado-pipeline" class="mt-3"></div>
                    <div id="imagen-pipeline" class="mt-2"></div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><i class="bi bi-usb-symbol me-2"></i> Dispositivo de alertas · Arduino Uno (Web Serial API)</div>
                <div class="card-body">
                    <p class="small text-secondary mb-2">Conecte el Arduino Uno por USB a esta computadora y pulse el botón (Chrome/Edge). El panel en Render le envía
                        <code>B</code> (inferencia), <code>G</code> (autorizado) y <code>R</code> (alerta), incluso para pasos enviados desde la app móvil.</p>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <button class="btn btn-primary" data-arduino="conectar"><i class="bi bi-usb-symbol"></i> Conectar Arduino Uno (USB)</button>
                        <button class="btn btn-outline-secondary d-none" data-arduino="desconectar">Desconectar</button>
                        <span data-arduino-estado class="small"></span>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-3 align-items-center">
                        <span class="small text-secondary">Probar:</span>
                        <button class="btn btn-sm btn-outline-primary" data-arduino-prueba="B"><span class="led azul"></span> B · inferencia</button>
                        <button class="btn btn-sm btn-outline-success" data-arduino-prueba="G"><span class="led verde"></span> G · autorizado</button>
                        <button class="btn btn-sm btn-outline-danger" data-arduino-prueba="R"><span class="led rojo"></span> R · alerta</button>
                        <button class="btn btn-sm btn-outline-secondary" data-arduino-prueba="I">I · reposo</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="card mb-3">
                <div class="card-header d-flex align-items-center"><span class="me-2"><i class="bi bi-broadcast"></i></span> Feed en vivo de vehículos procesados
                    <a href="{{ route('pasos.index') }}" class="ms-auto small">Ver historial</a></div>
                <div id="feed-pasos" style="max-height: 640px; overflow-y: auto">
                    @forelse ($feed as $p)
                        @include('partials.feed-item', ['p' => $p])
                    @empty
                        <div class="p-4 text-center text-secondary feed-vacio">Aún no hay pasos registrados.</div>
                    @endforelse
                </div>
            </div>
            <div class="card">
                <div class="card-header"><i class="bi bi-bell me-2"></i> Alertas activas <a href="{{ route('alertas.index') }}" class="float-end small">Gestionar</a></div>
                <ul class="list-group list-group-flush small">
                    @forelse ($alertas as $a)
                        <li class="list-group-item d-flex gap-2"><span class="badge text-bg-danger align-self-start">{{ $a['tipo_etiqueta'] }}</span><span>{{ $a['mensaje'] }}<br><span class="text-secondary">{{ $a['creada_legible'] }} · {{ $a['caseta'] }}</span></span></li>
                    @empty
                        <li class="list-group-item text-secondary">Sin alertas activas ✅</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
@endsection
