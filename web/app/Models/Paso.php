<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Paso extends Model
{
    use HasFactory;

    public const ESTADOS = [
        'autorizado' => 'Autorizado',
        'sin_saldo' => 'Sin saldo',
        'evasion' => 'Posible evasión (no registrada)',
        'placa_ilegible' => 'Placa ilegible',
    ];

    protected $fillable = [
        'placa', 'placa_cruda', 'formato_bolivia', 'confianza_placa', 'vehiculo_id', 'caseta_id', 'usuario_id',
        'categoria_detectada', 'confianza_categoria', 'categoria_cobrada', 'ejes_detectados', 'ejes_cobrados',
        'vista_vehiculo', 'pasajeros', 'monto_bs', 'saldo_antes_bs', 'saldo_despues_bs', 'estado_paso', 'origen',
        'imagen_evidencia_path', 'latencia_ms', 'datos_inferencia', 'detectado_at',
    ];

    protected function casts(): array
    {
        return [
            'formato_bolivia' => 'boolean',
            'confianza_placa' => 'float',
            'confianza_categoria' => 'float',
            'monto_bs' => 'decimal:2',
            'saldo_antes_bs' => 'decimal:2',
            'saldo_despues_bs' => 'decimal:2',
            'pasajeros' => 'integer',
            'ejes_detectados' => 'integer',
            'ejes_cobrados' => 'integer',
            'latencia_ms' => 'float',
            'datos_inferencia' => 'array',
            'detectado_at' => 'datetime',
        ];
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class);
    }

    public function caseta(): BelongsTo
    {
        return $this->belongsTo(Caseta::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function alertas(): HasMany
    {
        return $this->hasMany(Alerta::class);
    }

    public function getImagenUrlAttribute(): ?string
    {
        if (! $this->imagen_evidencia_path) {
            return null;
        }

        return url($this->imagen_evidencia_path);
    }

    public function getEstadoEtiquetaAttribute(): string
    {
        return self::ESTADOS[$this->estado_paso] ?? $this->estado_paso;
    }

    /** Señal para el Arduino Uno: G = autorizado, R = alerta. */
    public function getSenalArduinoAttribute(): string
    {
        return $this->estado_paso === 'autorizado' ? 'G' : 'R';
    }

    public function resumen(): array
    {
        return [
            'id' => $this->id,
            'placa' => $this->placa,
            'placa_cruda' => $this->placa_cruda,
            'formato_bolivia' => $this->formato_bolivia,
            'vehiculo_registrado' => $this->vehiculo_id !== null,
            'categoria' => $this->categoria_cobrada ?? $this->categoria_detectada,
            'categoria_detectada' => $this->categoria_detectada,
            'ejes' => $this->ejes_cobrados,
            'ejes_detectados' => $this->ejes_detectados,
            'vista_vehiculo' => $this->vista_vehiculo,
            'pasajeros' => $this->pasajeros,
            'monto_bs' => (float) $this->monto_bs,
            'saldo_despues_bs' => $this->saldo_despues_bs !== null ? (float) $this->saldo_despues_bs : null,
            'estado_paso' => $this->estado_paso,
            'estado_etiqueta' => $this->estado_etiqueta,
            'caseta' => $this->caseta?->nombre,
            'caseta_id' => $this->caseta_id,
            'origen' => $this->origen,
            'imagen_url' => $this->imagen_url,
            'latencia_ms' => $this->latencia_ms,
            'senal_arduino' => $this->senal_arduino,
            'detectado_at' => $this->detectado_at?->toIso8601String(),
            'detectado_legible' => $this->detectado_at?->timezone(config('app.timezone'))->format('d/m/Y H:i:s'),
        ];
    }
}
