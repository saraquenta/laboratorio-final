@extends('layouts.app')
@section('titulo', 'Alertas')
@section('contenido')
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h1 class="h4 mb-0"><i class="bi bi-bell"></i> Alertas <span class="badge text-bg-danger" data-badge-alertas>{{ $activas }}</span></h1>
        <div class="btn-group ms-auto">
            <a href="{{ route('alertas.index', ['ver' => 'activas', 'placa' => $placa ?: null]) }}" class="btn btn-sm {{ $soloActivas ? 'btn-primary' : 'btn-outline-primary' }}">Activas</a>
            <a href="{{ route('alertas.index', ['ver' => 'todas', 'placa' => $placa ?: null]) }}" class="btn btn-sm {{ $soloActivas ? 'btn-outline-primary' : 'btn-primary' }}">Todas</a>
        </div>
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="sonido-alertas" checked><label class="form-check-label small" for="sonido-alertas">Sonido</label></div>
    </div>
    @if ($placa)<div class="alert alert-info py-2">Filtrando por la placa <span class="placa-bo">{{ $placa }}</span> · <a href="{{ route('alertas.index') }}">quitar filtro</a></div>@endif
    <div class="card"><div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead class="table-light"><tr><th>Fecha</th><th>Tipo</th><th>Placa</th><th>Mensaje</th><th>Caseta</th><th>Evidencia</th><th></th></tr></thead>
            <tbody id="tabla-alertas">
            @forelse ($alertas as $a)
                <tr class="{{ $a->atendida ? 'text-secondary' : '' }}">
                    <td class="text-nowrap">{{ $a->created_at->format('d/m/Y H:i') }}</td>
                    <td><span class="badge text-bg-{{ $a->nivel === 'alta' ? 'danger' : 'warning' }}">{{ \App\Models\Alerta::TIPOS[$a->tipo] ?? $a->tipo }}</span></td>
                    <td><span class="placa-bo">{{ $a->placa ?? '—' }}</span></td>
                    <td>{{ $a->mensaje }}</td>
                    <td>{{ $a->caseta?->codigo }}</td>
                    <td>@if ($a->paso_id)<a href="#" class="ver-evidencia btn btn-sm btn-outline-secondary" data-paso="{{ $a->paso_id }}"><i class="bi bi-image"></i></a>@endif</td>
                    <td class="text-end text-nowrap">
                        @if ($a->atendida)
                            <span class="small"><i class="bi bi-check2-all text-success"></i> {{ $a->atendidaPor?->nombre ?? $a->atendidaPor?->email }} · {{ $a->atendida_at?->format('d/m H:i') }}</span>
                        @else
                            <form method="POST" action="{{ route('alertas.atender', $a) }}">@csrf<button class="btn btn-sm btn-success"><i class="bi bi-check2"></i> Marcar atendida</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr class="fila-vacia"><td colspan="7" class="text-center text-secondary p-4">No hay alertas {{ $soloActivas ? 'activas' : '' }}. ✅</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
    <div class="mt-3">{{ $alertas->links() }}</div>
@endsection
