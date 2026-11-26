{{-- Galería con las fotos reales de placas bolivianas (evidencias iniciales) --}}
@if (! empty($fotos))
    <div class="small text-secondary mb-1"><i class="bi bi-images"></i> O elija una de las {{ count($fotos) }} fotos reales de placas bolivianas:</div>
    <div class="galeria-fotos mb-2">
        @foreach ($fotos as $f)
            <button type="button" data-foto="{{ $f['url'] }}" data-nombre="{{ $f['nombre'] }}" title="{{ $f['nombre'] }}">
                <img src="{{ $f['url'] }}" alt="{{ $f['nombre'] }}" loading="lazy">
            </button>
        @endforeach
    </div>
@endif
