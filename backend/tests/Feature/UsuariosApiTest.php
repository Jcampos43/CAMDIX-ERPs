<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Support\PermisosRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UsuariosApiTest extends TestCase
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

    public function test_usuario_no_autenticado_no_puede_consultar_ni_modificar_miembros(): void
    {
        $this->getJson('/api/usuarios')->assertUnauthorized();
        $this->postJson('/api/usuarios', [])->assertUnauthorized();
        $this->getJson('/api/usuarios/1')->assertUnauthorized();
        $this->patchJson('/api/usuarios/1/membresia', ['activo' => false])->assertUnauthorized();
    }

    public function test_administrador_lista_solo_miembros_de_su_empresa_y_puede_filtrar_estado(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('60111111111');
        $empresaB = $this->crearEmpresa('60111111112');
        [$miembroActivo] = $this->crearMiembro($empresaA, 'miembro-a-activo');
        [$miembroInactivo] = $this->crearMiembro($empresaA, 'miembro-a-inactivo', activo: false);
        [$miembroB] = $this->crearMiembro($empresaB, 'miembro-b');

        $this->solicitudConToken($tokenA)
            ->getJson('/api/usuarios')
            ->assertOk()
            ->assertJsonCount(3, 'usuarios')
            ->assertJsonFragment(['correo' => $miembroActivo->email])
            ->assertJsonFragment(['correo' => $miembroInactivo->email])
            ->assertJsonMissing(['correo' => $miembroB->email]);

        $this->solicitudConToken($tokenA)
            ->getJson('/api/usuarios?activo=0')
            ->assertOk()
            ->assertJsonCount(1, 'usuarios')
            ->assertJsonPath('usuarios.0.usuario.correo', $miembroInactivo->email)
            ->assertJsonPath('usuarios.0.membresia.activa', false);
    }

    public function test_detalle_y_empresas_de_un_miembro_no_revelan_otras_empresas(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('60222222221');
        $empresaB = $this->crearEmpresa('60222222222');
        [$miembro] = $this->crearMiembro($empresaA, 'miembro-dos-empresas');
        $miembro->empresas()->attach($empresaB->id, ['rol' => 'usuario', 'activo' => true]);

        $this->solicitudConToken($tokenA)
            ->getJson('/api/usuarios/'.$miembro->id)
            ->assertOk()
            ->assertJsonPath('membresia.usuario.id', $miembro->id)
            ->assertJsonPath('membresia.usuario.correo', $miembro->email)
            ->assertJsonPath('membresia.membresia.activa', true);

        $this->solicitudConToken($tokenA)
            ->getJson('/api/usuarios/'.$miembro->id.'/empresas')
            ->assertOk()
            ->assertJsonCount(1, 'empresas')
            ->assertJsonPath('empresas.0.id', $empresaA->id)
            ->assertJsonMissing(['id' => $empresaB->id])
            ->assertJsonMissing(['razon_social' => $empresaB->razon_social]);

        [$soloB] = $this->crearMiembro($empresaB, 'solo-empresa-b');

        $this->solicitudConToken($tokenA)
            ->getJson('/api/usuarios/'.$soloB->id)
            ->assertNotFound();

        $this->solicitudConToken($tokenA)
            ->getJson('/api/usuarios/'.$soloB->id.'/empresas')
            ->assertNotFound();
    }

    public function test_administrador_incorpora_una_cuenta_existente_con_rol_de_su_empresa(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('60333333331');
        $destino = User::factory()->create();
        $rol = $this->crearRol($empresa, 'vendedor');

        $this->solicitudConToken($token)
            ->postJson('/api/usuarios', [
                'email' => $destino->email,
                'rol_id' => $rol->id,
            ])
            ->assertCreated()
            ->assertJsonPath('membresia.usuario.id', $destino->id)
            ->assertJsonPath('membresia.membresia.activa', true);

        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->id,
            'user_id' => $destino->id,
            'activo' => true,
            'rol' => 'usuario',
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $rol->id,
            'empresa_id' => $empresa->id,
            'model_id' => $destino->id,
            'model_type' => $destino->getMorphClass(),
        ]);
    }

    public function test_incorporacion_rechaza_empresa_enviada_rol_ajeno_cuenta_inexistente_y_duplicados(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('60444444441');
        $empresaB = $this->crearEmpresa('60444444442');
        $rolB = $this->crearRol($empresaB, 'rol de empresa b');
        $destino = User::factory()->create();

        $this->solicitudConToken($tokenA)
            ->postJson('/api/usuarios', [
                'email' => $destino->email,
                'rol_id' => $rolB->id,
            ])
            ->assertNotFound();

        $this->solicitudConToken($tokenA)
            ->postJson('/api/usuarios', [
                'email' => $destino->email,
                'rol_id' => 1,
                'empresa_id' => $empresaB->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);

        $this->solicitudConToken($tokenA)
            ->postJson('/api/usuarios', [
                'email' => 'no-registrado@example.test',
                'rol_id' => 1,
            ])
            ->assertNotFound();

        $rolA = $this->crearRol($empresaA, 'rol de empresa a');
        $this->solicitudConToken($tokenA)
            ->postJson('/api/usuarios', [
                'email' => $destino->email,
                'rol_id' => $rolA->id,
            ])
            ->assertCreated();

        $this->solicitudConToken($tokenA)
            ->postJson('/api/usuarios', [
                'email' => $destino->email,
                'rol_id' => $rolA->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'membresia_existente');

        $this->assertDatabaseMissing('users', ['email' => 'no-registrado@example.test']);
    }

    public function test_usuario_sin_permiso_no_puede_consultar_incorporar_ni_desactivar_miembros(): void
    {
        [, $empresa, $tokenAdministrador] = $this->prepararAdministrador('60555555551');
        [$miembro, $tokenMiembro] = $this->crearMiembro($empresa, 'miembro-sin-permiso', legado: 'administrador');
        $destino = User::factory()->create();
        $rol = $this->crearRol($empresa, 'rol normal');

        $this->solicitudConToken($tokenMiembro)
            ->getJson('/api/usuarios')
            ->assertForbidden();

        $this->solicitudConToken($tokenMiembro)
            ->postJson('/api/usuarios', ['email' => $destino->email, 'rol_id' => $rol->id])
            ->assertForbidden();

        $this->solicitudConToken($tokenMiembro)
            ->patchJson('/api/usuarios/'.$destino->id.'/membresia', ['activo' => false])
            ->assertForbidden();

        $this->assertDatabaseMissing('empresa_usuario', [
            'empresa_id' => $empresa->id,
            'user_id' => $destino->id,
        ]);
        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->id,
            'user_id' => $miembro->id,
            'rol' => 'administrador',
        ]);

        $this->solicitudConToken($tokenAdministrador)
            ->getJson('/api/usuarios/'.$miembro->id)
            ->assertOk();
    }

    public function test_gestor_delegado_no_puede_conceder_privilegios_superiores_ni_el_rol_administrador(): void
    {
        [, $empresa, $tokenAdministrador] = $this->prepararAdministrador('60666666661');
        $permisoGestionar = Permission::findOrCreate('usuarios.roles.gestionar', 'web');
        $permisoInventario = Permission::findOrCreate('inventario.ver', 'web');
        [$gestor, $tokenGestor] = $this->crearMiembro($empresa, 'gestor-delegado');
        $rolGestor = $this->crearRol($empresa, 'gestor delegado', [$permisoGestionar, $permisoInventario]);
        $this->asignarRol($gestor, $empresa, $rolGestor);
        $rolInventario = $this->crearRol($empresa, 'inventario', [$permisoInventario]);
        $rolSuperior = $this->crearRol($empresa, 'rol superior', [
            Permission::findOrCreate('compras.aprobar', 'web'),
        ]);
        $rolAdministrador = Role::query()
            ->where('empresa_id', $empresa->id)
            ->where('codigo_sistema', 'administrador')
            ->firstOrFail();
        $nuevoUsuario = User::factory()->create();

        $this->solicitudConToken($tokenGestor)
            ->postJson('/api/usuarios', ['email' => $nuevoUsuario->email, 'rol_id' => $rolInventario->id])
            ->assertCreated();

        $otroUsuario = User::factory()->create();
        $this->solicitudConToken($tokenGestor)
            ->postJson('/api/usuarios', ['email' => $otroUsuario->email, 'rol_id' => $rolSuperior->id])
            ->assertForbidden();

        $usuarioAdministrador = User::factory()->create();
        $this->solicitudConToken($tokenGestor)
            ->postJson('/api/usuarios', ['email' => $usuarioAdministrador->email, 'rol_id' => $rolAdministrador->id])
            ->assertForbidden();

        $this->assertDatabaseMissing('empresa_usuario', [
            'empresa_id' => $empresa->id,
            'user_id' => $otroUsuario->id,
        ]);
        $this->assertDatabaseMissing('empresa_usuario', [
            'empresa_id' => $empresa->id,
            'user_id' => $usuarioAdministrador->id,
        ]);
        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->id,
            'user_id' => $gestor->id,
            'activo' => true,
        ]);
        $this->solicitudConToken($tokenAdministrador)->getJson('/api/usuarios')->assertOk();
    }

    public function test_membresia_se_puede_desactivar_y_reactivar_sin_alterar_el_rol(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('60777777771');
        [$miembro] = $this->crearMiembro($empresa, 'miembro-reactivable');

        $this->solicitudConToken($token)
            ->patchJson('/api/usuarios/'.$miembro->id.'/membresia', ['activo' => false])
            ->assertOk()
            ->assertJsonPath('membresia.membresia.activa', false);

        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->id,
            'user_id' => $miembro->id,
            'activo' => false,
        ]);

        $this->solicitudConToken($token)
            ->patchJson('/api/usuarios/'.$miembro->id.'/membresia', ['activo' => true])
            ->assertOk()
            ->assertJsonPath('membresia.membresia.activa', true);

        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->id,
            'user_id' => $miembro->id,
            'activo' => true,
            'rol' => 'usuario',
        ]);
    }

    public function test_no_se_puede_modificar_membresia_de_otra_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('60888888881');
        $empresaB = $this->crearEmpresa('60888888882');
        [$miembroB] = $this->crearMiembro($empresaB, 'miembro-ajeno');

        $this->solicitudConToken($tokenA)
            ->patchJson('/api/usuarios/'.$miembroB->id.'/membresia', ['activo' => false])
            ->assertNotFound();

        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresaB->id,
            'user_id' => $miembroB->id,
            'activo' => true,
        ]);
        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresaA->id,
            'activo' => true,
        ]);
    }

    public function test_no_se_puede_desactivar_al_ultimo_administrador_y_la_membresia_se_revierte(): void
    {
        [$administrador, $empresa, $token] = $this->prepararAdministrador('60999999991');

        $this->solicitudConToken($token)
            ->patchJson('/api/usuarios/'.$administrador->id.'/membresia', ['activo' => false])
            ->assertStatus(409)
            ->assertJsonPath('code', 'ultimo_administrador_requerido');

        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->id,
            'user_id' => $administrador->id,
            'activo' => true,
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'empresa_id' => $empresa->id,
            'model_id' => $administrador->id,
            'model_type' => $administrador->getMorphClass(),
        ]);
    }

    public function test_contexto_empresarial_es_requerido_para_administrar_miembros(): void
    {
        $usuario = User::factory()->create();
        $token = $usuario->createToken('sin-empresa-activa')->plainTextToken;

        $this->solicitudConToken($token)
            ->getJson('/api/usuarios')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');
    }

    /** @return array{User, Empresa, string, Role} */
    private function prepararAdministrador(string $documento): array
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa($documento);
        $usuario->empresas()->attach($empresa->id, ['rol' => 'administrador', 'activo' => true]);
        $permisos = collect(PermisosRoles::ADMINISTRACION)
            ->map(fn (string $nombre): Permission => Permission::findOrCreate($nombre, 'web'));
        $rol = $this->crearRol($empresa, 'administrador', $permisos->all(), 'administrador');
        $this->asignarRol($usuario, $empresa, $rol);

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'administrador-'.$documento), $rol];
    }

    /** @return array{User, string} */
    private function crearMiembro(
        Empresa $empresa,
        string $nombreToken,
        bool $activo = true,
        string $legado = 'usuario',
    ): array {
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->id, ['rol' => $legado, 'activo' => $activo]);

        return [$usuario, $this->crearToken($usuario, $empresa, $nombreToken)];
    }

    private function crearEmpresa(string $documento): Empresa
    {
        return Empresa::create([
            'razon_social' => 'Empresa '.$documento,
            'numero_documento' => $documento,
            'activo' => true,
        ]);
    }

    /** @param list<Permission>|null $permisos */
    private function crearRol(
        Empresa $empresa,
        string $nombre,
        ?array $permisos = null,
        ?string $codigoSistema = null,
    ): Role {
        $teamAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $rol = Role::create([
                'empresa_id' => $empresa->id,
                'name' => $nombre,
                'guard_name' => 'web',
                'codigo_sistema' => $codigoSistema,
            ]);

            if ($permisos !== null) {
                $rol->givePermissionTo($permisos);
            }

            return $rol;
        } finally {
            $this->registrar->setPermissionsTeamId($teamAnterior);
        }
    }

    private function asignarRol(User $usuario, Empresa $empresa, Role $rol): void
    {
        $teamAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId($teamAnterior);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }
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
