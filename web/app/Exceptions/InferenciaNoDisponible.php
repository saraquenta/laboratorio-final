<?php

namespace App\Exceptions;

use RuntimeException;

/** El servidor de inferencia (RunPod/Colab) no respondió o devolvió un error. */
class InferenciaNoDisponible extends RuntimeException
{
    public function __construct(string $message = 'El servidor de inferencia no está disponible.', public int $estadoHttp = 503)
    {
        parent::__construct($message);
    }
}
