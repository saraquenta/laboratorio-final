<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();          // ninguna prueba sale a Internet (RunPod/Google simulados)
    }

    /** Respuesta simulada del servidor de inferencia (POST /inferir). */
    protected function inferenciaFalsa(?string $placa = '5705KUE', string $categoria = 'auto', ?int $ejes = 2, int $pasajeros = 2): array
    {
        return [
            'placa' => $placa ? ['texto' => $placa, 'texto_crudo' => $placa, 'formato_bolivia' => true, 'confianza' => 0.93, 'bbox' => [10, 10, 100, 40]] : null,
            'vehiculo' => ['categoria' => $categoria, 'confianza' => 0.9, 'area_mascara' => 0.3, 'bbox' => [0, 0, 640, 480]],
            'ejes' => $ejes,
            'vista_vehiculo' => $ejes ? 'lateral' : 'frontal/posterior',
            'keypoints' => [[100, 400, 0.9], [500, 400, 0.9]],
            'llantas_detalle' => [],
            'pasajeros' => ['conteo' => $pasajeros, 'confianza_promedio' => 0.8],
            'imagen_anotada_base64' => 'data:image/jpeg;base64,'.base64_encode('jpeg-falso'),
            'latencia_ms' => 120.5,
        ];
    }

    protected function imagenFalsa(): \Illuminate\Http\UploadedFile
    {
        // Foto real de placa boliviana (no requiere la extensión GD)
        return \Illuminate\Http\UploadedFile::fake()->createWithContent('frame.jpg', file_get_contents(public_path('evidencias_iniciales/bolivia_01.jpg')));
    }
}
