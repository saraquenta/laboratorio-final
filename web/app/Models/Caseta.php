<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Caseta extends Model
{
    use HasFactory;

    protected $fillable = ['codigo', 'nombre', 'ubicacion', 'carretera', 'activa'];

    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }

    public function pasos(): HasMany
    {
        return $this->hasMany(Paso::class);
    }
}
