<?php

namespace App\Http\Controllers;

use App\Services\AgentePeajeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function index()
    {
        return view('chat.index');
    }

    public function mensaje(Request $request, AgentePeajeService $agente): JsonResponse
    {
        $datos = $request->validate([
            'mensaje' => ['nullable', 'string', 'max:1000'],
            'imagen' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
            'historial' => ['nullable', 'string', 'max:8000'],
        ]);
        $historial = json_decode($datos['historial'] ?? '[]', true);

        return response()->json($agente->responder(
            (string) ($datos['mensaje'] ?? ''),
            $request->hasFile('imagen') ? $request->file('imagen')->get() : null,
            $request->user(),
            is_array($historial) ? $historial : [],
        ));
    }
}
