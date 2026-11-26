<?php

namespace Tests\Unit;

use App\Services\PlacaService;
use App\Services\TarifaService;
use Database\Seeders\TarifaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlacaTarifaTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalizacion_boliviana(): void
    {
        $this->assertSame(['2481KLM', true], PlacaService::normalizar('2481-klm'));
        $this->assertSame(['503XKE', true], PlacaService::normalizar('503 XKE'));
        $this->assertSame(['5705KUE', true], PlacaService::normalizar('57O5KUE'));
        $this->assertSame(['2874ABG', true], PlacaService::normalizar('2874A8G'));
        $this->assertFalse(PlacaService::normalizar('ABC')[1]);
    }

    public function test_extraer_placas_de_texto_libre(): void
    {
        $this->assertSame(['5705KUE'], PlacaService::extraerCandidatas('¿pasó la 5705-KUE hoy?'));
        $this->assertSame(['57O5KUE'], PlacaService::extraerCandidatas('busca 57O5KUE'));
        $this->assertSame([], PlacaService::extraerCandidatas('¿cuánto paga un camión de 3 ejes?'));
        $this->assertSame([], PlacaService::extraerCandidatas('pasos del 2026 del sistema'));
    }

    public function test_forma_canonica_de_confusiones_ocr(): void
    {
        $this->assertSame(PlacaService::canonica('5705KUE'), PlacaService::canonica('57O5KUE'));
        $this->assertSame(PlacaService::canonica('5585IYY'), PlacaService::canonica('S585lYY'));
        $this->assertSame(PlacaService::canonica('3620YKI'), PlacaService::canonica('8620YK1'));
    }

    public function test_tarifas_por_categoria_y_ejes(): void
    {
        $this->seed(TarifaSeeder::class);
        $t = app(TarifaService::class);
        $this->assertSame(6.0, $t->calcular('auto', 2)['monto_bs']);
        $this->assertSame(30.0, $t->calcular('camion', 3)['monto_bs']);
        $this->assertSame(60.0, $t->calcular('camion', 7)['monto_bs']);          // 6 o más
        $this->assertSame(22.0, $t->calcular('minibus', 4)['monto_bs']);         // fila de 3 ejes (Bs 12) + Bs 10 por 1 eje adicional
        $this->assertSame(6.0, $t->calcular(null, null)['monto_bs']);            // por defecto auto, 2 ejes
        $this->assertSame(15.0, $t->base('bus')['monto_bs']);
    }
}
