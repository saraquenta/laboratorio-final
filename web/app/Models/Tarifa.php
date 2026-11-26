<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tarifa extends Model
{
    use HasFactory;

    public const CATEGORIAS = ['moto', 'auto', 'minibus', 'bus', 'camion'];

    public const ETIQUETAS = [
        'moto' => 'Motocicleta',
        'auto' => 'Auto particular',
        'minibus' => 'Minibús',
        'bus' => 'Bus',
        'camion' => 'Camión',
    ];

    protected $fillable = ['categoria', 'ejes', 'monto_bs', 'descripcion', 'activa'];

    protected function casts(): array
    {
        return ['monto_bs' => 'decimal:2', 'ejes' => 'integer', 'activa' => 'boolean'];
    }

    public function getEtiquetaEjesAttribute(): string
    {
        return $this->ejes >= 6 ? '6 o más' : (string) $this->ejes;
    }
}
