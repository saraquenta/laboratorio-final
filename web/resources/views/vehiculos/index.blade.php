@extends('layouts.app')
@section('titulo', 'Vehículos')
@section('contenido')
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h1 class="h4 mb-0"><i class="bi bi-car-front"></i> Vehículos registrados</h1>
        @if (auth()->user()->esAdmin())
            <a href="{{ route('vehiculos.create') }}" class="btn btn-primary ms-auto"><i class="bi bi-plus-lg"></i> Nuevo vehículo</a>
        @endif
    </div>
    <form class="row g-2 mb-3" method="GET">
        <div class="col-md-5"><input type="search" name="buscar" value="{{ $buscar }}" class="form-control" placeholder="Placa, propietario o marca"></div>
        <div class="col-md-3"><select name="categoria" class="form-select"><option value="">Todas las categorías</option>
            @foreach ($categorias as $k => $v)<option value="{{ $k }}" @selected(request('categoria') === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-outline-primary w-100"><i class="bi bi-search"></i> Buscar</button></div>
    </form>
    <div class="card"><div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Placa</th><th>Categoría</th><th>Ejes</th><th>Vehículo</th><th>Propietario</th><th class="text-end">Saldo</th><th>Pasos</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($vehiculos as $v)
                <tr>
                    <td>@if ($v->foto_referencia)<img src="{{ asset($v->foto_referencia) }}" width="44" height="32" class="rounded me-1" style="object-fit:cover" alt="">@endif<span class="placa-bo">{{ $v->placa }}</span></td>
                    <td>{{ $categorias[$v->categoria] ?? $v->categoria }}</td>
                    <td>{{ $v->ejes }}</td>
                    <td class="small">{{ $v->marca }} {{ $v->modelo }} <span class="text-secondary">{{ $v->color }}</span></td>
                    <td class="small">{{ $v->propietario }}</td>
                    <td class="text-end {{ $v->saldo_bs <= 0 ? 'text-danger fw-bold' : '' }}">Bs {{ number_format($v->saldo_bs, 2) }}</td>
                    <td><a href="{{ route('pasos.index', ['placa' => $v->placa]) }}">{{ $v->pasos_count }}</a></td>
                    <td>{!! $v->activo ? '<span class="badge text-bg-success">activo</span>' : '<span class="badge text-bg-secondary">inactivo</span>' !!}</td>
                    <td class="text-end text-nowrap">
                        @if (auth()->user()->esAdmin())
                            <a href="{{ route('vehiculos.edit', $v) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                            <form method="POST" action="{{ route('vehiculos.destroy', $v) }}" class="d-inline" onsubmit="return confirm('¿Eliminar el vehículo {{ $v->placa }}?')">@csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center text-secondary p-4">No se encontró ningún vehículo{{ $buscar ? ' para «'.$buscar.'»' : '' }}.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
    <div class="mt-3">{{ $vehiculos->links() }}</div>
@endsection
