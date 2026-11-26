<?php

namespace Database\Seeders;

use App\Models\Caseta;
use Illuminate\Database\Seeder;

class CasetaSeeder extends Seeder
{
    public function run(): void
    {
        $casetas = [
            ['codigo' => 'CAS-01', 'nombre' => 'Peaje Senkata', 'ubicacion' => 'El Alto, La Paz', 'carretera' => 'Ruta 1 · Autopista La Paz – Oruro'],
            ['codigo' => 'CAS-02', 'nombre' => 'Peaje Achica Arriba', 'ubicacion' => 'Provincia Aroma, La Paz', 'carretera' => 'Ruta 1 · La Paz – Oruro'],
            ['codigo' => 'CAS-03', 'nombre' => 'Peaje Río Seco', 'ubicacion' => 'El Alto, La Paz', 'carretera' => 'Ruta 2 · El Alto – Copacabana'],
            ['codigo' => 'CAS-04', 'nombre' => 'Peaje Urujara', 'ubicacion' => 'La Paz', 'carretera' => 'Ruta 3 · La Paz – Yungas'],
        ];
        foreach ($casetas as $c) {
            Caseta::query()->firstOrCreate(['codigo' => $c['codigo']], $c + ['activa' => true]);
        }
    }
}
