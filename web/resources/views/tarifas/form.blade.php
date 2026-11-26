@extends('layouts.app')
@section('titulo', 'Tarifa')
@section('contenido')
    <h1 class="h4 mb-3"><i class="bi bi-cash-coin"></i> {{ $tarifa->exists ? 'Editar tarifa' : 'Nueva tarifa' }}</h1>
    <div class="card" style="max-width: 640px"><div class="card-body">
        <form method="POST" action="{{ $tarifa->exists ? route('tarifas.update', $tarifa) : route('tarifas.store') }}" class="row g-3">
            @csrf @if ($tarifa->exists) @method('PUT') @endif
            <div class="col-md-6"><label class="form-label">Categoría</label>
                <select name="categoria" class="form-select">@foreach ($categorias as $k => $v)<option value="{{ $k }}" @selected(old('categoria', $tarifa->categoria) === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Ejes</label><select name="ejes" class="form-select">
                @foreach ([2, 3, 4, 5, 6] as $e)<option value="{{ $e }}" @selected((int) old('ejes', $tarifa->ejes) === $e)>{{ $e === 6 ? '6 o más' : $e }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Monto (Bs)</label><input type="number" step="0.01" min="0" name="monto_bs" value="{{ old('monto_bs', $tarifa->monto_bs) }}" class="form-control" required></div>
            <div class="col-12"><label class="form-label">Descripción</label><input name="descripcion" value="{{ old('descripcion', $tarifa->descripcion) }}" class="form-control"></div>
            <div class="col-12 form-check form-switch ms-2"><input type="checkbox" name="activa" value="1" class="form-check-input" id="activa" @checked(old('activa', $tarifa->activa))><label for="activa" class="form-check-label">Activa</label></div>
            <div class="col-12 d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-save"></i> Guardar</button><a href="{{ route('tarifas.index') }}" class="btn btn-outline-secondary">Cancelar</a></div>
        </form>
    </div></div>
@endsection
