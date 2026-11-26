@extends('layouts.app')
@section('titulo', 'Caseta')
@section('contenido')
    <h1 class="h4 mb-3"><i class="bi bi-signpost-2"></i> {{ $caseta->exists ? 'Editar caseta' : 'Nueva caseta' }}</h1>
    <div class="card" style="max-width: 640px"><div class="card-body">
        <form method="POST" action="{{ $caseta->exists ? route('casetas.update', $caseta) : route('casetas.store') }}" class="row g-3">
            @csrf @if ($caseta->exists) @method('PUT') @endif
            <div class="col-md-4"><label class="form-label">Código</label><input name="codigo" value="{{ old('codigo', $caseta->codigo) }}" class="form-control text-uppercase" placeholder="CAS-05" required></div>
            <div class="col-md-8"><label class="form-label">Nombre</label><input name="nombre" value="{{ old('nombre', $caseta->nombre) }}" class="form-control" required></div>
            <div class="col-md-6"><label class="form-label">Ubicación</label><input name="ubicacion" value="{{ old('ubicacion', $caseta->ubicacion) }}" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Carretera</label><input name="carretera" value="{{ old('carretera', $caseta->carretera) }}" class="form-control"></div>
            <div class="col-12 form-check form-switch ms-2"><input type="checkbox" name="activa" value="1" class="form-check-input" id="activa" @checked(old('activa', $caseta->activa))><label for="activa" class="form-check-label">Activa</label></div>
            <div class="col-12 d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-save"></i> Guardar</button><a href="{{ route('casetas.index') }}" class="btn btn-outline-secondary">Cancelar</a></div>
        </form>
    </div></div>
@endsection
