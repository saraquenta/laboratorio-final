<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeder idempotente: puede ejecutarse en cada despliegue de Render sin duplicar datos
 * ni sobrescribir lo que los administradores editaron desde el panel.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            UsuarioSeeder::class,
            CasetaSeeder::class,
            TarifaSeeder::class,
            ConfiguracionSeeder::class,
            VehiculoBoliviaSeeder::class,
        ]);
    }
}
