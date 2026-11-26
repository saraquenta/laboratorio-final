@extends('layouts.simple')
@section('titulo', 'Acceso denegado')
@section('contenido')
    <div class="text-danger mb-2"><i class="bi bi-shield-x" style="font-size: 3.2rem"></i></div>
    <h1 class="h4 fw-bold text-danger">Acceso denegado: cuenta no autorizada</h1>
    @if (! empty($email))
        <p class="mb-1">La cuenta <strong>{{ $email }}</strong> no está en la lista blanca del sistema o fue desactivada.</p>
    @endif
    <p class="text-secondary small">Solicite a un administrador que registre su correo de Google en <em>Usuarios (lista blanca)</em>.</p>
    <a href="{{ route('login') }}" class="btn btn-outline-primary w-100 mt-2"><i class="bi bi-arrow-left"></i> Volver e intentar con otra cuenta</a>
@endsection
