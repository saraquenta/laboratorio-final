<?php

namespace App\Http\Controllers;

use App\Models\Tarifa;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TarifaController extends Controller
{
    public function index()
    {
        return view('tarifas.index', [
            'tarifas' => Tarifa::query()->orderByRaw("CASE categoria WHEN 'moto' THEN 1 WHEN 'auto' THEN 2 WHEN 'minibus' THEN 3 WHEN 'bus' THEN 4 ELSE 5 END")->orderBy('ejes')->get(),
            'categorias' => Tarifa::ETIQUETAS,
        ]);
    }

    public function create()
    {
        return view('tarifas.form', ['tarifa' => new Tarifa(['ejes' => 2, 'activa' => true]), 'categorias' => Tarifa::ETIQUETAS]);
    }

    public function store(Request $request)
    {
        Tarifa::query()->create($this->validar($request));

        return redirect()->route('tarifas.index')->with('ok', 'Tarifa creada.');
    }

    public function edit(Tarifa $tarifa)
    {
        return view('tarifas.form', ['tarifa' => $tarifa, 'categorias' => Tarifa::ETIQUETAS]);
    }

    public function update(Request $request, Tarifa $tarifa)
    {
        $tarifa->update($this->validar($request, $tarifa));

        return redirect()->route('tarifas.index')->with('ok', 'Tarifa actualizada.');
    }

    public function destroy(Tarifa $tarifa)
    {
        $tarifa->delete();

        return redirect()->route('tarifas.index')->with('ok', 'Tarifa eliminada.');
    }

    private function validar(Request $request, ?Tarifa $tarifa = null): array
    {
        $request->merge(['activa' => $request->boolean('activa')]);

        return $request->validate([
            'categoria' => ['required', Rule::in(Tarifa::CATEGORIAS)],
            'ejes' => ['required', 'integer', 'between:2,6',
                Rule::unique('tarifas')->where(fn ($q) => $q->where('categoria', $request->input('categoria')))->ignore($tarifa?->id)],
            'monto_bs' => ['required', 'numeric', 'between:0,10000'],
            'descripcion' => ['nullable', 'string', 'max:200'],
            'activa' => ['boolean'],
        ], ['ejes.unique' => 'Ya existe una tarifa para esa categoría y número de ejes.']);
    }
}
