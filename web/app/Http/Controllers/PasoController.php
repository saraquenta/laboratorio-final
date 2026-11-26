<?php

namespace App\Http\Controllers;

use App\Models\Caseta;
use App\Models\Paso;
use App\Services\PlacaService;
use Illuminate\Http\Request;

class PasoController extends Controller
{
    public function index(Request $request)
    {
        $placa = PlacaService::limpiar($request->query('placa'));
        $pasos = Paso::query()->with('caseta', 'vehiculo')
            ->when($placa !== '', fn ($q) => $q->where('placa', 'like', '%'.$placa.'%'))
            ->when($request->query('estado'), fn ($q, $e) => $q->where('estado_paso', $e))
            ->when($request->query('caseta_id'), fn ($q, $c) => $q->where('caseta_id', $c))
            ->when($request->query('desde'), fn ($q, $d) => $q->where('detectado_at', '>=', $d.' 00:00:00'))
            ->when($request->query('hasta'), fn ($q, $h) => $q->where('detectado_at', '<=', $h.' 23:59:59'))
            ->latest('detectado_at')
            ->paginate(20)->withQueryString();

        return view('pasos.index', [
            'pasos' => $pasos, 'placa' => $placa, 'estados' => Paso::ESTADOS,
            'casetas' => Caseta::query()->orderBy('codigo')->get(),
        ]);
    }

    public function show(Paso $paso)
    {
        $paso->load('caseta', 'vehiculo', 'alertas');

        return response()->json($paso->resumen() + [
            'datos_inferencia' => $paso->datos_inferencia,
            'vehiculo' => $paso->vehiculo?->only(['placa', 'categoria', 'ejes', 'marca', 'modelo', 'color', 'saldo_bs']),
            'alertas' => $paso->alertas->map->resumen(),
            'saldo_antes_bs' => $paso->saldo_antes_bs,
        ]);
    }
}
