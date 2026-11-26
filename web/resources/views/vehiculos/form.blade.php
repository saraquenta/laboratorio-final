@extends('layouts.app')
@section('titulo', $vehiculo->exists ? 'Editar vehículo' : 'Nuevo vehículo')
@section('contenido')
    <h1 class="h4 mb-3"><i class="bi bi-car-front"></i> {{ $vehiculo->exists ? 'Editar vehículo '.$vehiculo->placa : 'Nuevo vehículo' }}</h1>
    <div class="card" style="max-width: 820px"><div class="card-body">
        <form method="POST" action="{{ $vehiculo->exists ? route('vehiculos.update', $vehiculo) : route('vehiculos.store') }}" class="row g-3">
            @csrf @if ($vehiculo->exists) @method('PUT') @endif
            <div class="col-md-4"><label class="form-label">Placa (Bolivia)</label>
                <input name="placa" value="{{ old('placa', $vehiculo->placa) }}" class="form-control text-uppercase" placeholder="2481KLM" required pattern="[0-9]{3,4}[- ]?[A-Za-z]{3}"></div>
            <div class="col-md-4"><label class="form-label">Categoría</label>
                <select name="categoria" class="form-select">@foreach ($categorias as $k => $v)<option value="{{ $k }}" @selected(old('categoria', $vehiculo->categoria) === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Ejes</label>
                <input type="number" name="ejes" min="2" max="9" value="{{ old('ejes', $vehiculo->ejes) }}" class="form-control" required></div>
            <div class="col-md-6"><label class="form-label">Propietario</label><input name="propietario" value="{{ old('propietario', $vehiculo->propietario) }}" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Saldo (Bs)</label><input type="number" step="0.01" min="0" name="saldo_bs" value="{{ old('saldo_bs', $vehiculo->saldo_bs ?? 0) }}" class="form-control" required></div>
            <div class="col-md-4"><label class="form-label">Marca</label><input name="marca" value="{{ old('marca', $vehiculo->marca) }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Modelo</label><input name="modelo" value="{{ old('modelo', $vehiculo->modelo) }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Color</label><input name="color" value="{{ old('color', $vehiculo->color) }}" class="form-control"></div>
            <div class="col-12"><label class="form-label">Observaciones</label><textarea name="observaciones" class="form-control" rows="2">{{ old('observaciones', $vehiculo->observaciones) }}</textarea></div>
            <div class="col-12 form-check form-switch ms-2"><input type="checkbox" name="activo" value="1" class="form-check-input" id="activo" @checked(old('activo', $vehiculo->activo))><label for="activo" class="form-check-label">Activo</label></div>
            <div class="col-12 d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-save"></i> Guardar</button><a href="{{ route('vehiculos.index') }}" class="btn btn-outline-secondary">Cancelar</a></div>
        </form>
    </div></div>
@endsection
