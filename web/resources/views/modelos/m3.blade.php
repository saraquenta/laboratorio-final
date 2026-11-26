@extends('modelos.laboratorio')
@section('explicacion')
    <p><strong>5 keypoints por llanta:</strong> centro, contacto, superior, izquierda, derecha (<code>flip_idx [0,1,2,4,3]</code>).</p>
    <ul class="ps-3">
        <li>Se descartan detecciones contenidas en otras (aro dentro de la llanta).</li>
        <li>Solo cuentan las llantas del <strong>lado cercano</strong>; ruedas dobles = un eje.</li>
        <li>Mínimo 2 ejes. En vista <strong>frontal/posterior</strong> los ejes no son determinables (<code>ejes: null</code>) y se cobran los ejes registrados o la tarifa base.</li>
    </ul>
    <p class="mb-1">Tarifa = categoría + ejes (Bs 10 por cada eje adicional sobre la tabla):</p>
    <div class="small">
        @foreach ($tarifas->groupBy('categoria') as $cat => $filas)
            <div><strong>{{ \App\Models\Tarifa::ETIQUETAS[$cat] ?? $cat }}:</strong> {{ $filas->map(fn ($f) => $f->etiqueta_ejes.' ejes Bs '.number_format($f->monto_bs, 2))->implode(' · ') }}</div>
        @endforeach
    </div>
@endsection
