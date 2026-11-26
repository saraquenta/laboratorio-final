<?php

namespace Tests\Feature;

use App\Models\Configuracion;
use App\Models\Paso;
use App\Models\Usuario;
use App\Models\Vehiculo;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = Usuario::query()->where('email', 'doc.alvaro.pinto.ma@unifranz.edu.bo')->first();
    }

    public function test_todas_las_vistas_cargan(): void
    {
        $this->actingAs($this->admin);
        foreach (['/panel', '/modelos/m1', '/modelos/m2', '/modelos/m3', '/modelos/m4', '/vehiculos', '/vehiculos?buscar=5705KUE', '/tarifas',
            '/casetas', '/usuarios', '/pasos', '/pasos?placa=5705KUE', '/alertas', '/chat', '/estado', '/vehiculos/create', '/tarifas/create', '/casetas/create', '/usuarios/create'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_panel_muestra_las_5_pestanas_arduino_y_chatbot(): void
    {
        $this->actingAs($this->admin)->get('/panel')->assertOk()
            ->assertSee('General')->assertSee('M1 Placas')->assertSee('M2 Vehículos')->assertSee('M3 Ejes')->assertSee('M4 Pasajeros')
            ->assertSee('Conectar Arduino Uno (USB)')->assertSee('chat-burbuja-boton', false)->assertSee('bolivia_01.jpg');
    }

    public function test_pipeline_del_panel_registra_paso(): void
    {
        Http::fake(['inferencia.test/inferir' => Http::response($this->inferenciaFalsa('1534PHK', 'minibus', 2, 9))]);
        $this->actingAs($this->admin)->post('/panel/procesar', ['imagen' => $this->imagenFalsa()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('paso.placa', '1534PHK')->assertJsonPath('paso.monto_bs', 8)->assertJsonPath('paso.pasajeros', 9);
        $paso = Paso::query()->latest('id')->first();
        $this->get('/'.$paso->imagen_evidencia_path)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->getJson("/pasos/{$paso->id}")->assertOk()->assertJsonPath('placa', '1534PHK');
    }

    public function test_pestanas_de_modelos_enriquecen_la_respuesta(): void
    {
        Http::fake([
            'inferencia.test/inferir/m1*' => Http::response(['placa' => ['texto' => '4047CKE', 'formato_bolivia' => true]]),
            'inferencia.test/inferir/m2' => Http::response(['vehiculo' => ['categoria' => 'bus', 'confianza' => 0.9, 'area_mascara' => 0.4, 'bbox' => [0, 0, 1, 1]], 'instancias' => []]),
            'inferencia.test/inferir/m3' => Http::response(['ejes' => 3, 'vista_vehiculo' => 'lateral', 'vehiculo' => ['categoria' => 'camion'], 'keypoints' => [], 'llantas_detalle' => []]),
            'inferencia.test/inferir/m4' => Http::response(['pasajeros' => ['conteo' => 2, 'confianza_promedio' => 0.8]]),
        ]);
        $this->actingAs($this->admin);
        $this->post('/modelos/m1/inferir', ['imagen' => $this->imagenFalsa(), 'lector' => 'todos'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('en_bd', true)->assertJsonPath('placa_normalizada', '4047CKE');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'lector=todos'));
        $this->post('/modelos/m2/inferir', ['imagen' => $this->imagenFalsa()], ['Accept' => 'application/json'])->assertJsonPath('tarifa_base.monto_bs', 15);
        $this->post('/modelos/m3/inferir', ['imagen' => $this->imagenFalsa()], ['Accept' => 'application/json'])->assertJsonPath('tarifa.monto_bs', 30);
        $this->post('/modelos/m4/inferir', ['imagen' => $this->imagenFalsa()], ['Accept' => 'application/json'])->assertJsonPath('pasajeros.conteo', 2);
    }

    public function test_admin_cambia_inference_url_en_caliente(): void
    {
        $this->actingAs($this->admin)->post('/estado/configuracion', [
            'INFERENCE_URL' => 'https://nuevo-pod-8000.proxy.runpod.net/', 'INFERENCE_TOKEN' => 'otro-token', 'OLLAMA_MODEL' => 'qwen2.5:7b',
        ])->assertSessionHas('ok');
        $this->assertSame('https://nuevo-pod-8000.proxy.runpod.net', Configuracion::query()->where('clave', 'INFERENCE_URL')->value('valor'));
        Http::fake(['nuevo-pod-8000.proxy.runpod.net/health' => Http::response(['estado' => 'ok', 'modelos_cargados' => []])]);
        $this->getJson('/estado/health')->assertOk()->assertJsonPath('ok', true);
    }

    public function test_crud_vehiculo_valida_formato_boliviano(): void
    {
        $this->actingAs($this->admin);
        $this->post('/vehiculos', ['placa' => 'ABC-123', 'categoria' => 'auto', 'ejes' => 2, 'saldo_bs' => 10])->assertSessionHasErrors('placa');
        $this->post('/vehiculos', ['placa' => '1234-abc', 'categoria' => 'bus', 'ejes' => 3, 'saldo_bs' => 50, 'activo' => '1'])->assertRedirect();
        $v = Vehiculo::query()->where('placa', '1234ABC')->first();
        $this->assertNotNull($v);
        $this->put("/vehiculos/{$v->id}", ['placa' => '1234ABC', 'categoria' => 'bus', 'ejes' => 4, 'saldo_bs' => 70, 'activo' => '1'])->assertRedirect();
        $this->assertSame(4, $v->fresh()->ejes);
        $this->delete("/vehiculos/{$v->id}")->assertRedirect();
        $this->assertNull(Vehiculo::query()->find($v->id));
    }

    public function test_atender_alerta(): void
    {
        $alerta = \App\Models\Alerta::query()->where('atendida', false)->first();
        $this->actingAs($this->admin)->post("/alertas/{$alerta->id}/atender")->assertRedirect();
        $this->assertTrue($alerta->fresh()->atendida);
    }

    public function test_exportar_bd_desde_la_web_solo_admin(): void
    {
        $this->actingAs($this->admin)->get('/estado/exportar-bd/json')->assertOk()->assertDownload();
        $this->actingAs(Usuario::factory()->create())->get('/estado/exportar-bd/sql')->assertForbidden();
    }

    public function test_exportar_bd(): void
    {
        $dir = storage_path('framework/testing/export_'.uniqid());
        $this->artisan('peaje:exportar-bd', ['--salida' => $dir])->assertSuccessful();
        $archivos = glob($dir.'/peaje_bd_*');
        $this->assertCount(2, $archivos);
        $json = json_decode(file_get_contents(collect($archivos)->first(fn ($f) => str_ends_with($f, '.json'))), true);
        $this->assertSame(22, $json['tablas']['vehiculos']['total']);
        array_map('unlink', $archivos);
        rmdir($dir);
    }
}
