<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Imagen anotada de un paso, guardada en la BD para que sobreviva a los redeploys de Render
 * (el disco del contenedor es efímero) y se incluya en la exportación de la BD.
 */
class Evidencia extends Model
{
    protected $fillable = ['mime', 'contenido_base64', 'bytes'];

    protected $hidden = ['contenido_base64'];
}
