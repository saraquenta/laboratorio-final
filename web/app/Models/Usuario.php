<?php

namespace App\Models;

use Database\Factories\UsuarioFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Usuario de la lista blanca. Solo inicia sesión con Google (no tiene contraseña).
 */
class Usuario extends Authenticatable
{
    /** @use HasFactory<UsuarioFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROL_ADMIN = 'administrador';
    public const ROL_OPERADOR = 'operador';
    public const ROLES = [self::ROL_ADMIN, self::ROL_OPERADOR];

    protected $table = 'usuarios';

    protected $fillable = ['nombre', 'email', 'google_id', 'avatar', 'rol', 'activo', 'ultimo_acceso_at'];

    protected $hidden = ['remember_token', 'google_id'];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'ultimo_acceso_at' => 'datetime',
        ];
    }

    public function esAdmin(): bool
    {
        return $this->rol === self::ROL_ADMIN;
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function setEmailAttribute($valor): void
    {
        $this->attributes['email'] = mb_strtolower(trim((string) $valor));
    }

    public function resumen(): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'email' => $this->email,
            'rol' => $this->rol,
            'avatar' => $this->avatar,
            'activo' => $this->activo,
        ];
    }
}
