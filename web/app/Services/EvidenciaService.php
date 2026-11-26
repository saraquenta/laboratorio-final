<?php

namespace App\Services;

use App\Models\Evidencia;

class EvidenciaService
{
    /**
     * Guarda una imagen anotada ("data:image/jpeg;base64,...") y devuelve su ruta pública relativa.
     * Solo se guarda la imagen ANOTADA del servidor (personas difuminadas), nunca recortes de rostros.
     */
    public function guardarDataUri(?string $dataUri): ?string
    {
        if (! $dataUri || ! preg_match('#^data:(image/(?:jpeg|png|webp));base64,(.+)$#s', $dataUri, $m)) {
            return null;
        }
        $bytes = (int) (strlen($m[2]) * 3 / 4);
        if ($bytes > 6 * 1024 * 1024) {
            return null;
        }
        $evidencia = Evidencia::query()->create(['mime' => $m[1], 'contenido_base64' => $m[2], 'bytes' => $bytes]);

        return 'evidencias/'.$evidencia->id;
    }
}
