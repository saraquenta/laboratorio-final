<?php

namespace Database\Seeders;

use App\Models\Configuracion;
use App\Services\ConfiguracionService;
use Illuminate\Database\Seeder;

/** Crea las claves vacías (vacío = usar el .env); nunca pisa lo que el administrador guardó en el panel. */
class ConfiguracionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (ConfiguracionService::CLAVES as $clave => $meta) {
            Configuracion::query()->firstOrCreate(['clave' => $clave], [
                'valor' => null, 'descripcion' => $meta['descripcion'], 'es_secreto' => $meta['secreto'],
            ]);
        }
    }
}
