<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Paso;
use App\Models\Vehiculo;
use App\Services\AgentePeajeService;
use App\Services\PlacaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlacaApiController extends Controller
{
    /** POST /api/v1/placas/consultar { "placa": "57O5KUE" } → 4 estados + sugerencias OCR + referencias. */
    public function consultar(Request $request, AgentePeajeService $agente): JsonResponse
    {
        $datos = $request->validate(['placa' => ['required', 'string', 'max:20']]);

        return response()->json($agente->consultarPlaca($datos['placa']));
    }

    /** POST /api/v1/placas/consultar-imagen (multipart: imagen) → M1 en RunPod → consulta. */
    public function consultarImagen(Request $request, AgentePeajeService $agente): JsonResponse
    {
        $request->validate(['imagen' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:12288']]);

        return response()->json($agente->consultarImagen($request->file('imagen')->get()));
    }

    /** GET /api/v1/placas/{placa}/historial */
    public function historial(string $placa): JsonResponse
    {
        [$normalizada] = PlacaService::normalizar($placa);
        $vehiculo = Vehiculo::query()->where('placa', $normalizada)->first();
        $pasos = Paso::query()->with('caseta')->where('placa', $normalizada)->latest('detectado_at')->take(100)->get();

        return response()->json([
            'placa' => $normalizada,
            'registrada' => (bool) $vehiculo,
            'vehiculo' => $vehiculo?->only(['placa', 'categoria', 'ejes', 'marca', 'modelo', 'color', 'saldo_bs', 'activo']),
            'total_pasos' => $pasos->count(),
            'pasos' => $pasos->map->resumen(),
            'referencias' => [['titulo' => "Historial de {$normalizada}", 'url' => url('/pasos?placa='.$normalizada)]],
        ]);
    }
}
