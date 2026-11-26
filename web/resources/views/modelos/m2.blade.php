@extends('modelos.laboratorio')
@section('explicacion')
    <p>Cada vehículo recibe su propia <strong>máscara</strong> (segmentación de instancias) y una <strong>categoría</strong>, que define la tarifa base:</p>
    <table class="table table-sm mb-2">
        <thead><tr><th>Categoría</th><th>Tarifa base (2 ejes)</th></tr></thead>
        <tbody>
        @foreach ($tarifas->where('ejes', 2) as $t)
            <tr><td>{{ \App\Models\Tarifa::ETIQUETAS[$t->categoria] ?? $t->categoria }}</td><td>Bs {{ number_format($t->monto_bs, 2) }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <p class="mb-0">Modelo propio <code>m2_vehiculos_seg.pt</code> (YOLO11s-seg) o, mientras no se suba, YOLOE-11l-seg con prompts de texto (reconoce <em>minibus/van</em>).</p>
@endsection
