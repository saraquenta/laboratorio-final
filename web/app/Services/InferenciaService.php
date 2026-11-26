<?php

namespace App\Services;

use App\Exceptions\InferenciaNoDisponible;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP del servidor de inferencia unificado (FastAPI en RunPod o Colab).
 * La URL y el token salen de ConfiguracionService (editables en caliente).
 */
class InferenciaService
{
    public const ENDPOINTS = [
        'general' => '/inferir',
        'm1' => '/inferir/m1',
        'm2' => '/inferir/m2',
        'm3' => '/inferir/m3',
        'm4' => '/inferir/m4',
    ];

    public function __construct(private ConfiguracionService $config)
    {
    }

    public function configurado(): bool
    {
        return $this->config->inferenceUrl() !== '';
    }

    private function base(): string
    {
        $url = $this->config->inferenceUrl();
        if ($url === '') {
            throw new InferenciaNoDisponible('INFERENCE_URL no está configurada. Un administrador debe registrarla en Panel › Estado.');
        }

        return $url;
    }

    private function cliente(int $timeout)
    {
        return Http::withHeaders(['X-API-Token' => $this->config->inferenceToken(), 'Accept' => 'application/json'])
            ->timeout($timeout)
            ->connectTimeout(10);
    }

    /**
     * Envía una imagen al endpoint del modelo indicado ("general", "m1", "m2", "m3", "m4").
     */
    public function inferir(string $modelo, string $bytes, array $parametros = [], string $nombre = 'imagen.jpg'): array
    {
        $ruta = self::ENDPOINTS[$modelo] ?? throw new \InvalidArgumentException("Modelo desconocido: {$modelo}");
        $url = $this->base().$ruta.($parametros ? '?'.http_build_query($parametros) : '');
        try {
            $resp = $this->cliente((int) config('peaje.inference_timeout', 90))
                ->attach('imagen', $bytes, $nombre)
                ->post($url);
        } catch (ConnectionException $e) {
            throw new InferenciaNoDisponible('No se pudo conectar con el servidor de inferencia ('.$this->config->inferenceUrl().'). ¿Está encendido el Pod de RunPod / Colab?');
        }
        if ($resp->status() === 401) {
            throw new InferenciaNoDisponible('El servidor de inferencia rechazó el token (INFERENCE_TOKEN incorrecto).', 502);
        }
        if (! $resp->successful()) {
            $detalle = $resp->json('detail') ?? mb_substr($resp->body(), 0, 300);
            throw new InferenciaNoDisponible('Error del servidor de inferencia ('.$resp->status().'): '.(is_string($detalle) ? $detalle : json_encode($detalle)), 502);
        }

        return $resp->json() ?? [];
    }

    /** GET /health (público en el servidor de inferencia). */
    public function health(int $timeout = 8): array
    {
        $t0 = microtime(true);
        try {
            $resp = Http::timeout($timeout)->connectTimeout(5)->acceptJson()->get($this->base().'/health');
            $latencia = round((microtime(true) - $t0) * 1000, 1);
            if (! $resp->successful()) {
                return ['ok' => false, 'error' => 'HTTP '.$resp->status(), 'latencia_red_ms' => $latencia];
            }

            return ['ok' => true, 'latencia_red_ms' => $latencia, 'datos' => $resp->json()];
        } catch (InferenciaNoDisponible $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Sin respuesta: '.$e->getMessage(),
                'latencia_red_ms' => round((microtime(true) - $t0) * 1000, 1)];
        }
    }

    /**
     * Proxy al LLM open-source (Ollama dentro del Pod): POST {INFERENCE_URL}/llm/chat.
     *
     * @param  array<int, array{role:string, content:string}>  $mensajes
     */
    public function chat(array $mensajes, ?string $formato = null, int $timeout = 60): string
    {
        $cuerpo = ['messages' => $mensajes, 'model' => $this->config->ollamaModel(), 'options' => ['temperature' => 0.2]];
        if ($formato) {
            $cuerpo['format'] = $formato;
        }
        try {
            $resp = $this->cliente($timeout)->post($this->base().'/llm/chat', $cuerpo);
        } catch (ConnectionException) {
            throw new InferenciaNoDisponible('Ollama (RunPod) no responde.');
        }
        if (! $resp->successful()) {
            throw new InferenciaNoDisponible('Ollama respondió con error '.$resp->status(), 502);
        }

        return (string) ($resp->json('contenido') ?? '');
    }
}
