<?php

namespace App\Http\Controllers;

use App\Services\ConfiguracionService;
use App\Services\InferenciaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Estado del sistema: health check en vivo de RunPod/Colab + Ollama y configuración en caliente. */
class EstadoController extends Controller
{
    public function index(ConfiguracionService $config)
    {
        $todas = $config->todas();
        foreach ($todas as $clave => &$c) {
            $c['mostrar'] = $c['secreto'] ? ConfiguracionService::enmascarar($c['valor']) : ($c['valor'] ?: '(vacío)');
        }

        return view('estado.index', [
            'configuracion' => $todas,
            'pusher' => [
                'activo' => config('broadcasting.default') === 'pusher',
                'cluster' => config('broadcasting.connections.pusher.options.cluster'),
            ],
            'google' => (bool) config('services.google.client_id'),
            'bd' => config('database.default'),
        ]);
    }

    public function health(InferenciaService $inferencia): JsonResponse
    {
        return response()->json($inferencia->health(10));
    }

    /**
     * Descarga la exportación de la BD (JSON o SQL) generada por `php artisan peaje:exportar-bd`.
     * Útil en Render gratuito, que no ofrece consola.
     */
    public function exportar(string $formato)
    {
        abort_unless(in_array($formato, ['json', 'sql'], true), 404);
        $dir = storage_path('app/exports/web_'.now()->format('Ymd_His').'_'.bin2hex(random_bytes(3)));
        \Illuminate\Support\Facades\Artisan::call('peaje:exportar-bd', ['--salida' => $dir]);
        $archivo = collect(glob($dir.'/peaje_bd_*.'.$formato) ?: [])->first();
        abort_unless($archivo, 500, 'No se pudo generar la exportación');

        return response()->download($archivo, basename($archivo))->deleteFileAfterSend();
    }

    public function guardar(Request $request, ConfiguracionService $config)
    {
        $datos = $request->validate([
            'INFERENCE_URL' => ['nullable', 'url:https,http', 'max:300'],
            'INFERENCE_TOKEN' => ['nullable', 'string', 'max:300'],
            'OLLAMA_MODEL' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._:\-\/]+$/'],
            'restablecer' => ['nullable', 'in:1'],
        ]);
        if ($request->input('restablecer') === '1') {
            foreach (array_keys(ConfiguracionService::CLAVES) as $clave) {
                $config->set($clave, null);
            }

            return back()->with('ok', 'Configuración restablecida a los valores del entorno (.env de Render).');
        }
        $url = $datos['INFERENCE_URL'] ?? null;
        $config->set('INFERENCE_URL', $url ? rtrim($url, '/') : null);
        if (($datos['INFERENCE_TOKEN'] ?? '') !== '') {     // vacío = conservar el token actual
            $config->set('INFERENCE_TOKEN', $datos['INFERENCE_TOKEN']);
        }
        $config->set('OLLAMA_MODEL', ($datos['OLLAMA_MODEL'] ?? null) ?: null);

        return back()->with('ok', 'Configuración guardada. Los cambios aplican de inmediato, sin redeploy.');
    }
}
