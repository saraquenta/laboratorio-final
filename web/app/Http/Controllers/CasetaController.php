<?php

namespace App\Http\Controllers;

use App\Models\Caseta;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CasetaController extends Controller
{
    public function index()
    {
        return view('casetas.index', [
            'casetas' => Caseta::query()
                ->withCount(['pasos', 'pasos as pasos_hoy' => fn ($q) => $q->where('detectado_at', '>=', now()->startOfDay())])
                ->withSum(['pasos as recaudado_bs' => fn ($q) => $q->where('estado_paso', 'autorizado')], 'monto_bs')
                ->orderBy('codigo')->get(),
        ]);
    }

    public function create()
    {
        return view('casetas.form', ['caseta' => new Caseta(['activa' => true])]);
    }

    public function store(Request $request)
    {
        Caseta::query()->create($this->validar($request));

        return redirect()->route('casetas.index')->with('ok', 'Caseta creada.');
    }

    public function edit(Caseta $caseta)
    {
        return view('casetas.form', ['caseta' => $caseta]);
    }

    public function update(Request $request, Caseta $caseta)
    {
        $caseta->update($this->validar($request, $caseta));

        return redirect()->route('casetas.index')->with('ok', 'Caseta actualizada.');
    }

    public function destroy(Caseta $caseta)
    {
        $caseta->delete();

        return redirect()->route('casetas.index')->with('ok', 'Caseta eliminada.');
    }

    private function validar(Request $request, ?Caseta $caseta = null): array
    {
        $request->merge(['activa' => $request->boolean('activa'), 'codigo' => mb_strtoupper(trim((string) $request->input('codigo')))]);

        return $request->validate([
            'codigo' => ['required', 'string', 'max:20', Rule::unique('casetas', 'codigo')->ignore($caseta?->id)],
            'nombre' => ['required', 'string', 'max:120'],
            'ubicacion' => ['nullable', 'string', 'max:160'],
            'carretera' => ['nullable', 'string', 'max:160'],
            'activa' => ['boolean'],
        ]);
    }
}
