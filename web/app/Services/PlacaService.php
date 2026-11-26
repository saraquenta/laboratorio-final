<?php

namespace App\Services;

use App\Models\Paso;
use App\Models\Vehiculo;

/**
 * Normalización de placas bolivianas y motor de similitud OCR.
 *
 * - Formato boliviano: ^\d{3,4}[A-Z]{3}$ (ej. 2481KLM, 503XKE).
 * - Confusiones típicas de OCR: O↔0, I↔1, B↔8, S↔5, 3↔8 (+ Z↔2, G↔6, Q/D↔0, L↔1).
 * - Sugerencias: misma forma canónica (confusión pura) o distancia de Levenshtein ≤ 2.
 */
class PlacaService
{
    public const FORMATO = '/^\d{3,4}[A-Z]{3}$/';

    /** Mapa a una forma canónica donde los caracteres confundibles colapsan al mismo símbolo. */
    private const CANONICO = [
        'O' => '0', 'Q' => '0', 'D' => '0',
        'I' => '1', 'L' => '1',
        'B' => '8', '3' => '8',
        'S' => '5',
        'Z' => '2',
        'G' => '6',
    ];

    private const A_DIGITO = ['O' => '0', 'Q' => '0', 'D' => '0', 'U' => '0', 'I' => '1', 'L' => '1', 'J' => '1',
        'Z' => '2', 'S' => '5', 'B' => '8', 'G' => '6', 'T' => '7', 'A' => '4'];

    private const A_LETRA = ['0' => 'O', '1' => 'I', '2' => 'Z', '5' => 'S', '8' => 'B', '6' => 'G', '7' => 'T',
        '4' => 'A', '3' => 'B'];

    /** Palabras de 3 letras que no deben confundirse con la parte de letras de una placa. */
    private const PALABRAS = ['DEL', 'LOS', 'LAS', 'QUE', 'CON', 'POR', 'UNA', 'UNO', 'SIN', 'MAS', 'HOY', 'DIA',
        'BS.', 'BOB', 'AYER', 'EJE', 'SON', 'HAY', 'FUE', 'PAR', 'MES'];

    public static function limpiar(?string $texto): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $texto)) ?? '';
    }

    public static function esFormatoBolivia(?string $placa): bool
    {
        return (bool) preg_match(self::FORMATO, (string) $placa);
    }

    /**
     * Limpia y, si no cumple el formato, intenta la corrección posicional
     * (letras en la parte numérica → dígitos y viceversa).
     *
     * @return array{0:string,1:bool}
     */
    public static function normalizar(?string $texto): array
    {
        $t = self::limpiar($texto);
        if (self::esFormatoBolivia($t)) {
            return [$t, true];
        }
        if (preg_match('/\d{3,4}[A-Z]{3}/', $t, $m)) {
            return [$m[0], true];
        }
        foreach ([4, 3] as $digitos) {
            $largo = $digitos + 3;
            for ($i = 0; $i + $largo <= strlen($t); $i++) {
                $seg = substr($t, $i, $largo);
                $cand = strtr(substr($seg, 0, $digitos), self::A_DIGITO).strtr(substr($seg, $digitos), self::A_LETRA);
                if (self::esFormatoBolivia($cand)) {
                    return [$cand, true];
                }
            }
        }

        return [$t, false];
    }

    public static function canonica(string $placa): string
    {
        return strtr(self::limpiar($placa), self::CANONICO);
    }

    /**
     * Extrae posibles placas escritas en un mensaje libre ("¿pasó la 57O5-KUE?").
     *
     * @return string[] placas limpias (sin corregir), en orden de aparición
     */
    public static function extraerCandidatas(string $mensaje): array
    {
        $texto = mb_strtoupper($mensaje);
        preg_match_all('/(?<![A-Z0-9])(\d[0-9OIBSLZGQD]{2,3})[\s\-\.]?([A-Z0-9]{3})(?![A-Z0-9])/u', $texto, $m, PREG_SET_ORDER);
        $res = [];
        foreach ($m as $coincidencia) {
            $parte2 = $coincidencia[2];
            if (in_array($parte2, self::PALABRAS, true) || ! preg_match('/[A-Z]/', $parte2)) {
                continue;
            }
            $placa = self::limpiar($coincidencia[1].$parte2);
            if (! in_array($placa, $res, true)) {
                $res[] = $placa;
            }
        }

        return $res;
    }

    /**
     * Placas conocidas (vehículos registrados + placas vistas en pasos) parecidas a la consultada.
     *
     * @return array<int, array{placa:string, distancia:float, motivo:string, registrada:bool}>
     */
    public function similares(string $placa, int $limite = 5): array
    {
        $placa = self::limpiar($placa);
        $canon = self::canonica($placa);
        $registradas = Vehiculo::query()->pluck('placa')->all();
        $vistas = Paso::query()->whereNotNull('placa')->distinct()->pluck('placa')->all();
        $todas = array_unique(array_merge($registradas, $vistas));
        $res = [];
        foreach ($todas as $conocida) {
            if ($conocida === $placa) {
                continue;
            }
            if (self::canonica($conocida) === $canon) {
                $res[] = ['placa' => $conocida, 'distancia' => 0.5, 'motivo' => 'confusión OCR (O↔0, I↔1, B↔8, S↔5, 3↔8)'];

                continue;
            }
            $d = levenshtein($placa, $conocida);
            if ($d <= 2) {
                $res[] = ['placa' => $conocida, 'distancia' => (float) $d, 'motivo' => "distancia de edición {$d}"];
            }
        }
        usort($res, fn ($a, $b) => $a['distancia'] <=> $b['distancia'] ?: strcmp($a['placa'], $b['placa']));
        $res = array_slice($res, 0, $limite);
        foreach ($res as &$r) {
            $r['registrada'] = in_array($r['placa'], $registradas, true);
        }

        return $res;
    }
}
