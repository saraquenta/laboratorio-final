<?php

namespace App\Services;

use App\Models\Tarifa;

/**
 * Cálculo de la tarifa en Bolivianos por categoría y número de ejes.
 * Si no existe la combinación exacta se toma la fila de mayor número de ejes de la categoría
 * y se suma Bs 10 por cada eje adicional (criterio del docente: "más ejes, más paga").
 */
class TarifaService
{
    public const POR_EJE_ADICIONAL = 10.0;

    public const CATEGORIA_POR_DEFECTO = 'auto';

    /**
     * @return array{monto_bs: float, categoria: string, ejes: int, tarifa_id: ?int, detalle: string}
     */
    public function calcular(?string $categoria, ?int $ejes): array
    {
        $categoria = in_array($categoria, Tarifa::CATEGORIAS, true) ? $categoria : self::CATEGORIA_POR_DEFECTO;
        $ejes = max(2, min(9, (int) ($ejes ?: 2)));
        $tarifas = Tarifa::query()->where('categoria', $categoria)->where('activa', true)->orderBy('ejes')->get();
        if ($tarifas->isEmpty()) {
            $monto = self::POR_EJE_ADICIONAL * $ejes;

            return ['monto_bs' => $monto, 'categoria' => $categoria, 'ejes' => $ejes, 'tarifa_id' => null,
                'detalle' => "Sin tarifa registrada: Bs 10 × {$ejes} ejes"];
        }
        $exacta = $tarifas->firstWhere('ejes', min($ejes, 6));     // la fila de 6 ejes vale para "6 o más"
        if ($exacta) {
            return ['monto_bs' => (float) $exacta->monto_bs, 'categoria' => $categoria, 'ejes' => $ejes,
                'tarifa_id' => $exacta->id, 'detalle' => Tarifa::ETIQUETAS[$categoria]." · {$exacta->etiqueta_ejes} ejes"];
        }
        $base = $tarifas->filter(fn ($t) => $t->ejes <= $ejes)->last() ?? $tarifas->first();
        $extra = max(0, $ejes - $base->ejes) * self::POR_EJE_ADICIONAL;

        return ['monto_bs' => (float) $base->monto_bs + $extra, 'categoria' => $categoria, 'ejes' => $ejes,
            'tarifa_id' => $base->id,
            'detalle' => Tarifa::ETIQUETAS[$categoria]." · {$base->ejes} ejes + Bs 10 × ".($ejes - $base->ejes).' eje(s) adicional(es)'];
    }

    /** Tarifa base (2 ejes) de una categoría, usada en la pestaña M2. */
    public function base(string $categoria): array
    {
        return $this->calcular($categoria, 2);
    }
}
