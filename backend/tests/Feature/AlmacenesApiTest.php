<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\Empresa;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AlmacenesApiTest extends TestCase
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

    public function test_administrador_crea_consulta_actualiza_y_elimina_logicamente_almacen(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('92111111111');

        $this->solicitudConToken($token)->postJson('/api/almacenes', [
            'codigo' => 'CENTRAL',
            'nombre' => 'Almacén Central',
            'direccion' => 'Av. Principal 100',
        ])->assertCreated()
            ->assertJsonPath('almacen.empresa_id', $empresa->id)
            ->assertJsonPath('almacen.activo', true);

        $almacen = Almacen::query()->where('empresa_id', $empresa->id)->firstOrFail();
        $this->solicitudConToken($token)->getJson('/api/almacenes?buscar=CENTRAL')
            ->assertOk()
            ->assertJsonPath('almacenes.data.0.id', $almacen->id);
        $this->solicitudConToken($token)->getJson('/api/almacenes/'.$almacen->id)
            ->assertOk()
            ->assertJsonPath('almacen.nombre', 'Almacén Central');
        $this->solicitudConToken($token)->patchJson('/api/almacenes/'.$almacen->id, [
            'nombre' => 'Central actualizado',
            'activo' => false,
        ])->assertOk()
            ->assertJsonPath('almacen.nombre', 'Central actualizado')
            ->assertJsonPath('almacen.activo', false);

        $this->solicitudConToken($token)->deleteJson('/api/almacenes/'.$almacen->id)->assertOk();
        $this->assertSoftDeleted('almacenes', ['id' => $almacen->id]);
        $this->solicitudConToken($token)->getJson('/api/almacenes/'.$almacen->id)->assertNotFound();
    }

    public function test_almacenes_aislados_por_empresa_y_codigo_puede_repetirse_en_otra(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('92222222221');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('92222222222');
        $almacenA = $this->crearAlmacen($empresaA, 'LOCAL', 'Almacén A');
        $almacenB = $this->crearAlmacen($empresaB, 'LOCAL', 'Almacén B');

        $this->solicitudConToken($tokenA)->getJson('/api/almacenes')
            ->assertOk()
            ->assertJsonCount(1, 'almacenes.data')
            ->assertJsonPath('almacenes.data.0.id', $almacenA->id)
            ->assertJsonMissing(['id' => $almacenB->id]);
        $this->solicitudConToken($tokenA)->getJson('/api/almacenes/'.$almacenB->id)->assertNotFound();
        $this->solicitudConToken($tokenA)->putJson('/api/almacenes/'.$almacenB->id, [
            'nombre' => 'Transferido',
        ])->assertNotFound();
        $this->solicitudConToken($tokenA)->deleteJson('/api/almacenes/'.$almacenB->id)->assertNotFound();

        $this->solicitudConToken($tokenA)->postJson('/api/almacenes', [
            'empresa_id' => $empresaB->id,
            'codigo' => 'OTRA',
            'nombre' => 'No se debe transferir',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->solicitudConToken($tokenB)->getJson('/api/almacenes')->assertOk();
        $this->assertDatabaseHas('almacenes', [
            'id' => $almacenB->id,
            'empresa_id' => $empresaB->id,
            'nombre' => 'Almacén B',
            'deleted_at' => null,
        ]);
    }

    public function test_codigo_unico_por_empresa_y_reservado_despues_de_eliminar_logicamente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('92333333331');
        $almacen = $this->crearAlmacen($empresa, 'A-01', 'Almacén original');
        $this->crearAlmacen($empresa, 'BORRADO', 'Almacén eliminado')->delete();

        $this->solicitudConToken($token)->postJson('/api/almacenes', [
            'codigo' => 'A-01',
            'nombre' => 'Código duplicado',
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigo']);
        $this->solicitudConToken($token)->postJson('/api/almacenes', [
            'codigo' => 'BORRADO',
            'nombre' => 'Código reservado',
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigo']);

        $this->assertDatabaseHas('almacenes', ['id' => $almacen->id, 'deleted_at' => null]);
    }

    public function test_almacen_se_asocia_solo_a_una_sucursal_activa_de_la_misma_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('92333333332');
        [, $empresaB] = $this->prepararAdministrador('92333333333');
        $sucursalA = $empresaA->sucursales()->create([
            'codigo' => 'A-01', 'nombre' => 'Sucursal A', 'activo' => true,
        ]);
        $sucursalAjena = $empresaB->sucursales()->create([
            'codigo' => 'B-01', 'nombre' => 'Sucursal B', 'activo' => true,
        ]);

        $this->solicitudConToken($tokenA)->postJson('/api/almacenes', [
            'codigo' => 'AJENO', 'nombre' => 'No asignado', 'sucursal_id' => $sucursalAjena->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['sucursal_id']);

        $this->solicitudConToken($tokenA)->postJson('/api/almacenes', [
            'codigo' => 'LOCAL', 'nombre' => 'Local A', 'sucursal_id' => $sucursalA->id,
        ])->assertCreated();

        $this->solicitudConToken($tokenA)->getJson('/api/almacenes')
            ->assertOk()
            ->assertJsonPath('almacenes.data.0.sucursal.id', $sucursalA->id)
            ->assertJsonPath('almacenes.data.0.sucursal.nombre', 'Sucursal A');
        $this->assertDatabaseHas('almacenes', [
            'empresa_id' => $empresaA->id, 'codigo' => 'LOCAL', 'sucursal_id' => $sucursalA->id,
        ]);
    }

    public function test_permiso_de_consulta_no_permite_administrar_almacenes(): void
    {
        [, $empresa] = $this->prepararAdministrador('92444444441');
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $rol = Role::query()
            ->where('empresa_id', $empresa->id)
            ->where('codigo_sistema', 'supervisor')
            ->firstOrFail();

        $this->registrar->setPermissionsTeamId($empresa->id);
        try {
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }

        $token = $this->crearToken($usuario, $empresa, 'supervisor');
        $this->solicitudConToken($token)->getJson('/api/almacenes')->assertOk();
        $this->solicitudConToken($token)->postJson('/api/almacenes', [
            'codigo' => 'NUEVO',
            'nombre' => 'No autorizado',
        ])->assertForbidden();
    }

    public function test_una_solicitud_sin_empresa_activa_o_sin_autenticacion_es_rechazada(): void
    {
        [$usuario, $empresa] = $this->prepararAdministrador('92555555551');
        $tokenSinEmpresa = $usuario->createToken('sin-empresa')->plainTextToken;

        $this->solicitudConToken($tokenSinEmpresa)->getJson('/api/almacenes')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');
        $token = $this->crearToken($usuario, $empresa, 'con-empresa');
        $this->solicitudConToken($token)->getJson('/api/almacenes')->assertOk();

        Auth::forgetGuards();
        $this->withToken('token-invalido')->getJson('/api/almacenes')->assertUnauthorized();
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
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin-'.$documento)];
    }

    private function crearAlmacen(Empresa $empresa, string $codigo, string $nombre): Almacen
    {
        return $empresa->almacenes()->create([
            'codigo' => $codigo,
            'nombre' => $nombre,
            'activo' => true,
        ]);
    }

    private function crearToken(User $usuario, Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken($nombre);
        $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return $token->plainTextToken;
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
