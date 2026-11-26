<?php

namespace Database\Seeders;

use App\Models\Alerta;
use App\Models\Caseta;
use App\Models\Paso;
use App\Models\Vehiculo;
use App\Services\TarifaService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Registros base construidos con las 19 fotos reales de placas bolivianas
 * (public/evidencias_iniciales/bolivia_XX.jpg, ver entrenamiento/placas_bolivia_ground_truth.csv).
 *
 * Cubre los 4 escenarios que el agente debe reconocer:
 *  (a) registrados con saldo y pasos históricos      → estado 1 "Registrada y con paso"
 *  (b) registrados sin paso                          → estado 2 "Registrada sin paso"
 *  (c) registrados sin saldo (con alerta sin_saldo)  → estado 1/2 + alerta
 *  (d) placas bolivianas NO registradas (evasión)    → estado 3 "Identificada no registrada"; 5751PDE → estado 4 hasta procesarla
 * Los propietarios son datos ficticios de prueba.
 */
class VehiculoBoliviaSeeder extends Seeder
{
    /** foto, placa, categoría, ejes, marca, modelo, color, escenario, saldo inicial, vista */
    private const FOTOS = [
        ['bolivia_01.jpg', '5705KUE', 'auto', 2, 'Chery', 'Tiggo 2', 'Rojo', 'a', 180, 'posterior'],
        ['bolivia_02.jpg', '4047CKE', 'auto', 2, 'Suzuki', 'Grand Vitara', 'Gris', 'a', 220, 'frontal'],
        ['bolivia_03.jpg', '5988ZPG', 'auto', 2, 'Peugeot', '3008', 'Gris', 'a', 150, 'posterior'],
        ['bolivia_04.jpg', '5710ZXL', 'auto', 2, 'Suzuki', 'S-Presso', 'Plata', 'b', 90, 'frontal'],
        ['bolivia_05.jpg', '1534PHK', 'minibus', 2, 'Toyota', 'Hiace', 'Blanco', 'a', 300, 'frontal'],
        ['bolivia_06.jpg', '2327KFH', 'minibus', 2, 'Toyota', 'Hiace', 'Blanco', 'a', 260, 'posterior'],
        ['bolivia_07.jpg', '2504CZK', 'auto', 2, 'Nissan', 'X-Trail', 'Beige', 'a', 120, 'posterior'],
        ['bolivia_08.jpg', '5585IYY', 'minibus', 2, 'King Long', 'Kingo', 'Blanco', 'c', 0, 'posterior'],
        ['bolivia_09.jpg', '2874ABG', 'minibus', 2, 'Nissan', 'Caravan', 'Beige', 'b', 140, 'frontal'],
        ['bolivia_10.jpg', '5736TKE', 'auto', 2, 'Lada', 'Vesta Cross', 'Rojo', 'a', 110, 'posterior'],
        ['bolivia_11.jpg', '503XKE', 'auto', 2, 'Volkswagen', 'Escarabajo', 'Blanco', 'd', 0, 'posterior'],
        ['bolivia_12.jpg', '5592UTF', 'auto', 2, 'JAC', 'S3', 'Rojo', 'a', 95, 'frontal'],
        ['bolivia_13.jpg', '2164GNP', 'auto', 2, 'Nissan', 'Pathfinder', 'Blanco', 'a', 75, 'posterior'],
        ['bolivia_14.jpg', '5720DYG', 'auto', 2, 'Soueast', 'DX3', 'Azul', 'b', 60, 'posterior'],
        ['bolivia_15.jpg', '2374YSL', 'auto', 2, 'Toyota', 'Probox (taxi)', 'Blanco', 'c', 0, 'frontal'],
        ['bolivia_16.jpg', '5218IZI', 'auto', 2, 'Hyundai', 'Atos', 'Dorado', 'b', 45, 'posterior'],
        ['bolivia_17.jpg', '5239BEA', 'minibus', 2, 'King Long', 'Kingo', 'Gris', 'c', 3, 'frontal'],
        ['bolivia_18.jpg', '3620YKI', 'minibus', 2, 'Toyota', 'Hiace', 'Blanco', 'd', 0, 'posterior'],
        ['bolivia_19.jpg', '5751PDE', 'auto', 2, 'Volkswagen', 'T-Cross', 'Azul', 'd-sin-paso', 0, 'posterior'],
    ];

