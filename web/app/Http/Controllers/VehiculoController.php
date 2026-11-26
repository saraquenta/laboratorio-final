<?php

namespace App\Http\Controllers;

use App\Models\Tarifa;
use App\Models\Vehiculo;
use App\Services\PlacaService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VehiculoController extends Controller
{
    public function index(Request $request)
    {
        $buscar = trim((string) $request->query('buscar', ''));
        $limpia = PlacaService::limpiar($buscar);
        $vehiculos = Vehiculo::query()
            ->withCount('pasos')
            ->when($buscar !== '', fn ($q) => $q->where(function ($q) use ($buscar, $limpia) {
                $q->where('placa', 'like', '%'.($limpia ?: $buscar).'%')
                    ->orWhere('propietario', 'like', '%'.$buscar.'%')
                    ->orWhere('marca', 'like', '%'.$buscar.'%');
            }))
            ->when($request->query('categoria'), fn ($q, $c) => $q->where('categoria', $c))
            ->orderBy('placa')
            ->paginate(15)->withQueryString();

        return view('vehiculos.index', ['vehiculos' => $vehiculos, 'buscar' => $buscar, 'categorias' => Tarifa::ETIQUETAS]);
    }

    public function create()
    {
        return view('vehiculos.form', ['vehiculo' => new Vehiculo(['categoria' => 'auto', 'ejes' => 2, 'activo' => true]), 'categorias' => Tarifa::ETIQUETAS]);
    }

    public function store(Request $request)
    {
        $vehiculo = Vehiculo::query()->create($this->validar($request));

        return redirect()->route('vehiculos.index', ['buscar' => $vehiculo->placa])->with('ok', "Vehículo {$vehiculo->placa} registrado.");
    }

    public function edit(Vehiculo $vehiculo)
    {
        return view('vehiculos.form', ['vehiculo' => $vehiculo, 'categorias' => Tarifa::ETIQUETAS]);
    }

    public function update(Request $request, Vehiculo $vehiculo)
    {
        $vehiculo->update($this->validar($request, $vehiculo));

        return redirect()->route('vehiculos.index', ['buscar' => $vehiculo->placa])->with('ok', "Vehículo {$vehiculo->placa} actualizado.");
    }

    public function destroy(Vehiculo $vehiculo)
    {
        $placa = $vehiculo->placa;
        $vehiculo->delete();

        return redirect()->route('vehiculos.index')->with('ok', "Vehículo {$placa} eliminado.");
    }

    private function validar(Request $request, ?Vehiculo $vehiculo = null): array
    {
        $request->merge(['placa' => PlacaService::limpiar($request->input('placa')), 'activo' => $request->boolean('activo')]);

        return $request->validate([
            'placa' => ['required', 'regex:'.PlacaService::FORMATO, Rule::unique('vehiculos', 'placa')->ignore($vehiculo?->id)],
            'propietario' => ['nullable', 'string', 'max:120'],
            'categoria' => ['required', Rule::in(Tarifa::CATEGORIAS)],
            'ejes' => ['required', 'integer', 'between:2,9'],
            'marca' => ['nullable', 'string', 'max:60'],
            'modelo' => ['nullable', 'string', 'max:60'],
            'color' => ['nullable', 'string', 'max:40'],
            'saldo_bs' => ['required', 'numeric', 'between:0,100000'],
            'activo' => ['boolean'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ], ['placa.regex' => 'La placa debe tener el formato boliviano: 3 o 4 dígitos seguidos de 3 letras (ej. 2481KLM).']);
    }
}
