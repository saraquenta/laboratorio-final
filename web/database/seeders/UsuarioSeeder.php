<?php

namespace Database\Seeders;

use App\Models\Usuario;
use Illuminate\Database\Seeder;

/** Lista blanca inicial: el docente (administrador, SIEMPRE activo) + ADMIN_EMAIL + OPERADOR_EMAILS. */
class UsuarioSeeder extends Seeder
{
    public function run(): void
    {
        $docente = mb_strtolower(config('peaje.docente_email'));
        Usuario::query()->updateOrCreate(['email' => $docente], [
            'nombre' => 'Ing. Alvaro Pinto Mamani (docente)',
            'rol' => Usuario::ROL_ADMIN,
            'activo' => true,
        ]);

        $admin = mb_strtolower(trim((string) config('peaje.admin_email')));
        if ($admin !== '' && filter_var($admin, FILTER_VALIDATE_EMAIL)) {
            $u = Usuario::query()->firstOrNew(['email' => $admin]);
            $u->fill(['rol' => Usuario::ROL_ADMIN, 'activo' => true, 'nombre' => $u->nombre ?: 'Administrador del sistema'])->save();
        }

        foreach (config('peaje.operador_emails', []) as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                Usuario::query()->firstOrCreate(['email' => mb_strtolower($email)], ['rol' => Usuario::ROL_OPERADOR, 'activo' => true, 'nombre' => 'Operador de caseta']);
            }
        }
    }
}
