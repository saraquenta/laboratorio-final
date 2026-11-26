<?php

namespace Database\Seeders;

use App\Models\Tarifa;
use Illuminate\Database\Seeder;

/**
 * Tarifas de referencia en Bolivianos (Bs), escala tipo ABC: livianos < minibús < bus < camión,
 * y a más ejes, mayor tarifa (desgaste del pavimento). La fila de 6 ejes aplica a "6 o más".
 */
class TarifaSeeder extends Seeder
{
    public function run(): void
    {
        $tabla = [
            'moto' => [2 => 2.00],
            'auto' => [2 => 6.00, 3 => 10.00, 4 => 14.00],
            'minibus' => [2 => 8.00, 3 => 12.00],
            'bus' => [2 => 15.00, 3 => 22.00, 4 => 30.00],
            'camion' => [2 => 20.00, 3 => 30.00, 4 => 40.00, 5 => 50.00, 6 => 60.00],
        ];
        $desc = [
            'moto' => 'Motocicleta',
            'auto' => 'Auto particular / vagoneta (3-4 ejes: con remolque)',
            'minibus' => 'Minibús de transporte público',
            'bus' => 'Bus interprovincial / interdepartamental',
            'camion' => 'Camión de carga',
        ];
        foreach ($tabla as $categoria => $porEjes) {
            foreach ($porEjes as $ejes => $monto) {
                Tarifa::query()->firstOrCreate(['categoria' => $categoria, 'ejes' => $ejes], [
                    'monto_bs' => $monto,
                    'descripcion' => $desc[$categoria].($ejes >= 6 ? ' · 6 o más ejes' : " · {$ejes} ejes"),
                    'activa' => true,
                ]);
            }
        }
    }
}
