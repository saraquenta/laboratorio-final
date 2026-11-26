@extends('layouts.app')
@section('titulo', 'Tarifas')
@section('contenido')
    <div class="d-flex align-items-center gap-2 mb-3">
        <h1 class="h4 mb-0"><i class="bi bi-cash-coin"></i> Tarifas en Bolivianos (Bs)</h1>
        @if (auth()->user()->esAdmin())<a href="{{ route('tarifas.create') }}" class="btn btn-primary ms-auto"><i class="bi bi-plus-lg"></i> Nueva tarifa</a>@endif
    </div>
    <p class="text-secondary small">La tarifa se calcula con la <strong>categoría</strong> (M2) y los <strong>ejes</strong> (M3). La fila de 6 ejes aplica a «6 o más». Si falta una combinación se suman Bs 10 por eje adicional.</p>
    <div class="card"><div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Categoría</th><th>Ejes</th><th class="text-end">Monto</th><th>Descripción</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @foreach ($tarifas as $t)
                <tr>
                    <td>{{ $categorias[$t->categoria] ?? $t->categoria }}</td><td>{{ $t->etiqueta_ejes }}</td>
                    <td class="text-end fw-bold">Bs {{ number_format($t->monto_bs, 2) }}</td><td class="small">{{ $t->descripcion }}</td>
                    <td>{!! $t->activa ? '<span class="badge text-bg-success">activa</span>' : '<span class="badge text-bg-secondary">inactiva</span>' !!}</td>
                    <td class="text-end text-nowrap">
                        @if (auth()->user()->esAdmin())
                            <a href="{{ route('tarifas.edit', $t) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                            <form method="POST" action="{{ route('tarifas.destroy', $t) }}" class="d-inline" onsubmit="return confirm('¿Eliminar esta tarifa?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>
@endsection