    /** Vehículos adicionales (sin foto) para cubrir bus, camión de 3 a 6+ ejes y moto. */
    private const EXTRA = [
        ['1203KTB', 'bus', 2, 'Volvo', 'B270F', 'Blanco/Azul', 400],
        ['1890RTX', 'bus', 3, 'Marcopolo', 'Paradiso 1200', 'Rojo', 500],
        ['3456HLD', 'camion', 3, 'Volvo', 'FH 440', 'Blanco', 650],
        ['4321GHT', 'camion', 5, 'Mercedes-Benz', 'Actros', 'Gris', 900],
        ['2930KZP', 'camion', 6, 'Scania', 'R450 + semirremolque', 'Rojo', 1200],
        ['2190BNM', 'moto', 2, 'Honda', 'XR150', 'Negro', 30],
    ];

    public function run(): void
    {
        $tarifas = app(TarifaService::class);
        $casetas = Caseta::query()->orderBy('codigo')->get();

        DB::transaction(function () use ($tarifas, $casetas) {
            $n = 0;
            foreach (self::FOTOS as [$foto, $placa, $cat, $ejes, $marca, $modelo, $color, $esc, $saldo]) {
                if (str_starts_with($esc, 'd')) {
                    continue;                                       // no registradas
                }
                $n++;
                Vehiculo::query()->firstOrCreate(['placa' => $placa], [
                    'propietario' => sprintf('Propietario de prueba %02d', $n),
                    'categoria' => $cat, 'ejes' => $ejes, 'marca' => $marca, 'modelo' => $modelo, 'color' => $color,
                    'saldo_bs' => $saldo, 'activo' => true, 'foto_referencia' => 'evidencias_iniciales/'.$foto,
                    'observaciones' => 'Registro base del seeder (foto real de placa boliviana, escenario '.$esc.').',
                ]);
            }
            foreach (self::EXTRA as $i => [$placa, $cat, $ejes, $marca, $modelo, $color, $saldo]) {
                Vehiculo::query()->firstOrCreate(['placa' => $placa], [
                    'propietario' => $cat === 'moto' ? 'Propietario de prueba 90' : 'Transportes de prueba '.($i + 1).' S.R.L.',
                    'categoria' => $cat, 'ejes' => $ejes, 'marca' => $marca, 'modelo' => $modelo, 'color' => $color,
                    'saldo_bs' => $saldo, 'activo' => true, 'observaciones' => 'Vehículo de prueba sin foto (cobertura de categorías y ejes).',
                ]);
            }

            if ($casetas->isEmpty() || Paso::query()->where('origen', 'seeder')->exists()) {
                return;                                             // idempotente: los pasos históricos se crean una sola vez
            }
            mt_srand(811);
            $ahora = now();
            foreach (self::FOTOS as $i => [$foto, $placa, $cat, $ejes, , , , $esc, , $vista]) {
                $caseta = $casetas[$i % $casetas->count()];
                $img = 'evidencias_iniciales/'.$foto;
                if ($esc === 'a') {
                    $v = Vehiculo::query()->where('placa', $placa)->first();
                    foreach ([[mt_rand(2, 6), mt_rand(7, 20)], [0, mt_rand(1, 5)]] as [$dias, $horas]) {
                        $t = $tarifas->calcular($cat, $ejes);
                        $antes = (float) $v->saldo_bs;
                        $despues = round($antes - $t['monto_bs'], 2);
                        $v->update(['saldo_bs' => $despues]);
                        $this->paso($placa, $v->id, $caseta->id, $cat, $ejes, $vista, $t['monto_bs'], $antes, $despues,
                            'autorizado', $img, $ahora->copy()->subDays($dias)->subHours($horas), $cat === 'minibus' ? mt_rand(4, 12) : mt_rand(1, 4));
                    }
                } elseif ($esc === 'c' && $placa !== '2374YSL') {
                    $v = Vehiculo::query()->where('placa', $placa)->first();
                    $t = $tarifas->calcular($cat, $ejes);
                    $p = $this->paso($placa, $v->id, $caseta->id, $cat, $ejes, $vista, $t['monto_bs'], (float) $v->saldo_bs, (float) $v->saldo_bs,
                        'sin_saldo', $img, $ahora->copy()->subHours(mt_rand(2, 30)), mt_rand(3, 10));
                    Alerta::query()->create(['paso_id' => $p->id, 'caseta_id' => $caseta->id, 'tipo' => 'sin_saldo', 'nivel' => 'alta', 'placa' => $placa,
                        'mensaje' => "Vehículo {$placa} sin saldo suficiente (saldo Bs ".number_format((float) $v->saldo_bs, 2).', tarifa Bs '.number_format($t['monto_bs'], 2).').']);
                } elseif ($esc === 'd') {
                    $t = $tarifas->calcular($cat, $ejes);
                    $p = $this->paso($placa, null, $caseta->id, $cat, $ejes, $vista, $t['monto_bs'], null, null,
                        'evasion', $img, $ahora->copy()->subHours(mt_rand(1, 20)), mt_rand(1, 6));
                    Alerta::query()->create(['paso_id' => $p->id, 'caseta_id' => $caseta->id, 'tipo' => 'evasion', 'nivel' => 'alta', 'placa' => $placa,
                        'mensaje' => "Placa {$placa} identificada pero NO registrada: posible evasión."]);
                }
            }
            // Pasos de los vehículos pesados (sin foto) para poblar el historial por categoría/ejes
            foreach (self::EXTRA as $i => [$placa, $cat, $ejes]) {
                $v = Vehiculo::query()->where('placa', $placa)->first();
                $t = $tarifas->calcular($cat, $ejes);
                $antes = (float) $v->saldo_bs;
                $v->update(['saldo_bs' => round($antes - $t['monto_bs'], 2)]);
                $this->paso($placa, $v->id, $casetas[$i % $casetas->count()]->id, $cat, $ejes, 'lateral', $t['monto_bs'], $antes,
                    round($antes - $t['monto_bs'], 2), 'autorizado', null, $ahora->copy()->subDays(mt_rand(0, 5))->subHours(mt_rand(1, 10)),
                    $cat === 'bus' ? mt_rand(15, 40) : mt_rand(1, 2), $ejes);
            }
        });
    }

