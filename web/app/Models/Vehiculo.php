<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehiculo extends Model
{
    use HasFactory;

    protected $fillable = [
        'placa', 'propietario', 'categoria', 'ejes', 'marca', 'modelo', 'color',
        'saldo_bs', 'activo', 'foto_referencia', 'observaciones',
    ];

    protected function casts(): array
    {
        return ['saldo_bs' => 'decimal:2', 'ejes' => 'integer', 'activo' => 'boolean'];
    }

    public function setPlacaAttribute($valor): void
    {
        $this->attributes['placa'] = \App\Services\PlacaService::limpiar((string) $valor);
    }

    public function pasos(): HasMany
    {
        return $this->hasMany(Paso::class);
    }
}
