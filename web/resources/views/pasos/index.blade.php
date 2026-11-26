@extends('layouts.app')
@section('titulo', 'Historial de pasos')
@section('contenido')
    <h1 class="h4 mb-3"><i class="bi bi-clock-history"></i> Historial de pasos {{ $placa ? '· '.$placa : '' }}</h1>
    <form class="row g-2 mb-3" method="GET">
        <div class="col-md-3"><input type="search" name="placa" value="{{ $placa }}" class="form-control" placeholder="Placa"></div>
        <div class="col-md-2"><select name="estado" class="form-select"><option value="">Todos los estados</option>
            @foreach ($estados as $k => $v)<option value="{{ $k }}" @selected(request('estado') === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="col-md-2"><select name="caseta_id" class="form-select"><option value="">Todas las casetas</option>
            @foreach ($casetas as $c)<option value="{{ $c->id }}" @selected((string) request('caseta_id') === (string) $c->id)>{{ $c->codigo }}</option>@endforeach</select></div>
        <div class="col-md-2"><input type="date" name="desde" value="{{ request('desde') }}" class="form-control" title="Desde"></div>
        <div class="col-md-2"><input type="date" name="hasta" value="{{ request('hasta') }}" class="form-control" title="Hasta"></div>
        <div class="col-md-1"><button class="btn btn-outline-primary w-100"><i class="bi bi-funnel"></i></button></div>
    </form>
    <div class="card"><div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light"><tr><th>Fecha</th><th>Evidencia</th><th>Placa</th><th>Registrado</th><th>Categoría</th><th>Ejes</th><th>Vista</th><th>Pasajeros</th><th class="text-end">Monto</th><th>Estado</th><th>Caseta</th><th>Origen</th></tr></thead>
            <tbody>
            @forelse ($pasos as $p)
                <tr>
                    <td class="text-nowrap">{{ $p->detectado_at->format('d/m/Y H:i:s') }}</td>
                    <td>@if ($p->imagen_url)<a href="#" class="ver-evidencia" data-paso="{{ $p->id }}"><img src="{{ $p->imagen_url }}" width="64" height="44" class="rounded" style="object-fit:cover" alt="evidencia" loading="lazy"></a>@else<a href="#" class="ver-evidencia btn btn-sm btn-outline-secondary" data-paso="{{ $p->id }}"><i class="bi bi-info-circle"></i></a>@endif</td>
                    <td><span class="placa-bo">{{ $p->placa ?? '—' }}</span></td>
                    <td>{!! $p->vehiculo_id ? '<i class="bi bi-check-circle text-success"></i>' : '<i class="bi bi-x-circle text-danger"></i>' !!}</td>
                    <td>{{ \App\Models\Tarifa::ETIQUETAS[$p->categoria_cobrada] ?? $p->categoria_cobrada }}</td>
                    <td>{{ $p->ejes_detectados ?? 'N/D' }} / {{ $p->ejes_cobrados }}</td>
                    <td>{{ $p->vista_vehiculo }}</td>
                    <td>{{ $p->pasajeros ?? '—' }}</td>
                    <td class="text-end">Bs {{ number_format($p->monto_bs, 2) }}</td>
                    <td><span class="badge text-bg-{{ ['autorizado' => 'success', 'placa_ilegible' => 'warning'][$p->estado_paso] ?? 'danger' }}">{{ $p->estado_etiqueta }}</span></td>
                    <td>{{ $p->caseta?->codigo }}</td>
                    <td>{{ $p->origen }}</td>
                </tr>
            @empty
                <tr><td colspan="12" class="text-center text-secondary p-4">No se encontró ningún paso registrado{{ $placa ? ' para la placa '.$placa : '' }}.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
    <div class="mt-3">{{ $pasos->links() }}</div>
    <p class="small text-secondary mt-2">Ejes: detectados por M3 / cobrados (en vista frontal/posterior se usan los ejes registrados o la tarifa base).</p>
@endsection
