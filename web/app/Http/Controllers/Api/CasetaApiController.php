<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alerta;
use App\Models\Caseta;
use App\Models\Paso;
use Illuminate\Http\JsonResponse;

class CasetaApiController extends Controller
{
    /** GET /api/v1/casetas (selector de la app móvil) */
    public function index(): JsonResponse
    {
        return response()->json(['casetas' => Caseta::query()->where('activa', true)->orderBy('codigo')
            ->get(['id', 'codigo', 'nombre', 'ubicacion', 'carretera'])]);
    }

    /** GET /api/v1/casetas/{id}/resumen */
    public function resumen(Caseta $caseta): JsonResponse
    {
        $hoy = Paso::query()->where('caseta_id', $caseta->id)->where('detectado_at', '>=', now()->startOfDay());

        return response()->json([
            'caseta' => $caseta->only(['id', 'codigo', 'nombre', 'ubicacion', 'carretera', 'activa']),
            'hoy' => [
                'pasos' => (clone $hoy)->count(),
                'recaudacion_bs' => round((float) (clone $hoy)->where('estado_paso', 'autorizado')->sum('monto_bs'), 2),
                'pasajeros' => (int) (clone $hoy)->sum('pasajeros'),
                'por_estado' => (clone $hoy)->selectRaw('estado_paso, count(*) as n')->groupBy('estado_paso')->pluck('n', 'estado_paso'),
                'por_categoria' => (clone $hoy)->selectRaw('categoria_cobrada, count(*) as n')->groupBy('categoria_cobrada')->pluck('n', 'categoria_cobrada'),
            ],
            'alertas_activas' => Alerta::query()->where('caseta_id', $caseta->id)->where('atendida', false)->count(),
            'ultimos_pasos' => Paso::query()->with('caseta')->where('caseta_id', $caseta->id)->latest('detectado_at')->take(10)->get()->map->resumen(),
        ]);
    }
}
