@extends('modelos.laboratorio')
@section('explicacion')
    <div class="alert alert-success py-2"><i class="bi bi-shield-check"></i> <strong>Privacidad estricta</strong>: sin reconocimiento facial, sin identificar personas y sin guardar recortes de rostros.</div>
    <ul class="ps-3 mb-0">
        <li>Segmentación de instancias <code>person</code> con YOLO11s-seg.</li>
        <li>Solo se cuentan las personas cuya máscara cae <strong>dentro del vehículo</strong> (caja/máscara de M2).</li>
        <li>Todas las personas se <strong>difuminan</strong>; los pasajeros llevan una máscara semitransparente y su número.</li>
        <li>El conteo se guarda en la columna <code>pasajeros</code> de cada paso y se ve en tiempo real en la web y en la app.</li>
    </ul>
@endsection
