<?php

namespace App\Http\Controllers;

use App\Events\AlertaAtendida;
use App\Models\Alerta;
use App\Services\PlacaService;
use App\Services\TiempoReal;
use Illuminate\Http\Request;

class AlertaController extends Controller
{
    public function index(Request $request)
    {
        $placa = PlacaService::limpiar($request->query('placa'));
        $soloActivas = $request->query('ver', 'activas') === 'activas';
        $alertas = Alerta::query()->with('caseta', 'paso', 'atendidaPor')
            ->when($soloActivas, fn ($q) => $q->where('atendida', false))
            ->when($placa !== '', fn ($q) => $q->where('placa', $placa))
            ->latest()->paginate(20)->withQueryString();

        return view('alertas.index', ['alertas' => $alertas, 'soloActivas' => $soloActivas, 'placa' => $placa,
            'activas' => Alerta::query()->where('atendida', false)->count()]);
    }

    public function atender(Request $request, Alerta $alerta)
    {
        if (! $alerta->atendida) {
            $alerta->update(['atendida' => true, 'atendida_por' => $request->user()->id, 'atendida_at' => now()]);
            TiempoReal::emitir(new AlertaAtendida($alerta->id, Alerta::query()->where('atendida', false)->count()));
        }
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'alertas_activas' => Alerta::query()->where('atendida', false)->count()]);
        }

        return back()->with('ok', 'Alerta marcada como atendida.');
    }
}
