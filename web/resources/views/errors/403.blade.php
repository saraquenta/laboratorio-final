@extends('layouts.simple')
@section('titulo', 'Sin permiso')
@section('contenido')
    <div class="text-warning mb-2"><i class="bi bi-lock" style="font-size: 3rem"></i></div>
    <h1 class="h4 fw-bold">Acceso denegado</h1>
    <p class="text-secondary">{{ $exception->getMessage() ?: 'No tiene permiso para ver esta sección.' }}</p>
    <a href="{{ url('/panel') }}" class="btn btn-outline-primary w-100">Volver al panel</a>
@endsection
