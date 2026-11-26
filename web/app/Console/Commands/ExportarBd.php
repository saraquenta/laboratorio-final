<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * php artisan peaje:exportar-bd [--salida=storage/app/exports] [--con-imagenes]
 *
 * Genera un dump portable de la base de datos (JSON + SQL de INSERTs) listo para la carpeta
 * de Google Drive. Por defecto omite el contenido base64 de las evidencias (pesado);
 * use --con-imagenes para incluirlo.
 */
class ExportarBd extends Command
{
    protected $signature = 'peaje:exportar-bd {--salida= : carpeta de destino} {--con-imagenes : incluir el base64 de las evidencias}';

    protected $description = 'Exporta la BD del sistema de peaje a JSON + SQL (para Google Drive)';

    private const TABLAS = ['usuarios', 'casetas', 'tarifas', 'vehiculos', 'pasos', 'alertas', 'configuraciones', 'evidencias'];

    public function handle(): int
    {
        $salida = $this->option('salida') ?: storage_path('app/exports');
        if (! is_dir($salida) && ! mkdir($salida, 0775, true) && ! is_dir($salida)) {
            $this->error("No se pudo crear la carpeta {$salida}");

            return self::FAILURE;
        }
        $marca = now()->format('Ymd_His');
        $json = ['generado' => now()->toIso8601String(), 'motor' => DB::connection()->getDriverName(), 'tablas' => []];
        $sql = ["-- Exportación Sistema Inteligente de Control de Peaje · {$json['generado']}", '-- Motor de origen: '.$json['motor'], ''];

        foreach (self::TABLAS as $tabla) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }
            $filas = DB::table($tabla)->orderBy('id')->get()->map(fn ($f) => (array) $f)->all();
            foreach ($filas as &$f) {
                if ($tabla === 'configuraciones' && ! empty($f['es_secreto']) && ! empty($f['valor'])) {
                    $f['valor'] = '***oculto***';                  // nunca exportar secretos
                }
                if ($tabla === 'usuarios') {
                    unset($f['remember_token']);
                }
                if ($tabla === 'evidencias' && ! $this->option('con-imagenes')) {
                    $f['contenido_base64'] = '(omitido: use --con-imagenes)';
                }
            }
            unset($f);
            $json['tablas'][$tabla] = ['total' => count($filas), 'filas' => $filas];
            $sql[] = "-- Tabla {$tabla} (".count($filas).' filas)';
            foreach ($filas as $f) {
                $cols = implode(', ', array_map(fn ($c) => '"'.$c.'"', array_keys($f)));
                $vals = implode(', ', array_map(fn ($v) => $this->valorSql($v), array_values($f)));
                $sql[] = "INSERT INTO \"{$tabla}\" ({$cols}) VALUES ({$vals});";
            }
            $sql[] = '';
            $this->line(sprintf('  %-16s %5d filas', $tabla, count($filas)));
        }

        $base = rtrim($salida, '/\\').DIRECTORY_SEPARATOR."peaje_bd_{$marca}";
        file_put_contents($base.'.json', json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        file_put_contents($base.'.sql', implode("\n", $sql)."\n");
        $this->info("Exportado: {$base}.json");
        $this->info("Exportado: {$base}.sql");

        return self::SUCCESS;
    }

    private function valorSql(mixed $v): string
    {
        return match (true) {
            $v === null => 'NULL',
            is_bool($v) => $v ? 'TRUE' : 'FALSE',
            is_int($v), is_float($v) => (string) $v,
            default => "'".str_replace("'", "''", (string) $v)."'",
        };
    }
}
