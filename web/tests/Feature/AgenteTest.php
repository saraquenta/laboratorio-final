<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Services\AgentePeajeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AgenteTest extends TestCase
{
    use RefreshDatabase;

    private AgentePeajeService $agente;

    private Usuario $operador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->agente = app(AgentePeajeService::class);
        $this->operador = Usuario::factory()->create();
    }

    private function preguntar(string $m): array
    {
        return $this->agente->responder($m, null, $this->operador);
    }

    /** @dataProvider navegaciones */
    public function test_navega_a_pestanas_y_apartados(string $mensaje, string $url): void
    {
        $r = $this->preguntar($mensaje);
        $this->assertSame('navegar', $r['accion']['tipo'] ?? null, $mensaje);
        $this->assertSame($url, $r['accion']['url']);
    }

    public static function navegaciones(): array
    {
        return [
            ['llévame a M1', '/modelos/m1'],
            ['abre el reconocimiento de ejes', '/modelos/m3'],
            ['quiero ver M4', '/modelos/m4'],
            ['abre la segmentación de vehículos', '/modelos/m2'],
            ['llévame a alertas', '/alertas'],
            ['ir a vehículos', '/vehiculos'],
            ['abre el panel general', '/panel'],
            ['M2', '/modelos/m2'],
        ];
    }

    public function test_operador_no_puede_navegar_a_usuarios(): void
    {
        $r = $this->preguntar('llévame a usuarios');
        $this->assertNull($r['accion']);
        $this->assertStringContainsString('administrador', $r['respuesta']);
    }

    public function test_estado_1_registrada_con_paso_con_referencias_exactas(): void
    {
        $r = $this->preguntar('¿pasó la 5705KUE?');
        $this->assertSame(1, $r['estado_placa']['codigo']);
        $urls = array_column($r['referencias'], 'url');
        $this->assertContains('/pasos?placa=5705KUE', $urls);
        $this->assertContains('/vehiculos?buscar=5705KUE', $urls);
    }

    public function test_estado_2_registrada_sin_paso(): void
    {
        $this->assertSame(2, $this->preguntar('¿y la 5710ZXL?')['estado_placa']['codigo']);
    }

    public function test_estado_3_identificada_no_registrada(): void
    {
        $r = $this->preguntar('busca 503 XKE');
        $this->assertSame(3, $r['estado_placa']['codigo']);
        $this->assertStringContainsString('evasión', $r['respuesta']);
    }

    public function test_estado_4_no_existe_sin_inventar(): void
    {
        $r = $this->preguntar('5751PDE');
        $this->assertSame(4, $r['estado_placa']['codigo']);
        $this->assertStringContainsString('no se encontró ningún registro', $r['respuesta']);
    }

    public function test_similitud_ocr_quisiste_decir(): void
    {
        $r = $this->preguntar('¿pasó la 57O5KUE?');                      // O en lugar de 0
        $this->assertSame('5705KUE', $r['placa']);
        $this->assertStringContainsString('¿Quisiste decir **5705KUE**?', $r['respuesta']);

        $r = $this->preguntar('5706KUE');                                // Levenshtein 1
        $this->assertSame(4, $r['estado_placa']['codigo']);
        $this->assertSame('5705KUE', $r['quisiste_decir']);

        $r = $this->preguntar('2504CZK');
        $this->assertSame(1, $r['estado_placa']['codigo']);
        $r = $this->preguntar('25O4CZK');
        $this->assertSame('2504CZK', $r['placa']);
    }

    /** @dataProvider fueraDeDominio */
    public function test_rechaza_consultas_fuera_de_dominio(string $mensaje): void
    {
        $r = $this->preguntar($mensaje);
        $this->assertSame('fuera_de_dominio', $r['tipo'], $mensaje);
        $this->assertStringContainsString('no pertenece al Sistema de Control de Peaje', $r['respuesta']);
        Http::assertNothingSent();                                       // ni siquiera se consulta al LLM
    }

    public static function fueraDeDominio(): array
    {
        return [['dame una receta de salteñas'], ['cuéntame un chiste'], ['¿quién ganó el mundial?'], ['escribe un programa en python'], ['¿cuál es la capital de Francia?']];
    }

    public function test_consultas_estructuradas(): void
    {
        $r = $this->preguntar('¿cuánto paga un camión de 3 ejes?');
        $this->assertStringContainsString('Bs 30.00', $r['respuesta']);
        $this->assertSame('consulta', $this->preguntar('resumen de hoy')['tipo']);
        $this->assertStringContainsString('alerta', mb_strtolower($this->preguntar('¿hay alertas activas?')['respuesta']));
    }

    public function test_usa_ollama_para_preguntas_del_dominio(): void
    {
        Http::fake(['inferencia.test/llm/chat' => Http::response(['contenido' => json_encode([
            'respuesta' => 'Un eje es la línea que une dos ruedas opuestas.', 'fuera_de_dominio' => false, 'navegar' => '/modelos/m3'])])]);
        $r = $this->preguntar('¿qué es un eje de un vehículo?');
        $this->assertSame('ollama', $r['fuente']);
        $this->assertContains('/modelos/m3', array_column($r['referencias'], 'url'));
        Http::assertSent(fn ($req) => str_contains($req->url(), '/llm/chat') && $req->hasHeader('X-API-Token'));
    }

    public function test_respaldo_determinista_si_ollama_falla(): void
    {
        Http::fake(['inferencia.test/*' => Http::response('error', 500)]);
        $r = $this->preguntar('¿qué es un eje de un vehículo?');
        $this->assertSame('determinista', $r['fuente']);
        $this->assertNotEmpty($r['respuesta']);
    }

    public function test_llm_que_marca_fuera_de_dominio_se_rechaza(): void
    {
        Http::fake(['inferencia.test/llm/chat' => Http::response(['contenido' => json_encode(['respuesta' => 'x', 'fuera_de_dominio' => true, 'navegar' => null])])]);
        $this->assertSame('fuera_de_dominio', $this->preguntar('¿qué opinas del sistema de peaje de otro país vecino en política?')['tipo']);
    }

    public function test_imagen_sin_placa_legible_pide_otra_foto(): void
    {
        Http::fake(['inferencia.test/inferir/m1*' => Http::response(['placa' => null])]);
        $r = $this->agente->responder('', 'bytes', $this->operador);
        $this->assertStringContainsString('otra foto', $r['respuesta']);
    }

    public function test_chat_web_responde_json(): void
    {
        $this->actingAs($this->operador)->postJson('/chat/mensaje', ['mensaje' => 'llévame a M3'])
            ->assertOk()->assertJsonPath('accion.url', '/modelos/m3');
    }
}
