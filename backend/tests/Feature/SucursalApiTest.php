<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SucursalApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_autenticado_lista_solo_sucursales_de_su_empresa_activa(): void
    {
        [$usuario, $empresaA, $tokenA] = $this->usuarioEmpresaYToken('30111111111');
        $empresaB = $this->crearEmpresa('30222222222');
        $this->asociar($usuario, $empresaB);
        $sucursalA = $this->crearSucursal($empresaA, 'A-01');
        $sucursalB = $this->crearSucursal($empresaB, 'B-01');
        $this->seleccionarEmpresa($tokenA, $empresaA);

        $this->solicitudConToken($tokenA)->getJson('/api/sucursales')
            ->assertOk()
            ->assertJsonCount(1, 'sucursales')
            ->assertJsonPath('sucursales.0.id', $sucursalA->id)
            ->assertJsonMissing(['id' => $sucursalB->id]);
    }

    public function test_usuario_puede_crear_sucursal_y_se_asigna_empresa_del_contexto(): void
    {
        [$usuario, $empresa, $token] = $this->usuarioEmpresaYToken('30333333333');
        $this->seleccionarEmpresa($token, $empresa);

        $this->solicitudConToken($token)->postJson('/api/sucursales', [
            'codigo' => 'CENTRAL',
            'nombre' => 'Sucursal Central',
        ])->assertCreated()
            ->assertJsonPath('sucursal.empresa_id', $empresa->id)
            ->assertJsonPath('sucursal.es_principal', false)
            ->assertJsonPath('sucursal.activo', true);

        $this->assertDatabaseHas('sucursales', [
            'empresa_id' => $empresa->id,
            'codigo' => 'CENTRAL',
            'nombre' => 'Sucursal Central',
        ]);
    }

    public function test_usuario_puede_consultar_actualizar_y_eliminar_sucursal_propia(): void
    {
        [, $empresa, $token] = $this->usuarioEmpresaYToken('30444444444');
        $sucursal = $this->crearSucursal($empresa, 'S-01');
        $this->seleccionarEmpresa($token, $empresa);

        $this->solicitudConToken($token)->getJson('/api/sucursales/'.$sucursal->id)
            ->assertOk()
            ->assertJsonPath('sucursal.id', $sucursal->id);

        $this->solicitudConToken($token)->patchJson('/api/sucursales/'.$sucursal->id, [
            'nombre' => 'Sucursal Actualizada',
        ])->assertOk()
            ->assertJsonPath('sucursal.nombre', 'Sucursal Actualizada');

        $this->solicitudConToken($token)->deleteJson('/api/sucursales/'.$sucursal->id)
            ->assertOk();

        $this->assertSoftDeleted('sucursales', ['id' => $sucursal->id]);
        $this->solicitudConToken($token)->getJson('/api/sucursales/'.$sucursal->id)
            ->assertNotFound();
    }

    public function test_sucursal_de_otra_empresa_no_puede_consultarse_modificarse_ni_eliminarse(): void
    {
        [$usuario, $empresaPropia, $token] = $this->usuarioEmpresaYToken('30555555551');
        $empresaAjena = $this->crearEmpresa('30555555552');
        $this->asociar($usuario, $empresaAjena);
        $sucursalAjena = $this->crearSucursal($empresaAjena, 'AJENA');
        $this->seleccionarEmpresa($token, $empresaPropia);

        $this->solicitudConToken($token)->getJson('/api/sucursales/'.$sucursalAjena->id)->assertNotFound();
        $this->solicitudConToken($token)->putJson('/api/sucursales/'.$sucursalAjena->id, [
            'nombre' => 'Intento de modificación',
        ])->assertNotFound();
        $this->solicitudConToken($token)->deleteJson('/api/sucursales/'.$sucursalAjena->id)->assertNotFound();

        $this->assertDatabaseHas('sucursales', [
            'id' => $sucursalAjena->id,
            'empresa_id' => $empresaAjena->id,
            'nombre' => $sucursalAjena->nombre,
            'deleted_at' => null,
        ]);
    }

    public function test_empresa_enviada_en_el_body_no_puede_asignar_ni_transferir_sucursal(): void
    {
        [$usuario, $empresaA, $token] = $this->usuarioEmpresaYToken('30666666661');
        $empresaB = $this->crearEmpresa('30666666662');
        $this->asociar($usuario, $empresaB);
        $sucursal = $this->crearSucursal($empresaA, 'PROPIA');
        $this->seleccionarEmpresa($token, $empresaA);

        $this->solicitudConToken($token)->postJson('/api/sucursales', [
            'empresa_id' => $empresaB->id,
            'codigo' => 'FALSA',
            'nombre' => 'No debe crearse',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);

        $this->solicitudConToken($token)->putJson('/api/sucursales/'.$sucursal->id, [
            'empresa_id' => $empresaB->id,
            'nombre' => 'No debe transferirse',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);

        $this->assertDatabaseMissing('sucursales', ['codigo' => 'FALSA']);
        $this->assertDatabaseHas('sucursales', [
            'id' => $sucursal->id,
            'empresa_id' => $empresaA->id,
            'nombre' => $sucursal->nombre,
        ]);
    }

    public function test_dos_usuarios_de_empresas_diferentes_mantienen_sus_sucursales_aisladas(): void
    {
        [$usuarioA, $empresaA, $tokenA] = $this->usuarioEmpresaYToken('30777777771');
        [$usuarioB, $empresaB, $tokenB] = $this->usuarioEmpresaYToken('30777777772');
        $sucursalA = $this->crearSucursal($empresaA, 'US-A');
        $sucursalB = $this->crearSucursal($empresaB, 'US-B');
        $this->seleccionarEmpresa($tokenA, $empresaA);
        $this->seleccionarEmpresa($tokenB, $empresaB);

        $this->solicitudConToken($tokenA)->getJson('/api/sucursales')
            ->assertOk()->assertJsonCount(1, 'sucursales')
            ->assertJsonPath('sucursales.0.id', $sucursalA->id);
        $this->solicitudConToken($tokenB)->getJson('/api/sucursales')
            ->assertOk()->assertJsonCount(1, 'sucursales')
            ->assertJsonPath('sucursales.0.id', $sucursalB->id);
    }

    public function test_usuario_con_dos_empresas_no_accede_a_sucursales_fuera_de_la_seleccion_del_token(): void
    {
        [$usuario, $empresaA, $token] = $this->usuarioEmpresaYToken('30888888881');
        $empresaB = $this->crearEmpresa('30888888882');
        $this->asociar($usuario, $empresaB);
        $sucursalA = $this->crearSucursal($empresaA, 'DOS-A');
        $sucursalB = $this->crearSucursal($empresaB, 'DOS-B');
        $this->seleccionarEmpresa($token, $empresaA);

        $this->solicitudConToken($token)->getJson('/api/sucursales/'.$sucursalB->id)->assertNotFound();
        $this->solicitudConToken($token)->getJson('/api/sucursales')
            ->assertOk()->assertJsonCount(1, 'sucursales')
            ->assertJsonPath('sucursales.0.id', $sucursalA->id)
            ->assertJsonMissing(['id' => $sucursalB->id]);
    }

    public function test_solicitudes_sin_empresa_activa_o_sin_autenticacion_se_rechazan(): void
    {
        [, , $token] = $this->usuarioEmpresaYToken('30999999991');

        $this->solicitudConToken($token)->getJson('/api/sucursales')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');

        Auth::forgetGuards();
        $this->withToken('token-invalido')->getJson('/api/sucursales')->assertUnauthorized();

        Auth::forgetGuards();
        $this->withToken('token-invalido')->postJson('/api/sucursales', [])->assertUnauthorized();
    }

    public function test_codigo_es_unico_por_empresa_y_sigue_reservado_despues_de_soft_delete(): void
    {
        [, $empresaA, $tokenA] = $this->usuarioEmpresaYToken('31010101010');
        [$usuarioB, $empresaB, $tokenB] = $this->usuarioEmpresaYToken('31020202020');
        $this->crearSucursal($empresaA, 'MISMO');
        $this->seleccionarEmpresa($tokenA, $empresaA);
        $this->solicitudConToken($tokenA)->postJson('/api/sucursales', [
            'codigo' => 'MISMO', 'nombre' => 'Duplicada',
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigo']);

        // La restricción única real incluye las filas eliminadas lógicamente.
        $this->crearSucursal($empresaA, 'BORRADA')->delete();
        $this->solicitudConToken($tokenA)->postJson('/api/sucursales', [
            'codigo' => 'BORRADA', 'nombre' => 'Código reservado',
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigo']);

        $this->seleccionarEmpresa($tokenB, $empresaB);
        $this->solicitudConToken($tokenB)->postJson('/api/sucursales', [
            'codigo' => 'MISMO', 'nombre' => 'Válida en otra empresa',
        ])->assertCreated();
    }

    public function test_solo_hay_una_sucursal_principal_activa_por_empresa_y_no_afecta_otras(): void
    {
        [$usuario, $empresaA, $token] = $this->usuarioEmpresaYToken('31111111111');
        $empresaB = $this->crearEmpresa('31222222222');
        $this->asociar($usuario, $empresaB);
        $this->asignarPermisosSucursal($usuario, $empresaB);
        $this->seleccionarEmpresa($token, $empresaA);

        $principalA1 = $this->crearDesdeApi($token, 'A-1', true);
        $this->seleccionarEmpresa($token, $empresaB);
        $principalB = $this->crearDesdeApi($token, 'B-1', true);
        $this->seleccionarEmpresa($token, $empresaA);
        $principalA2 = $this->crearDesdeApi($token, 'A-2', true);

        $this->assertDatabaseHas('sucursales', ['id' => $principalA1, 'empresa_id' => $empresaA->id, 'es_principal' => false]);
        $this->assertDatabaseHas('sucursales', ['id' => $principalA2, 'empresa_id' => $empresaA->id, 'es_principal' => true]);
        $this->assertDatabaseHas('sucursales', ['id' => $principalB, 'empresa_id' => $empresaB->id, 'es_principal' => true]);
        $this->assertSame(1, $empresaA->sucursales()->where('es_principal', true)->count());
        $this->assertSame(1, $empresaB->sucursales()->where('es_principal', true)->count());
    }

    public function test_permisos_de_sucursales_se_exigen_en_el_servidor_y_son_especificos_de_la_empresa_activa(): void
    {
        [$administrador, $empresaA, $token] = $this->usuarioEmpresaYToken('31333333331');
        $empresaB = $this->crearEmpresa('31333333332');
        $this->asociar($administrador, $empresaB);
        $sucursalA = $this->crearSucursal($empresaA, 'PERM-A');
        $this->seleccionarEmpresa($token, $empresaB);

        $this->solicitudConToken($token)->getJson('/api/sucursales')->assertForbidden();
        $this->solicitudConToken($token)->postJson('/api/sucursales', [
            'codigo' => 'SIN-PERMISO', 'nombre' => 'No autorizada',
        ])->assertForbidden();
        $this->solicitudConToken($token)->getJson('/api/sucursales/'.$sucursalA->id)->assertForbidden();

        $miembro = User::factory()->create();
        $this->asociar($miembro, $empresaA);
        $tokenMiembro = $miembro->createToken('miembro-sin-permisos')->plainTextToken;
        $this->seleccionarEmpresa($tokenMiembro, $empresaA);

        $this->solicitudConToken($tokenMiembro)->getJson('/api/sucursales')->assertForbidden();
        $this->solicitudConToken($tokenMiembro)->patchJson('/api/sucursales/'.$sucursalA->id, [
            'nombre' => 'Intento no autorizado',
        ])->assertForbidden();
        $this->solicitudConToken($tokenMiembro)->deleteJson('/api/sucursales/'.$sucursalA->id)->assertForbidden();

        $this->assertDatabaseMissing('sucursales', ['codigo' => 'SIN-PERMISO']);
        $this->assertDatabaseHas('sucursales', ['id' => $sucursalA->id, 'nombre' => $sucursalA->nombre, 'deleted_at' => null]);
    }

    private function usuarioEmpresaYToken(string $documento): array
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa($documento);
        $this->asociar($usuario, $empresa);
        $this->asignarPermisosSucursal($usuario, $empresa);
        $token = $usuario->createToken('prueba-sucursales-'.$documento)->plainTextToken;

        return [$usuario, $empresa, $token];
    }

    private function crearEmpresa(string $documento): Empresa
    {
        return Empresa::create([
            'razon_social' => 'Empresa '.$documento,
            'numero_documento' => $documento,
            'activo' => true,
        ]);
    }

    private function asociar(User $usuario, Empresa $empresa): void
    {
        $usuario->empresas()->attach($empresa->id, ['rol' => 'administrador', 'activo' => true]);
    }

    private function asignarPermisosSucursal(User $usuario, Empresa $empresa): void
    {
        $registrar = app(PermissionRegistrar::class);
        $teamAnterior = $registrar->getPermissionsTeamId();

        try {
            $registrar->setPermissionsTeamId($empresa->getKey());
            $permisos = collect(['sucursales.ver', 'sucursales.crear', 'sucursales.editar', 'sucursales.eliminar'])
                ->map(fn (string $nombre): Permission => Permission::findOrCreate($nombre, 'web'));
            $rol = Role::create([
                'empresa_id' => $empresa->getKey(),
                'name' => 'Administrador de sucursales',
                'guard_name' => 'web',
            ]);
            $rol->syncPermissions($permisos);
            $usuario->unsetRelation('roles')->unsetRelation('permissions')->assignRole($rol);
        } finally {
            $registrar->setPermissionsTeamId($teamAnterior);
            $registrar->forgetCachedPermissions();
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    private function crearSucursal(Empresa $empresa, string $codigo): Sucursal
    {
        return $empresa->sucursales()->create([
            'codigo' => $codigo,
            'nombre' => 'Sucursal '.$codigo,
        ]);
    }

    private function seleccionarEmpresa(string $token, Empresa $empresa): void
    {
        $this->solicitudConToken($token)
            ->putJson('/api/empresa-activa', ['empresa_id' => $empresa->id])
            ->assertOk();
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    private function crearDesdeApi(string $token, string $codigo, bool $principal): int
    {
        $response = $this->solicitudConToken($token)->postJson('/api/sucursales', [
            'codigo' => $codigo,
            'nombre' => 'Principal '.$codigo,
            'es_principal' => $principal,
        ])->assertCreated();

        return (int) $response->json('sucursal.id');
    }
}
