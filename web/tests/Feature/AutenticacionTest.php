<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as UsuarioGoogle;
use Mockery;
use Tests\TestCase;

class AutenticacionTest extends TestCase
{
    use RefreshDatabase;

    private function simularGoogle(string $email): void
    {
        $g = (new UsuarioGoogle)->map(['id' => 'g-123', 'name' => 'Persona Prueba', 'email' => $email, 'avatar' => 'https://ejemplo.test/a.png']);
        $proveedor = Mockery::mock();
        $proveedor->shouldReceive('user')->andReturn($g);
        Socialite::shouldReceive('driver')->with('google')->andReturn($proveedor);
    }

    public function test_login_solo_ofrece_google_sin_contrasena(): void
    {
        $this->get('/login')->assertOk()->assertSee('Iniciar sesión con Google')->assertDontSee('type="password"', false);
    }

    public function test_invitado_es_redirigido_al_login(): void
    {
        $this->get('/panel')->assertRedirect('/login');
    }

    public function test_seeder_precarga_al_docente_como_administrador_activo(): void
    {
        $this->seed(DatabaseSeeder::class);
        $docente = Usuario::query()->where('email', 'doc.alvaro.pinto.ma@unifranz.edu.bo')->first();
        $this->assertNotNull($docente);
        $this->assertSame('administrador', $docente->rol);
        $this->assertTrue($docente->activo);
        $this->assertTrue(Usuario::query()->where('email', 'admin@prueba.test')->where('rol', 'administrador')->exists());
    }

    public function test_cuenta_en_lista_blanca_inicia_sesion(): void
    {
        Usuario::factory()->create(['email' => 'operador@prueba.test']);
        $this->simularGoogle('Operador@Prueba.test');
        $this->get('/auth/google/callback')->assertRedirect(route('panel'));
        $this->assertAuthenticated();
    }

    public function test_cuenta_no_autorizada_recibe_403(): void
    {
        $this->simularGoogle('intruso@gmail.com');
        $this->get('/auth/google/callback')->assertStatus(403)->assertSee('Acceso denegado: cuenta no autorizada');
        $this->assertGuest();
    }

    public function test_cuenta_inactiva_recibe_403(): void
    {
        Usuario::factory()->inactivo()->create(['email' => 'inactivo@prueba.test']);
        $this->simularGoogle('inactivo@prueba.test');
        $this->get('/auth/google/callback')->assertStatus(403);
        $this->assertGuest();
    }

    public function test_usuario_desactivado_con_sesion_abierta_es_expulsado(): void
    {
        $u = Usuario::factory()->create();
        $this->actingAs($u);
        $u->update(['activo' => false]);
        $this->get('/panel')->assertStatus(403)->assertSee('Acceso denegado');
    }

    public function test_operador_no_accede_a_administracion(): void
    {
        $this->actingAs(Usuario::factory()->create());
        $this->get('/usuarios')->assertForbidden();
        $this->get('/vehiculos/create')->assertForbidden();
        $this->post('/estado/configuracion', ['INFERENCE_URL' => 'https://x.test'])->assertForbidden();
        $this->get('/vehiculos')->assertOk();
    }

    public function test_administrador_gestiona_lista_blanca_y_no_puede_degradar_al_docente(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = Usuario::query()->where('email', 'admin@prueba.test')->first();
        $this->actingAs($admin);
        $this->post('/usuarios', ['email' => 'Nuevo@Prueba.test', 'rol' => 'operador', 'activo' => '1'])->assertRedirect('/usuarios');
        $this->assertTrue(Usuario::query()->where('email', 'nuevo@prueba.test')->exists());
        $docente = Usuario::query()->where('email', 'doc.alvaro.pinto.ma@unifranz.edu.bo')->first();
        $this->put("/usuarios/{$docente->id}", ['email' => $docente->email, 'rol' => 'operador', 'activo' => '1'])->assertSessionHas('error');
        $this->assertSame('administrador', $docente->fresh()->rol);
    }
}
