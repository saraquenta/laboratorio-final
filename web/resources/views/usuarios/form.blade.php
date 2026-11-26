@extends('layouts.app')
@section('titulo', 'Usuario')
@section('contenido')
    <h1 class="h4 mb-3"><i class="bi bi-person-lock"></i> {{ $usuario->exists ? 'Editar cuenta' : 'Autorizar cuenta de Google' }}</h1>
    <div class="card" style="max-width: 600px"><div class="card-body">
        <form method="POST" action="{{ $usuario->exists ? route('usuarios.update', $usuario) : route('usuarios.store') }}" class="row g-3">
            @csrf @if ($usuario->exists) @method('PUT') @endif
            <div class="col-12"><label class="form-label">Correo de Google</label><input type="email" name="email" value="{{ old('email', $usuario->email) }}" class="form-control" required></div>
            <div class="col-md-7"><label class="form-label">Nombre (opcional)</label><input name="nombre" value="{{ old('nombre', $usuario->nombre) }}" class="form-control"></div>
            <div class="col-md-5"><label class="form-label">Rol</label><select name="rol" class="form-select">
                <option value="operador" @selected(old('rol', $usuario->rol) === 'operador')>operador</option>
                <option value="administrador" @selected(old('rol', $usuario->rol) === 'administrador')>administrador</option></select></div>
            <div class="col-12 form-check form-switch ms-2"><input type="checkbox" name="activo" value="1" class="form-check-input" id="activo" @checked(old('activo', $usuario->activo))><label for="activo" class="form-check-label">Activo</label></div>
            <div class="col-12 d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-save"></i> Guardar</button><a href="{{ route('usuarios.index') }}" class="btn btn-outline-secondary">Cancelar</a></div>
        </form>
    </div></div>
@endsection
