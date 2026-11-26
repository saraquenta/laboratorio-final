<?php

namespace App\Http\Controllers;

use App\Models\Evidencia;

class EvidenciaController extends Controller
{
    public function show(Evidencia $evidencia)
    {
        return response(base64_decode($evidencia->contenido_base64), 200, [
            'Content-Type' => $evidencia->mime,
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
