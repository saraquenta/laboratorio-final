<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Lista blanca de cuentas Google autorizadas (solo administrador). */
class UsuarioController extends Controller
{
    public function index()
    {
        return view('usuarios.index', ['usuarios' => Usuario::query()->orderBy('rol')->orderBy('email')->get()]);
    }

    public function create()
    {
        return view('usuarios.form', ['usuario' => new Usuario(['rol' => Usuario::ROL_OPERADOR, 'activo' => true])]);
    }

    public function store(Request $request)
    {
        Usuario::query()->create($this->validar($request));

        return redirect()->route('usuarios.index')->with('ok', 'Cuenta agregada a la lista blanca.');
    }

    public function edit(Usuario $usuario)
    {
        return view('usuarios.form', ['usuario' => $usuario]);
    }

    public function update(Request $request, Usuario $usuario)
    {
        $datos = $this->validar($request, $usuario);
        if ($this->esProtegido($usuario) && ($datos['rol'] !== Usuario::ROL_ADMIN || ! $datos['activo'])) {
            return back()->with('error', 'La cuenta del docente debe permanecer como administrador activo.');
        }
        if ($usuario->is($request->user()) && ! $datos['activo']) {
            return back()->with('error', 'No puede desactivar su propia cuenta.');
        }
        $usuario->update($datos);

        return redirect()->route('usuarios.index')->with('ok', 'Usuario actualizado.');
    }

    public function destroy(Request $request, Usuario $usuario)
    {
        if ($this->esProtegido($usuario) || $usuario->is($request->user())) {
            return back()->with('error', 'Esta cuenta no se puede eliminar.');
        }
        $usuario->tokens()->delete();
        $usuario->delete();

        return redirect()->route('usuarios.index')->with('ok', 'Cuenta retirada de la lista blanca.');
    }

    private function esProtegido(Usuario $usuario): bool
    {
        return $usuario->email === mb_strtolower(config('peaje.docente_email'));
    }

    private function validar(Request $request, ?Usuario $usuario = null): array
    {
        $request->merge(['activo' => $request->boolean('activo'), 'email' => mb_strtolower(trim((string) $request->input('email')))]);

        return $request->validate([
            'email' => ['required', 'email', 'max:160', Rule::unique('usuarios', 'email')->ignore($usuario?->id)],
            'nombre' => ['nullable', 'string', 'max:120'],
            'rol' => ['required', Rule::in(Usuario::ROLES)],
            'activo' => ['boolean'],
        ]);
    }
}
