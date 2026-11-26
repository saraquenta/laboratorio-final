<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Configuracion extends Model
{
    protected $table = 'configuraciones';

    protected $fillable = ['clave', 'valor', 'descripcion', 'es_secreto'];

    protected function casts(): array
    {
        return ['es_secreto' => 'boolean'];
    }
}
