<?php

namespace App\Services;

use App\Models\Configuracion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Configuración editable en caliente desde el panel (sin redeploy):
 * INFERENCE_URL, INFERENCE_TOKEN y OLLAMA_MODEL. Si el valor en BD está vacío se usa el .env.
 */
class ConfiguracionService
{
    public const CLAVES = [
        'INFERENCE_URL' => ['env' => 'peaje.inference_url', 'descripcion' => 'URL del servidor de inferencia (RunPod o túnel de Colab)', 'secreto' => false],
        'INFERENCE_TOKEN' => ['env' => 'peaje.inference_token', 'descripcion' => 'Token X-API-Token del servidor de inferencia', 'secreto' => true],
        'OLLAMA_MODEL' => ['env' => 'peaje.ollama_model', 'descripcion' => 'Modelo LLM open-source servido por Ollama en el Pod', 'secreto' => false],
    ];

    private const CACHE = 'peaje.configuraciones';

    public function todas(): array
    {
        $bd = Cache::remember(self::CACHE, 60, function () {
            try {
                return Schema::hasTable('configuraciones')
                    ? Configuracion::query()->pluck('valor', 'clave')->all()
                    : [];
            } catch (\Throwable) {
                return [];
            }
        });
        $res = [];
        foreach (self::CLAVES as $clave => $meta) {
            $valor = $bd[$clave] ?? null;
            $res[$clave] = [
                'valor' => ($valor !== null && $valor !== '') ? $valor : (string) config($meta['env'], ''),
                'origen' => ($valor !== null && $valor !== '') ? 'panel' : '.env',
                'descripcion' => $meta['descripcion'],
                'secreto' => $meta['secreto'],
            ];
        }

        return $res;
    }

    public function get(string $clave): string
    {
        return (string) ($this->todas()[$clave]['valor'] ?? '');
    }

    public function set(string $clave, ?string $valor): void
    {
        abort_unless(array_key_exists($clave, self::CLAVES), 422, 'Clave de configuración no permitida');
        Configuracion::query()->updateOrCreate(['clave' => $clave], [
            'valor' => $valor === null ? null : trim($valor),
            'descripcion' => self::CLAVES[$clave]['descripcion'],
            'es_secreto' => self::CLAVES[$clave]['secreto'],
        ]);
        Cache::forget(self::CACHE);
    }

    public function inferenceUrl(): string
    {
        return rtrim($this->get('INFERENCE_URL'), '/');
    }

    public function inferenceToken(): string
    {
        return $this->get('INFERENCE_TOKEN');
    }

    public function ollamaModel(): string
    {
        return $this->get('OLLAMA_MODEL') ?: 'qwen2.5:7b';
    }

    public static function enmascarar(string $valor): string
    {
        if ($valor === '') {
            return '(vacío)';
        }

        return strlen($valor) <= 8 ? str_repeat('•', strlen($valor)) : substr($valor, 0, 4).str_repeat('•', 8).substr($valor, -3);
    }
}
