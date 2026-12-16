<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Tercero;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TerceroApiTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registrar = app(PermissionRegistrar::class);
        $this->registrar->setPermissionsTeamId(null);
    }

    protected function tearDown(): void
    {
        $this->registrar->setPermissionsTeamId(null);

        parent::tearDown();
    }

    public function test_administrador_lista_cria_consulta_atualiza_e_elimina_logicamente_terceros(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('90111111111');

        $this->solicitudConToken($token)->postJson('/api/terceros', [
            'tipo_documento' => '6',
            'numero_documento' => '20555555551',
            'razon_social' => 'Proveedor Andino S.A.C.',
            'nombre_comercial' => 'Andino',
            'correo' => 'contacto@andino.test',
            'es_proveedor' => true,
        ])->assertCreated()
            ->assertJsonPath('tercero.empresa_id', $empresa->id)
            ->assertJsonPath('tercero.es_cliente', false)
            ->assertJsonPath('tercero.es_proveedor', true)
            ->assertJsonPath('tercero.activo', true);

        $tercero = Tercero::query()->where('empresa_id', $empresa->id)->firstOrFail();

        $this->solicitudConToken($token)->getJson('/api/terceros?tipo=proveedor')
            ->assertOk()
            ->assertJsonPath('terceros.data.0.id', $tercero->id)
            ->assertJsonPath('terceros.total', 1);

        $this->solicitudConToken($token)->getJson('/api/terceros/'.$tercero->id)
            ->assertOk()
            ->assertJsonPath('tercero.razon_social', 'Proveedor Andino S.A.C.');

        $this->solicitudConToken($token)->patchJson('/api/terceros/'.$tercero->id, [
            'razon_social' => 'Proveedor Andino Actualizado',
            'es_cliente' => true,
        ])->assertOk()
            ->assertJsonPath('tercero.razon_social', 'Proveedor Andino Actualizado')
            ->assertJsonPath('tercero.es_cliente', true);

        $this->solicitudConToken($token)->deleteJson('/api/terceros/'.$tercero->id)
            ->assertOk();

        $this->assertSoftDeleted('terceros', ['id' => $tercero->id]);
        $this->solicitudConToken($token)->getJson('/api/terceros/'.$tercero->id)->assertNotFound();
    }

    public function test_empresa_activa_limita_listado_y_acceso_a_terceros_de_otra_empresa(): void
    {
        [$usuario, $empresaA, $tokenA] = $this->prepararAdministrador('90222222221');
        [, $empresaB] = $this->prepararAdministrador('90222222222');
        $terceroA = $this->crearTercero($empresaA, '30500000001', 'Cliente A');
        $terceroB = $this->crearTercero($empresaB, '30500000002', 'Cliente B');
        $usuario->empresas()->attach($empresaB->id, ['rol' => 'usuario', 'activo' => true]);

        $this->solicitudConToken($tokenA)->getJson('/api/terceros')
            ->assertOk()
            ->assertJsonCount(1, 'terceros.data')
            ->assertJsonPath('terceros.data.0.id', $terceroA->id)
            ->assertJsonMissing(['id' => $terceroB->id]);

        $this->solicitudConToken($tokenA)->withHeader('X-Empresa-Id', (string) $empresaB->id)
            ->getJson('/api/terceros')
            ->assertOk()
            ->assertJsonPath('terceros.data.0.id', $terceroA->id)
            ->assertJsonMissing(['id' => $terceroB->id]);

        $this->solicitudConToken($tokenA)->getJson('/api/terceros/'.$terceroB->id)->assertNotFound();
        $this->solicitudConToken($tokenA)->patchJson('/api/terceros/'.$terceroB->id, [
            'razon_social' => 'Acceso cruzado',
        ])->assertNotFound();
        $this->solicitudConToken($tokenA)->deleteJson('/api/terceros/'.$terceroB->id)->assertNotFound();

        $this->assertDatabaseHas('terceros', [
            'id' => $terceroB->id,
            'empresa_id' => $empresaB->id,
            'razon_social' => 'Cliente B',
            'deleted_at' => null,
        ]);
    }

    public function test_empresa_enviada_por_el_cliente_no_asigna_ni_transfiere_terceros(): void
    {
        [, $empresaA, $token] = $this->prepararAdministrador('90333333331');
        [, $empresaB] = $this->prepararAdministrador('90333333332');
        $tercero = $this->crearTercero($empresaA, '30600000001', 'Cliente Propio');

        $this->solicitudConToken($token)->postJson('/api/terceros', [
            'empresa_id' => $empresaB->id,
            'razon_social' => 'Intento de alta cruzada',
            'es_cliente' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->solicitudConToken($token)->patchJson('/api/terceros/'.$tercero->id, [
            'empresa_id' => $empresaB->id,
            'razon_social' => 'Intento de transferencia',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->assertDatabaseMissing('terceros', ['razon_social' => 'Intento de alta cruzada']);
        $this->assertDatabaseHas('terceros', [
            'id' => $tercero->id,
            'empresa_id' => $empresaA->id,
            'razon_social' => 'Cliente Propio',
        ]);
    }

    public function test_documento_es_unico_por_empresa_y_permanece_reservado_tras_soft_delete(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('90444444441');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('90444444442');
        $tercero = $this->crearTercero($empresaA, '30700000001', 'Tercero Registrado');
        $this->crearTercero($empresaA, '30700000002', 'Tercero Eliminado')->delete();

        $this->solicitudConToken($tokenA)->postJson('/api/terceros', [
            'tipo_documento' => '6',
            'numero_documento' => $tercero->numero_documento,
            'razon_social' => 'Duplicado',
            'es_cliente' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['numero_documento']);

        $this->solicitudConToken($tokenA)->postJson('/api/terceros', [
            'tipo_documento' => '6',
            'numero_documento' => '30700000002',
            'razon_social' => 'Reutilización no permitida',
            'es_cliente' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['numero_documento']);

        $this->solicitudConToken($tokenA)->postJson('/api/terceros', [
            'tipo_documento' => '1',
            'numero_documento' => $tercero->numero_documento,
            'razon_social' => 'Documento distinto por tipo',
            'es_cliente' => true,
        ])->assertCreated();

        $this->solicitudConToken($tokenB)->postJson('/api/terceros', [
            'tipo_documento' => '6',
            'numero_documento' => $tercero->numero_documento,
            'razon_social' => 'Documento permitido en otra empresa',
            'es_cliente' => true,
        ])->assertCreated();
    }

    public function test_validaciones_exigen_documento_completo_y_tipo_comercial(): void
    {
        [, , $token] = $this->prepararAdministrador('90555555551');

        $this->solicitudConToken($token)->postJson('/api/terceros', [
            'tipo_documento' => '6',
            'razon_social' => 'Documento incompleto',
            'es_cliente' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['numero_documento']);

        $this->solicitudConToken($token)->postJson('/api/terceros', [
            'razon_social' => 'Sin tipo comercial',
        ])->assertUnprocessable()->assertJsonValidationErrors(['es_cliente']);
    }

    public function test_usuario_sin_permiso_no_puede_consultar_ni_modificar_terceros(): void
    {
        [, $empresa, $tokenAdministrador] = $this->prepararAdministrador('90666666661');
        $miembro = User::factory()->create();
        $empresa->usuarios()->attach($miembro->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenMiembro = $this->crearToken($miembro, $empresa, 'miembro-sin-permisos');
        $tercero = $this->crearTercero($empresa, '30800000001', 'Tercero Protegido');

        $this->solicitudConToken($tokenMiembro)->getJson('/api/terceros')->assertForbidden();
        $this->solicitudConToken($tokenMiembro)->postJson('/api/terceros', [
            'razon_social' => 'No autorizado',
            'es_cliente' => true,
        ])->assertForbidden();
        $this->solicitudConToken($tokenMiembro)->deleteJson('/api/terceros/'.$tercero->id)->assertForbidden();

        $this->assertDatabaseHas('terceros', ['id' => $tercero->id, 'deleted_at' => null]);
        $this->solicitudConToken($tokenAdministrador)->getJson('/api/terceros')->assertOk();
    }

    public function test_sin_autenticacion_o_empresa_activa_no_se_accede_al_modulo(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador('90777777771');
        $tokenSinEmpresa = $this->crearToken($usuario, null, 'sin-empresa');

        $this->solicitudConToken($token)->getJson('/api/terceros')->assertOk();
        $this->solicitudConToken($tokenSinEmpresa)->getJson('/api/terceros')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');

        Auth::forgetGuards();
        $this->withToken('token-invalido')->getJson('/api/terceros')->assertUnauthorized();
    }

    private function prepararAdministrador(string $documento): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa '.$documento,
            'numero_documento' => $documento,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        $rol = app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        $teamAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId($teamAnterior);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin-'.$documento)];
    }

    private function crearTercero(Empresa $empresa, string $documento, string $razonSocial): Tercero
    {
        return $empresa->terceros()->create([
            'tipo_documento' => '6',
            'numero_documento' => $documento,
            'razon_social' => $razonSocial,
            'es_cliente' => true,
            'activo' => true,
        ]);
    }

    private function crearToken(User $usuario, ?Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken($nombre);

        if ($empresa !== null) {
            $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();
        }

        return $token->plainTextToken;
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
