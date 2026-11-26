<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alerta extends Model
{
    use HasFactory;

    public const TIPOS = [
        'evasion' => 'Posible evasión',
        'sin_saldo' => 'Sin saldo',
        'placa_ilegible' => 'Placa ilegible',
        'error_inferencia' => 'Error de inferencia',
    ];

    protected $fillable = ['paso_id', 'caseta_id', 'tipo', 'nivel', 'placa', 'mensaje', 'atendida', 'atendida_por', 'atendida_at'];

    protected function casts(): array
    {
        return ['atendida' => 'boolean', 'atendida_at' => 'datetime'];
    }

    public function paso(): BelongsTo
    {
        return $this->belongsTo(Paso::class);
    }

    public function caseta(): BelongsTo
    {
        return $this->belongsTo(Caseta::class);
    }

    public function atendidaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'atendida_por');
    }

    public function resumen(): array
    {
        return [
            'id' => $this->id,
            'tipo' => $this->tipo,
            'tipo_etiqueta' => self::TIPOS[$this->tipo] ?? $this->tipo,
            'nivel' => $this->nivel,
            'placa' => $this->placa,
            'mensaje' => $this->mensaje,
            'caseta' => $this->caseta?->nombre,
            'paso_id' => $this->paso_id,
            'imagen_url' => $this->paso?->imagen_url,
            'atendida' => $this->atendida,
            'creada_legible' => $this->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i:s'),
        ];
    }
}
