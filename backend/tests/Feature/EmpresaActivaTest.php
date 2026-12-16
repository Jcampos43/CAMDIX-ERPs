<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmpresaActivaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['auth:sanctum', 'empresa.contexto'])
            ->get('/api/pruebas/empresa-contexto', function (Request $request) {
                /** @var Empresa $empresa */
                $empresa = $request->attributes->get('empresa_actual');

                return response()->json([
                    'empresa_id' => $empresa->getKey(),
                ]);
            });
    }

    public function test_token_puede_seleccionar_una_empresa_de_su_usuario(): void
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa('20111111111');
        $this->asociar($usuario, $empresa);
        $token = $usuario->createToken('dispositivo-a');

        $response = $this->withToken($token->plainTextToken)
            ->putJson('/api/empresa-activa', ['empresa_id' => $empresa->id]);

        $response->assertOk()
            ->assertJsonPath('message', 'Empresa activa actualizada para este token.')
            ->assertJsonPath('empresa.id', $empresa->id);

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->accessToken->id,
            'empresa_id' => $empresa->id,
        ]);
    }

    public function test_token_no_puede_seleccionar_empresa_ajena_y_no_revela_si_existe(): void
    {
        $usuario = User::factory()->create();
        $otroUsuario = User::factory()->create();
        $empresaAjena = $this->crearEmpresa('20222222222');
        $this->asociar($otroUsuario, $empresaAjena);
        $token = $usuario->createToken('dispositivo-a');

        $respuestaEmpresaAjena = $this->withToken($token->plainTextToken)
            ->putJson('/api/empresa-activa', ['empresa_id' => $empresaAjena->id]);
        $respuestaInexistente = $this->withToken($token->plainTextToken)
            ->putJson('/api/empresa-activa', ['empresa_id' => 999999]);

        $respuestaEmpresaAjena->assertNotFound()
            ->assertJsonPath('code', 'empresa_no_disponible');
        $this->assertSame($respuestaEmpresaAjena->json(), $respuestaInexistente->json());
        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->accessToken->id,
            'empresa_id' => null,
        ]);
    }

    public function test_no_se_puede_seleccionar_una_empresa_inactiva(): void
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa('20333333333', activo: false);
        $this->asociar($usuario, $empresa);
        $token = $usuario->createToken('dispositivo-a');

        $this->withToken($token->plainTextToken)
            ->putJson('/api/empresa-activa', ['empresa_id' => $empresa->id])
            ->assertNotFound()
            ->assertJsonPath('code', 'empresa_no_disponible');
    }

    public function test_no_se_puede_seleccionar_una_empresa_con_asociacion_inactiva(): void
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa('20444444444');
        $this->asociar($usuario, $empresa, activo: false);
        $token = $usuario->createToken('dispositivo-a');

        $this->withToken($token->plainTextToken)
            ->putJson('/api/empresa-activa', ['empresa_id' => $empresa->id])
            ->assertNotFound()
            ->assertJsonPath('code', 'empresa_no_disponible');
    }

    public function test_consulta_devuelve_la_empresa_activa_del_token(): void
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa('20555555555');
        $this->asociar($usuario, $empresa);
        $token = $usuario->createToken('dispositivo-a');

        $this->withToken($token->plainTextToken)
            ->putJson('/api/empresa-activa', ['empresa_id' => $empresa->id])
            ->assertOk();

        $this->withToken($token->plainTextToken)
            ->getJson('/api/empresa-activa')
            ->assertOk()
            ->assertJsonPath('empresa.id', $empresa->id);
    }

    public function test_elimina_la_empresa_activa_del_token_actual(): void
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa('20666666666');
        $this->asociar($usuario, $empresa);
        $token = $usuario->createToken('dispositivo-a');

        $this->withToken($token->plainTextToken)
            ->putJson('/api/empresa-activa', ['empresa_id' => $empresa->id])
            ->assertOk();

        $this->withToken($token->plainTextToken)
            ->deleteJson('/api/empresa-activa')
            ->assertOk()
            ->assertJsonPath('message', 'Empresa activa eliminada de este token.');

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->accessToken->id,
            'empresa_id' => null,
        ]);
    }

    public function test_token_sin_empresa_seleccionada_no_accede_a_rutas_con_contexto(): void
    {
        $usuario = User::factory()->create();
        $token = $usuario->createToken('dispositivo-a');

        $this->withToken($token->plainTextToken)
            ->getJson('/api/pruebas/empresa-contexto')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');
    }

    public function test_dos_tokens_del_mismo_usuario_conservan_empresas_independientes(): void
    {
        $usuario = User::factory()->create();
        $empresaA = $this->crearEmpresa('20777777777');
        $empresaB = $this->crearEmpresa('20888888888');
        $this->asociar($usuario, $empresaA);
        $this->asociar($usuario, $empresaB);
        $tokenA = $usuario->createToken('dispositivo-a');
        $tokenB = $usuario->createToken('dispositivo-b');

        Auth::forgetGuards();
        $this->withToken($tokenA->plainTextToken)
            ->putJson('/api/empresa-activa', ['empresa_id' => $empresaA->id])
            ->assertOk();

        Auth::forgetGuards();
        $this->withToken($tokenB->plainTextToken)
            ->putJson('/api/empresa-activa', ['empresa_id' => $empresaB->id])
            ->assertOk();

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $tokenA->accessToken->id,
            'empresa_id' => $empresaA->id,
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $tokenB->accessToken->id,
            'empresa_id' => $empresaB->id,
        ]);

        Auth::forgetGuards();
        $this->withToken($tokenA->plainTextToken)
            ->getJson('/api/empresa-activa')
            ->assertOk()
            ->assertJsonPath('empresa.id', $empresaA->id);

        Auth::forgetGuards();
        $this->withToken($tokenB->plainTextToken)
            ->getJson('/api/empresa-activa')
            ->assertOk()
            ->assertJsonPath('empresa.id', $empresaB->id);
    }

    public function test_cabecera_o_parametro_del_cliente_no_reemplazan_el_contexto_del_token(): void
    {
        $usuario = User::factory()->create();
        $empresaA = $this->crearEmpresa('20777777778');
        $empresaB = $this->crearEmpresa('20888888889');
        $this->asociar($usuario, $empresaA);
        $this->asociar($usuario, $empresaB);
        $token = $usuario->createToken('dispositivo-a');

        $this->withToken($token->plainTextToken)
            ->putJson('/api/empresa-activa', ['empresa_id' => $empresaA->id])
            ->assertOk();

        Auth::forgetGuards();
        $this->withToken($token->plainTextToken)
            ->withHeader('X-Empresa-Id', (string) $empresaB->id)
            ->getJson('/api/pruebas/empresa-contexto?empresa_id='.$empresaB->id)
            ->assertOk()
            ->assertJsonPath('empresa_id', $empresaA->id);
    }

    public function test_empresa_deshabilitada_invalida_y_limpia_el_contexto_del_token(): void
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa('20999999991');
        $this->asociar($usuario, $empresa);
        $token = $usuario->createToken('dispositivo-a');

        $this->withToken($token->plainTextToken)
            ->putJson('/api/empresa-activa', ['empresa_id' => $empresa->id])
            ->assertOk();

        $empresa->update(['activo' => false]);

        $this->withToken($token->plainTextToken)
            ->getJson('/api/pruebas/empresa-contexto')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->accessToken->id,
            'empresa_id' => null,
        ]);
    }

    public function test_asociacion_deshabilitada_invalida_y_limpia_el_contexto_del_token(): void
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa('20999999992');
        $this->asociar($usuario, $empresa);
        $token = $usuario->createToken('dispositivo-a');

        $this->withToken($token->plainTextToken)
            ->putJson('/api/empresa-activa', ['empresa_id' => $empresa->id])
            ->assertOk();

        $usuario->empresaUsuarios()
            ->where('empresa_id', $empresa->id)
            ->update(['activo' => false]);

        $this->withToken($token->plainTextToken)
            ->getJson('/api/pruebas/empresa-contexto')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->accessToken->id,
            'empresa_id' => null,
        ]);
    }

    public function test_solicitudes_sin_autenticacion_se_rechazan(): void
    {
        $this->putJson('/api/empresa-activa', ['empresa_id' => 1])->assertUnauthorized();
        $this->getJson('/api/empresa-activa')->assertUnauthorized();
        $this->deleteJson('/api/empresa-activa')->assertUnauthorized();
        $this->getJson('/api/pruebas/empresa-contexto')->assertUnauthorized();
    }

    public function test_autenticacion_sin_token_persistente_recibe_respuesta_controlada(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/empresa-activa')
            ->assertStatus(409)
            ->assertJsonPath('code', 'token_api_requerido');

        $this->getJson('/api/pruebas/empresa-contexto')
            ->assertStatus(409)
            ->assertJsonPath('code', 'token_api_requerido');
    }

    public function test_empresa_eliminada_logicamente_invalida_la_seleccion(): void
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa('20999999993');
        $this->asociar($usuario, $empresa);
        $token = $usuario->createToken('dispositivo-a');

        $this->withToken($token->plainTextToken)
            ->putJson('/api/empresa-activa', ['empresa_id' => $empresa->id])
            ->assertOk();

        $empresa->delete();

        $this->withToken($token->plainTextToken)
            ->getJson('/api/empresa-activa')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->accessToken->id,
            'empresa_id' => null,
        ]);
    }

    private function crearEmpresa(string $numeroDocumento, bool $activo = true): Empresa
    {
        return Empresa::create([
            'razon_social' => 'Empresa '.$numeroDocumento,
            'numero_documento' => $numeroDocumento,
            'activo' => $activo,
        ]);
    }

    private function asociar(User $usuario, Empresa $empresa, bool $activo = true): void
    {
        $usuario->empresas()->attach($empresa->id, [
            'rol' => 'administrador',
            'activo' => $activo,
        ]);
    }
}
