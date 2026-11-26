@extends('layouts.app')
@section('titulo', 'Usuarios')
@section('contenido')
    <div class="d-flex align-items-center gap-2 mb-3">
        <h1 class="h4 mb-0"><i class="bi bi-person-lock"></i> Lista blanca de cuentas Google</h1>
        <a href="{{ route('usuarios.create') }}" class="btn btn-primary ms-auto"><i class="bi bi-plus-lg"></i> Autorizar cuenta</a>
    </div>
    <p class="text-secondary small">Solo estas cuentas pueden ingresar (web y app móvil). Las demás reciben <strong>HTTP 403 · «Acceso denegado: cuenta no autorizada»</strong>.</p>
    <div class="card"><div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Cuenta</th><th>Rol</th><th>Estado</th><th>Último acceso</th><th></th></tr></thead>
            <tbody>
            @foreach ($usuarios as $u)
                <tr>
                    <td>@if ($u->avatar)<img src="{{ $u->avatar }}" width="28" height="28" class="rounded-circle me-2" alt="" referrerpolicy="no-referrer">@endif
                        <strong>{{ $u->email }}</strong><div class="small text-secondary">{{ $u->nombre }}</div></td>
                    <td><span class="badge text-bg-{{ $u->esAdmin() ? 'warning' : 'info' }}">{{ $u->rol }}</span></td>
                    <td>{!! $u->activo ? '<span class="badge text-bg-success">activo</span>' : '<span class="badge text-bg-secondary">inactivo</span>' !!}</td>
                    <td class="small">{{ $u->ultimo_acceso_at?->format('d/m/Y H:i') ?? 'nunca' }}</td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('usuarios.edit', $u) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                        <form method="POST" action="{{ route('usuarios.destroy', $u) }}" class="d-inline" onsubmit="return confirm('¿Retirar {{ $u->email }} de la lista blanca?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>
@endsection