    private function paso(string $placa, ?int $vehiculoId, int $casetaId, string $cat, int $ejes, string $vista, float $monto,
        ?float $antes, ?float $despues, string $estado, ?string $img, $fecha, int $pasajeros, ?int $ejesDetectados = null): Paso
    {
        return Paso::query()->create([
            'placa' => $placa, 'placa_cruda' => $placa, 'formato_bolivia' => true, 'confianza_placa' => round(mt_rand(82, 98) / 100, 3),
            'vehiculo_id' => $vehiculoId, 'caseta_id' => $casetaId, 'categoria_detectada' => $cat,
            'confianza_categoria' => round(mt_rand(75, 96) / 100, 3), 'categoria_cobrada' => $cat,
            'ejes_detectados' => $ejesDetectados, 'ejes_cobrados' => $ejes, 'vista_vehiculo' => $vista,
            'pasajeros' => $pasajeros, 'monto_bs' => $monto, 'saldo_antes_bs' => $antes, 'saldo_despues_bs' => $despues,
            'estado_paso' => $estado, 'origen' => 'seeder', 'imagen_evidencia_path' => $img,
            'datos_inferencia' => ['fuente' => 'seeder', 'nota' => $vista === 'lateral' ? '' : 'Vista '.$vista.': ejes no determinables, se cobran los ejes registrados'],
            'detectado_at' => $fecha,
        ]);
    }
}
