@extends('layouts.app')
@section('titulo', 'Casetas')
@section('contenido')
    <div class="d-flex align-items-center gap-2 mb-3">
        <h1 class="h4 mb-0"><i class="bi bi-signpost-2"></i> Casetas de peaje</h1>
        @if (auth()->user()->esAdmin())<a href="{{ route('casetas.create') }}" class="btn btn-primary ms-auto"><i class="bi bi-plus-lg"></i> Nueva caseta</a>@endif
    </div>
    <div class="card"><div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Código</th><th>Nombre</th><th>Ubicación</th><th>Carretera</th><th>Pasos hoy</th><th>Total</th><th class="text-end">Recaudado</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @foreach ($casetas as $c)
                <tr>
                    <td><code>{{ $c->codigo }}</code></td><td class="fw-semibold">{{ $c->nombre }}</td><td class="small">{{ $c->ubicacion }}</td><td class="small">{{ $c->carretera }}</td>
                    <td>{{ $c->pasos_hoy }}</td><td><a href="{{ route('pasos.index', ['caseta_id' => $c->id]) }}">{{ $c->pasos_count }}</a></td>
                    <td class="text-end">Bs {{ number_format((float) $c->recaudado_bs, 2) }}</td>
                    <td>{!! $c->activa ? '<span class="badge text-bg-success">activa</span>' : '<span class="badge text-bg-secondary">inactiva</span>' !!}</td>
                    <td class="text-end text-nowrap">
                        @if (auth()->user()->esAdmin())
                            <a href="{{ route('casetas.edit', $c) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                            <form method="POST" action="{{ route('casetas.destroy', $c) }}" class="d-inline" onsubmit="return confirm('¿Eliminar la caseta {{ $c->codigo }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>
@endsection
