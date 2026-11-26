<?php

namespace App\Services;

use App\Models\Alerta;
use App\Models\Paso;
use Illuminate\Support\Facades\Log;

/**
 * Emite eventos a Pusher sin romper nunca el flujo principal: si Pusher no está configurado
 * o falla la red, el paso se registra igual y el error queda en el log.
 */
class TiempoReal
{
    public static function emitir(object $evento): void
    {
        try {
            broadcast($evento);
        } catch (\Throwable $e) {
            Log::warning('No se pudo emitir el evento en tiempo real: '.$e->getMessage());
        }
    }

    public static function contadores(): array
    {
        $hoy = now()->startOfDay();
        $pasosHoy = Paso::query()->where('detectado_at', '>=', $hoy);

        return [
            'pasos_hoy' => (clone $pasosHoy)->count(),
            'recaudacion_hoy_bs' => round((float) (clone $pasosHoy)->where('estado_paso', 'autorizado')->sum('monto_bs'), 2),
            'alertas_activas' => Alerta::query()->where('atendida', false)->count(),
            'pasajeros_hoy' => (int) (clone $pasosHoy)->sum('pasajeros'),
        ];
    }
}
