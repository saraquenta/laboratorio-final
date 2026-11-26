<?php

namespace App\Http\Controllers;

use App\Models\Alerta;
use App\Models\Caseta;
use App\Models\Paso;
use App\Services\RegistroPasoService;
use App\Services\TiempoReal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pestaña GENERAL: objetivo completo del sistema en tiempo real (M1+M2+M3+M4). */
class PanelController extends Controller
{
    public function index()
    {
        return view('panel.index', [
            'contadores' => TiempoReal::contadores(),
            'feed' => Paso::query()->with('caseta')->latest('detectado_at')->take(12)->get()->map->resumen(),
            'alertas' => Alerta::query()->with('caseta', 'paso')->where('atendida', false)->latest()->take(6)->get()->map->resumen(),
            'casetas' => Caseta::query()->where('activa', true)->orderBy('codigo')->get(),
            'fotos' => ModeloController::fotosIniciales(),
        ]);
    }

    public function datos(): JsonResponse
    {
        return response()->json([
            'contadores' => TiempoReal::contadores(),
            'feed' => Paso::query()->with('caseta')->latest('detectado_at')->take(12)->get()->map->resumen(),
        ]);
    }

    /** Probador rápido del pipeline completo: registra un paso real, dispara Pusher y el Arduino. */
    public function procesar(Request $request, RegistroPasoService $registro): JsonResponse
    {
        $datos = $request->validate([
            'imagen' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
            'caseta_id' => ['nullable', 'integer', 'exists:casetas,id'],
        ]);
        $resultado = $registro->procesar($request->file('imagen')->get(), $datos['caseta_id'] ?? null,
            $request->user(), 'web', 'manual');

        return response()->json($resultado);
    }
}
