<?php

namespace App\Services;

use App\Events\AlertaCreada;
use App\Events\InferenciaIniciada;
use App\Events\PasoRegistrado;
use App\Models\Alerta;
use App\Models\Caseta;
use App\Models\Paso;
use App\Models\Usuario;
use App\Models\Vehiculo;
use Illuminate\Support\Facades\DB;

/**
 * Pipeline completo de un paso por la caseta:
 *  inferencia M1+M2+M3+M4 → normalizar placa → buscar vehículo → tarifa (categoría + ejes)
 *  → descontar saldo → guardar evidencia anotada → paso + alerta → Pusher (panel + Arduino).
 *
 * Modos:
 *  - "manual":   captura puntual (web / botón de la app). Siempre registra si hay vehículo o placa.
 *  - "continuo": frames de video 2-5 fps desde la app. Solo registra cuando lee una placa boliviana válida,
 *                y nunca duplica la misma placa en la misma caseta dentro de la ventana anti-duplicado.
 */
class RegistroPasoService
{
    public function __construct(
        private InferenciaService $inferencia,
        private TarifaService $tarifas,
        private EvidenciaService $evidencias,
    ) {
    }

    public function procesar(string $bytes, ?int $casetaId, ?Usuario $usuario, string $origen = 'web', string $modo = 'manual'): array
    {
        $caseta = $casetaId ? Caseta::query()->find($casetaId) : null;
        TiempoReal::emitir(new InferenciaIniciada($caseta?->nombre, $origen));

        $r = $this->inferencia->inferir('general', $bytes);            // lanza InferenciaNoDisponible

        $placaJson = $r['placa'] ?? null;
        [$placa, $valida] = PlacaService::normalizar($placaJson['texto'] ?? null);
        $placa = $placa !== '' ? $placa : null;
        $vehiculoJson = $r['vehiculo'] ?? null;
        $resumenInferencia = $this->resumenInferencia($r, $placa, $valida);

        if (! $vehiculoJson && ! $placa) {
            return ['registrado' => false, 'motivo' => 'No se detectó ningún vehículo ni placa en la imagen.',
                'senal_arduino' => 'I', 'inferencia' => $resumenInferencia];
        }
        if ($modo === 'continuo' && ! $valida) {
            return ['registrado' => false, 'motivo' => 'Esperando una placa boliviana legible…',
                'senal_arduino' => 'B', 'inferencia' => $resumenInferencia];
        }

        // Anti-duplicado: la misma placa en la misma caseta dentro de la ventana no se cobra dos veces
        if ($valida) {
            $ventana = $modo === 'continuo' ? config('peaje.ventana_duplicado_segundos', 60) : 15;
            $previo = Paso::query()->where('placa', $placa)->where('caseta_id', $caseta?->id)
                ->where('detectado_at', '>=', now()->subSeconds($ventana))->latest('detectado_at')->first();
            if ($previo) {
                return ['registrado' => false, 'duplicado' => true,
                    'motivo' => "La placa {$placa} ya fue registrada hace menos de {$ventana} s en esta caseta.",
                    'paso' => $previo->load('caseta')->resumen(), 'senal_arduino' => $previo->senal_arduino,
                    'inferencia' => $resumenInferencia];
            }
        }

        $vehiculo = $valida ? Vehiculo::query()->where('placa', $placa)->first() : null;
        $categoriaDetectada = $vehiculoJson['categoria'] ?? null;
        $categoria = $categoriaDetectada ?? $vehiculo?->categoria ?? TarifaService::CATEGORIA_POR_DEFECTO;
        $ejesDetectados = isset($r['ejes']) && $r['ejes'] !== null ? (int) $r['ejes'] : null;
        // En vista frontal/posterior (ejes = null) se usan los ejes registrados del vehículo o la tarifa base (2 ejes)
        $ejes = $ejesDetectados ?? $vehiculo?->ejes ?? 2;
        $tarifa = $this->tarifas->calcular($categoria, $ejes);
        $imagen = $this->evidencias->guardarDataUri($r['imagen_anotada_base64'] ?? null);

        [$paso, $alerta] = DB::transaction(function () use ($vehiculo, $placa, $valida, $placaJson, $caseta, $usuario,
            $categoriaDetectada, $vehiculoJson, $tarifa, $ejesDetectados, $r, $origen, $imagen, $resumenInferencia) {
            $saldoAntes = null;
            $saldoDespues = null;
            $monto = $tarifa['monto_bs'];
            if (! $valida) {
                $estado = 'placa_ilegible';
            } elseif (! $vehiculo || ! $vehiculo->activo) {
                $estado = 'evasion';
            } else {
                $vehiculo = Vehiculo::query()->lockForUpdate()->find($vehiculo->id);
                $saldoAntes = (float) $vehiculo->saldo_bs;
                if ($saldoAntes + 1e-9 >= $monto) {
                    $estado = 'autorizado';
                    $saldoDespues = round($saldoAntes - $monto, 2);
                    $vehiculo->update(['saldo_bs' => $saldoDespues]);
                } else {
                    $estado = 'sin_saldo';
                    $saldoDespues = $saldoAntes;
                }
            }
            $paso = Paso::query()->create([
                'placa' => $placa,
                'placa_cruda' => mb_substr((string) ($placaJson['texto_crudo'] ?? $placaJson['texto'] ?? ''), 0, 30) ?: null,
                'formato_bolivia' => $valida,
                'confianza_placa' => $placaJson['confianza'] ?? null,
                'vehiculo_id' => $vehiculo?->id,
                'caseta_id' => $caseta?->id,
                'usuario_id' => $usuario?->id,
                'categoria_detectada' => $categoriaDetectada,
                'confianza_categoria' => $vehiculoJson['confianza'] ?? null,
                'categoria_cobrada' => $tarifa['categoria'],
                'ejes_detectados' => $ejesDetectados,
                'ejes_cobrados' => $tarifa['ejes'],
                'vista_vehiculo' => $r['vista_vehiculo'] ?? null,
                'pasajeros' => $r['pasajeros']['conteo'] ?? null,
                'monto_bs' => $estado === 'autorizado' ? $monto : ($estado === 'placa_ilegible' ? 0 : $monto),
                'saldo_antes_bs' => $saldoAntes,
                'saldo_despues_bs' => $saldoDespues,
                'estado_paso' => $estado,
                'origen' => $origen,
                'imagen_evidencia_path' => $imagen,
                'latencia_ms' => $r['latencia_ms'] ?? null,
                'datos_inferencia' => $resumenInferencia + ['tarifa_detalle' => $tarifa['detalle']],
                'detectado_at' => now(),
            ]);
            $alerta = match ($estado) {
                'evasion' => ['evasion', 'alta', $vehiculo && ! $vehiculo->activo
                    ? "Vehículo {$placa} INACTIVO intentó pasar."
                    : "Placa {$placa} identificada pero NO registrada: posible evasión."],
                'sin_saldo' => ['sin_saldo', 'alta', "Vehículo {$placa} sin saldo suficiente (saldo Bs ".number_format((float) $saldoAntes, 2).', tarifa Bs '.number_format($monto, 2).').'],
                'placa_ilegible' => ['placa_ilegible', 'media', 'Vehículo detectado con placa ilegible o fuera del formato boliviano'.($placa ? " (lectura: {$placa})" : '').'.'],
                default => null,
            };
            $modeloAlerta = null;
            if ($alerta) {
                $modeloAlerta = Alerta::query()->create([
                    'paso_id' => $paso->id, 'caseta_id' => $caseta?->id, 'tipo' => $alerta[0], 'nivel' => $alerta[1],
                    'placa' => $placa, 'mensaje' => $alerta[2],
                ]);
            }

            return [$paso, $modeloAlerta];
        });

        $paso->load('caseta');
        $resumen = $paso->resumen();
        $contadores = TiempoReal::contadores();
        TiempoReal::emitir(new PasoRegistrado($resumen, $contadores));
        if ($alerta) {
            TiempoReal::emitir(new AlertaCreada($alerta->load('paso', 'caseta')->resumen(), $contadores['alertas_activas']));
        }

        return [
            'registrado' => true,
            'paso' => $resumen,
            'alerta' => $alerta?->resumen(),
            'tarifa' => $tarifa,
            'vehiculo_registrado' => $vehiculo ? [
                'placa' => $vehiculo->placa, 'categoria' => $vehiculo->categoria, 'ejes' => $vehiculo->ejes,
                'marca' => $vehiculo->marca, 'modelo' => $vehiculo->modelo, 'saldo_bs' => (float) $vehiculo->fresh()->saldo_bs,
            ] : null,
            'senal_arduino' => $paso->senal_arduino,
            'contadores' => $contadores,
            'inferencia' => $resumenInferencia,
            'imagen_anotada_url' => $paso->imagen_url,
        ];
    }

    /** Resultado de la inferencia sin la imagen base64 (para guardar en BD y responder a la app). */
    private function resumenInferencia(array $r, ?string $placa, bool $valida): array
    {
        return [
            'placa' => $r['placa'] ?? null,
            'placa_normalizada' => $placa,
            'formato_bolivia' => $valida,
            'vehiculo' => $r['vehiculo'] ?? null,
            'ejes' => $r['ejes'] ?? null,
            'vista_vehiculo' => $r['vista_vehiculo'] ?? null,
            'nota_ejes' => $r['nota_ejes'] ?? null,
            'keypoints' => $r['keypoints'] ?? [],
            'pasajeros' => $r['pasajeros'] ?? null,
            'fuentes_modelos' => $r['fuentes_modelos'] ?? null,
            'latencia_ms' => $r['latencia_ms'] ?? null,
        ];
    }
}
