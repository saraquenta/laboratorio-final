<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RegistroPasoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PasoApiController extends Controller
{
    /**
     * POST /api/v1/pasos/frame  (multipart: imagen, caseta_id, modo=continuo|manual)
     * Frame de la cámara de la app móvil → pipeline completo → paso + alerta + Pusher + Arduino.
     */
    public function frame(Request $request, RegistroPasoService $registro): JsonResponse
    {
        $datos = $request->validate([
            'imagen' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'caseta_id' => ['nullable', 'integer', 'exists:casetas,id'],
            'modo' => ['nullable', 'in:continuo,manual'],
        ]);

        return response()->json($registro->procesar(
            $request->file('imagen')->get(), $datos['caseta_id'] ?? null, $request->user(), 'movil', $datos['modo'] ?? 'manual',
        ));
    }
}
