<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AgentePeajeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgenteApiController extends Controller
{
    /** POST /api/v1/agente/chat (mensaje y/o imagen; historial opcional como JSON) */
    public function chat(Request $request, AgentePeajeService $agente): JsonResponse
    {
        $datos = $request->validate([
            'mensaje' => ['nullable', 'string', 'max:1000'],
            'imagen' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
            'historial' => ['nullable'],
        ]);
        $historial = $datos['historial'] ?? [];
        if (is_string($historial)) {
            $historial = json_decode($historial, true) ?: [];
        }
        $r = $agente->responder((string) ($datos['mensaje'] ?? ''),
            $request->hasFile('imagen') ? $request->file('imagen')->get() : null, $request->user(), (array) $historial);
        // URLs absolutas para la app móvil
        $r['referencias'] = array_map(fn ($ref) => $ref + ['url_absoluta' => url($ref['url'])], $r['referencias']);

        return response()->json($r);
    }
}
