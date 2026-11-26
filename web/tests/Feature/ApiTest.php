<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\Caseta;
use App\Models\Paso;
use App\Models\Usuario;
use App\Models\Vehiculo;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function tokenInfo(string $email, string $aud = 'web-client-id.apps.googleusercontent.com'): void
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response([
            'iss' => 'https://accounts.google.com', 'aud' => $aud, 'email' => $email, 'email_verified' => 'true',
            'sub' => '1234567890', 'name' => 'Prueba', 'picture' => 'https://ejemplo.test/p.png',
        ])]);
    }

    public function test_auth_google_emite_token_para_cuenta_autorizada(): void
    {
        $this->tokenInfo('doc.alvaro.pinto.ma@unifranz.edu.bo');
        $r = $this->postJson('/api/v1/auth/google', ['id_token' => 'id-token-falso'])->assertOk()
            ->assertJsonPath('usuario.rol', 'administrador')->assertJsonStructure(['token', 'tipo', 'usuario']);
        $this->withToken($r->json('token'))->getJson('/api/v1/yo')->assertOk()->assertJsonPath('usuario.email', 'doc.alvaro.pinto.ma@unifranz.edu.bo');
    }

    public function test_auth_google_rechaza_cuenta_no_autorizada_con_403(): void
    {
        $this->tokenInfo('alguien@gmail.com');
        $this->postJson('/api/v1/auth/google', ['id_token' => 'x'])->assertStatus(403)
            ->assertJsonPath('message', 'Acceso denegado: cuenta no autorizada');
    }

    public function test_auth_google_rechaza_token_de_otra_aplicacion(): void
    {
        $this->tokenInfo('doc.alvaro.pinto.ma@unifranz.edu.bo', 'otra-app.apps.googleusercontent.com');
        $this->postJson('/api/v1/auth/google', ['id_token' => 'x'])->assertStatus(401);
    }

    public function test_api_exige_token_sanctum(): void
    {
        $this->getJson('/api/v1/casetas')->assertUnauthorized();
        $this->postJson('/api/v1/agente/chat', ['mensaje' => 'hola'])->assertUnauthorized();
    }

    public function test_frame_registra_paso_autorizado_y_descuenta_saldo(): void
    {
        Sanctum::actingAs(Usuario::factory()->create());
        $saldo = (float) Vehiculo::query()->where('placa', '5705KUE')->value('saldo_bs');
        Http::fake(['inferencia.test/inferir*' => Http::response($this->inferenciaFalsa('5705KUE', 'auto', 2, 3))]);
        $caseta = Caseta::query()->first();

        $r = $this->post('/api/v1/pasos/frame', ['imagen' => $this->imagenFalsa(), 'caseta_id' => $caseta->id, 'modo' => 'manual'],
            ['Accept' => 'application/json'])->assertOk();

        $r->assertJsonPath('registrado', true)->assertJsonPath('paso.estado_paso', 'autorizado')
            ->assertJsonPath('paso.pasajeros', 3)->assertJsonPath('senal_arduino', 'G');
        $this->assertEqualsWithDelta($saldo - 6.0, (float) Vehiculo::query()->where('placa', '5705KUE')->value('saldo_bs'), 0.001);
        Http::assertSent(fn ($req) => $req->hasHeader('X-API-Token', 'token-de-prueba'));
        $paso = Paso::query()->latest('id')->first();
        $this->assertSame('movil', $paso->origen);
        $this->assertStringStartsWith('evidencias/', $paso->imagen_evidencia_path);
    }

    public function test_frame_placa_no_registrada_genera_alerta_de_evasion(): void
    {
        Sanctum::actingAs(Usuario::factory()->create());
        Http::fake(['inferencia.test/*' => Http::response($this->inferenciaFalsa('9999ZZZ', 'camion', 3))]);
        $this->post('/api/v1/pasos/frame', ['imagen' => $this->imagenFalsa()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('paso.estado_paso', 'evasion')->assertJsonPath('senal_arduino', 'R')
            ->assertJsonPath('tarifa.monto_bs', 30);
        $this->assertTrue(Alerta::query()->where('placa', '9999ZZZ')->where('tipo', 'evasion')->exists());
    }

    public function test_frame_sin_saldo_genera_alerta(): void
    {
        Sanctum::actingAs(Usuario::factory()->create());
        Http::fake(['inferencia.test/*' => Http::response($this->inferenciaFalsa('2374YSL', 'auto', null))]);
        $this->post('/api/v1/pasos/frame', ['imagen' => $this->imagenFalsa()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('paso.estado_paso', 'sin_saldo')->assertJsonPath('paso.ejes', 2);
        $this->assertTrue(Alerta::query()->where('placa', '2374YSL')->where('tipo', 'sin_saldo')->exists());
    }

    public function test_modo_continuo_no_registra_sin_placa_y_no_duplica(): void
    {
        Sanctum::actingAs(Usuario::factory()->create());
        $caseta = Caseta::query()->first();
        Http::fake(['inferencia.test/*' => Http::sequence()
            ->push($this->inferenciaFalsa(null))
            ->push($this->inferenciaFalsa('4047CKE'))
            ->push($this->inferenciaFalsa('4047CKE'))]);
        $antes = Paso::query()->count();
        $datos = ['caseta_id' => $caseta->id, 'modo' => 'continuo'];
        $this->post('/api/v1/pasos/frame', $datos + ['imagen' => $this->imagenFalsa()], ['Accept' => 'application/json'])->assertJsonPath('registrado', false);
        $this->post('/api/v1/pasos/frame', $datos + ['imagen' => $this->imagenFalsa()], ['Accept' => 'application/json'])->assertJsonPath('registrado', true);
        $this->post('/api/v1/pasos/frame', $datos + ['imagen' => $this->imagenFalsa()], ['Accept' => 'application/json'])->assertJsonPath('duplicado', true);
        $this->assertSame($antes + 1, Paso::query()->count());
    }

    public function test_frame_responde_503_si_runpod_no_esta_disponible(): void
    {
        Sanctum::actingAs(Usuario::factory()->create());
        Http::fake(['inferencia.test/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('caído')]);
        $this->post('/api/v1/pasos/frame', ['imagen' => $this->imagenFalsa()], ['Accept' => 'application/json'])
            ->assertStatus(503)->assertJsonPath('inferencia_disponible', false);
    }

    public function test_consultar_placa_historial_y_resumen_de_caseta(): void
    {
        Sanctum::actingAs(Usuario::factory()->create());
        $this->postJson('/api/v1/placas/consultar', ['placa' => '57O5-KUE'])->assertOk()
            ->assertJsonPath('estado_placa.codigo', 1)->assertJsonPath('placa', '5705KUE');
        $this->getJson('/api/v1/placas/5705KUE/historial')->assertOk()->assertJsonPath('registrada', true)->assertJsonCount(2, 'pasos');
        $caseta = Caseta::query()->first();
        $this->getJson("/api/v1/casetas/{$caseta->id}/resumen")->assertOk()->assertJsonStructure(['caseta', 'hoy' => ['pasos', 'recaudacion_bs'], 'alertas_activas']);
        $this->getJson('/api/v1/casetas')->assertOk()->assertJsonCount(4, 'casetas');
    }

    public function test_consultar_placa_por_imagen_usa_m1(): void
    {
        Sanctum::actingAs(Usuario::factory()->create());
        Http::fake(['inferencia.test/inferir/m1*' => Http::response(['placa' => ['texto' => '503XKE', 'confianza' => 0.88]])]);
        $this->post('/api/v1/placas/consultar-imagen', ['imagen' => $this->imagenFalsa()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('estado_placa.codigo', 3);
    }

    public function test_agente_api_devuelve_referencias_absolutas(): void
    {
        Sanctum::actingAs(Usuario::factory()->create());
        $this->postJson('/api/v1/agente/chat', ['mensaje' => '¿pasó la 5705KUE?'])->assertOk()
            ->assertJsonPath('estado_placa.codigo', 1)->assertJsonStructure(['referencias' => [['titulo', 'url', 'url_absoluta']]]);
    }
}
