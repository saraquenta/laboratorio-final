<?php

namespace App\Http\Controllers;

use App\Models\Tarifa;
use App\Models\Vehiculo;
use App\Services\InferenciaService;
use App\Services\PlacaService;
use App\Services\TarifaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pestañas M1, M2, M3 y M4: laboratorio dedicado para probar cada modelo por separado. */
class ModeloController extends Controller
{
    public const MODELOS = [
        'm1' => ['titulo' => 'M1 · Reconocimiento de placas (OCR Bolivia)', 'icono' => 'bi-123',
            'descripcion' => 'Detector YOLOv9-t (ONNX) + lectores fast-plate-ocr (venv), Tesseract (conda) y EasyOCR (mamba). Valida el formato boliviano ^\d{3,4}[A-Z]{3}$.'],
        'm2' => ['titulo' => 'M2 · Segmentación de vehículos', 'icono' => 'bi-truck',
            'descripcion' => 'Segmentación de instancias (YOLO11s-seg propio o YOLOE-11l-seg de vocabulario abierto): máscara por vehículo y categoría auto / minibús / bus / camión / moto → tarifa base.'],
        'm3' => ['titulo' => 'M3 · Detección de ejes / llantas (keypoints)', 'icono' => 'bi-record-circle',
            'descripcion' => 'YOLO-pose con 5 keypoints por llanta (centro, contacto, superior, izquierda, derecha). Se cuentan los ejes del lado cercano; en vista frontal/posterior no son determinables.'],
        'm4' => ['titulo' => 'M4 · Segmentación y conteo de pasajeros', 'icono' => 'bi-people',
            'descripcion' => 'YOLO11s-seg (person) dentro de la máscara del vehículo. Privacidad estricta: sin reconocimiento facial, sin recortes; rostros difuminados.'],
    ];

    public function show(string $modelo)
    {
        abort_unless(isset(self::MODELOS[$modelo]), 404);

        return view('modelos.'.$modelo, [
            'modelo' => $modelo,
            'meta' => self::MODELOS[$modelo],
            'fotos' => self::fotosIniciales(),
            'tarifas' => Tarifa::query()->where('activa', true)->orderBy('categoria')->orderBy('ejes')->get(),
        ]);
    }

    public function inferir(Request $request, string $modelo, InferenciaService $inferencia, TarifaService $tarifas): JsonResponse
    {
        abort_unless(isset(self::MODELOS[$modelo]), 404);
        $request->validate([
            'imagen' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
            'lector' => ['nullable', 'in:fastocr,tesseract,easyocr,todos'],
        ]);
        $parametros = $modelo === 'm1' ? ['lector' => $request->input('lector', 'fastocr')] : [];
        $r = $inferencia->inferir($modelo, $request->file('imagen')->get(), $parametros);

        // Enriquecimiento con datos del sistema (tarifas, búsqueda en BD)
        if ($modelo === 'm1') {
            [$placa, $valida] = PlacaService::normalizar($r['placa']['texto'] ?? null);
            $r['placa_normalizada'] = $placa ?: null;
            $r['formato_bolivia'] = $valida;
            $r['en_bd'] = $placa ? Vehiculo::query()->where('placa', $placa)->exists() : false;
            $r['url_busqueda'] = $placa ? url('/vehiculos?buscar='.$placa) : null;
            $r['url_historial'] = $placa ? url('/pasos?placa='.$placa) : null;
        }
        if ($modelo === 'm2' && ! empty($r['vehiculo']['categoria'])) {
            $r['tarifa_base'] = $tarifas->base($r['vehiculo']['categoria']);
        }
        if ($modelo === 'm3') {
            $categoria = $r['vehiculo']['categoria'] ?? $request->input('categoria', 'auto');
            $r['tarifa'] = $tarifas->calcular($categoria, $r['ejes'] ?? 2);
            $r['tarifa']['ejes_supuestos'] = $r['ejes'] === null;
        }

        return response()->json($r);
    }

    /** Las fotos reales de placas bolivianas (evidencias iniciales del seeder). */
    public static function fotosIniciales(): array
    {
        $dir = public_path('evidencias_iniciales');
        if (! is_dir($dir)) {
            return [];
        }
        $fotos = array_filter(glob($dir.'/*') ?: [], fn ($f) => preg_match('/\.(jpe?g|png|webp)$/i', $f));
        sort($fotos);

        return array_map(fn ($f) => ['nombre' => basename($f), 'url' => asset('evidencias_iniciales/'.basename($f))], $fotos);
    }
}
