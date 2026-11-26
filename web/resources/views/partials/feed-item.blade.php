@php
    $estados = ['autorizado' => ['Autorizado', 'success'], 'sin_saldo' => ['Sin saldo', 'danger'], 'evasion' => ['Posible evasión', 'danger'], 'placa_ilegible' => ['Placa ilegible', 'warning']];
    [$et, $col] = $estados[$p['estado_paso']] ?? [$p['estado_paso'], 'secondary'];
    $cats = \App\Models\Tarifa::ETIQUETAS;
@endphp
<div class="feed-item estado-{{ $p['estado_paso'] }} d-flex gap-2 p-2 border-bottom" data-paso="{{ $p['id'] }}">
    <a href="#" class="ver-evidencia" data-paso="{{ $p['id'] }}">@if ($p['imagen_url'])<img src="{{ $p['imagen_url'] }}" alt="evidencia" loading="lazy">@else<img alt="">@endif</a>
    <div class="flex-grow-1 small">
        <div class="d-flex justify-content-between align-items-center gap-1"><span class="placa-bo">{{ $p['placa'] ?? '—' }}</span><span class="badge text-bg-{{ $col }}">{{ $et }}</span></div>
        <div class="mt-1 text-secondary">{{ $cats[$p['categoria']] ?? $p['categoria'] ?? '—' }} · {{ $p['ejes'] ?? 'N/D' }} ejes · <i class="bi bi-people"></i> {{ $p['pasajeros'] ?? '—' }} · <strong class="text-dark">Bs {{ number_format($p['monto_bs'], 2) }}</strong></div>
        <div class="text-secondary">{{ $p['caseta'] ?? 'Sin caseta' }} · {{ $p['detectado_legible'] }} · {{ $p['origen'] }}</div>
    </div>
</div>
