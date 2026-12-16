<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Support\PermisosRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RolesApiTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registrar = app(PermissionRegistrar::class);
        $this->registrar->setPermissionsTeamId(null);

        Route::get('/api/pruebas/permiso-inventario', function (Request $request) {
            return response()->json([
                'autorizado' => $request->user()->can('inventario.ver'),
            ]);
        })->middleware(['auth:sanctum', 'empresa.contexto', 'can:inventario.ver']);
    }

    protected function tearDown(): void
    {
        $this->registrar->setPermissionsTeamId(null);

        parent::tearDown();
    }

    public function test_administrador_puede_consultar_crear_modificar_roles_y_consultar_permisos_globales(): void
    {
        [$administrador, $empresa, $token, $rolAdministrador] = $this->prepararAdministrador('50111111111');
        Permission::firstOrCreate(['name' => 'inventario.ver', 'guard_name' => 'web']);

        $this->solicitudConToken($token)
            ->getJson('/api/roles')
            ->assertOk()
            ->assertJsonCount(1, 'roles')
            ->assertJsonPath('roles.0.codigo_sistema', 'administrador');

        $respuestaCreacion = $this->solicitudConToken($token)
            ->postJson('/api/roles', [
                'nombre' => 'supervisor',
                'descripcion' => 'Supervisa las operaciones de la empresa.',
            ])
            ->assertCreated()
            ->assertJsonPath('rol.name', 'supervisor')
            ->assertJsonPath('rol.descripcion', 'Supervisa las operaciones de la empresa.');

        $rolId = $respuestaCreacion->json('rol.id');

        $this->solicitudConToken($token)
            ->putJson('/api/roles/'.$rolId, [
                'nombre' => 'supervisor comercial',
                'descripcion' => 'Supervisa el equipo comercial.',
            ])
            ->assertOk()
            ->assertJsonPath('rol.name', 'supervisor comercial')
            ->assertJsonPath('rol.descripcion', 'Supervisa el equipo comercial.');

        $this->solicitudConToken($token)
            ->getJson('/api/permisos')
            ->assertOk()
            ->assertJsonFragment(['name' => 'inventario.ver', 'guard_name' => 'web']);

        $this->assertDatabaseHas('roles', [
            'id' => $rolId,
            'empresa_id' => $empresa->id,
            'name' => 'supervisor comercial',
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $rolAdministrador->id,
            'empresa_id' => $empresa->id,
            'model_id' => $administrador->id,
            'model_type' => $administrador->getMorphClass(),
        ]);
    }

    public function test_api_de_roles_rechaza_solicitudes_sin_autenticacion(): void
    {
        $this->getJson('/api/roles')->assertUnauthorized();
        $this->postJson('/api/roles', ['nombre' => 'vendedor'])->assertUnauthorized();
        $this->getJson('/api/permisos')->assertUnauthorized();
    }

    public function test_no_se_puede_asignar_un_permiso_que_no_existe_en_el_catalogo(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('50111111114');
        $rol = $this->crearRol($empresa, 'consulta', null);

        $this->solicitudConToken($token)
            ->putJson('/api/roles/'.$rol->id.'/permisos', ['permisos' => [999999]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permisos.0']);

        $this->assertDatabaseCount('role_has_permissions', count(PermisosRoles::ADMINISTRACION));
        $this->assertDatabaseMissing('role_has_permissions', ['role_id' => $rol->id]);
    }

    public function test_nombre_de_rol_es_unico_dentro_de_la_empresa_y_no_entre_empresas(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('50111111112');
        $empresaB = $this->crearEmpresa('50111111113');

        $this->solicitudConToken($tokenA)
            ->postJson('/api/roles', ['nombre' => 'vendedor'])
            ->assertCreated();

        $this->solicitudConToken($tokenA)
            ->postJson('/api/roles', ['nombre' => 'vendedor'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre']);

        $rolEmpresaB = $this->crearRol($empresaB, 'vendedor', null);

        $this->assertDatabaseHas('roles', [
            'id' => $rolEmpresaB->id,
            'empresa_id' => $empresaB->id,
            'name' => 'vendedor',
        ]);
        $this->assertDatabaseCount('roles', 3);
        $this->assertDatabaseHas('roles', [
            'empresa_id' => $empresaA->id,
            'name' => 'vendedor',
        ]);
    }

    public function test_solo_un_usuario_con_permiso_administrativo_puede_gestionar_roles(): void
    {
        [, $empresa] = $this->prepararAdministrador('50222222222');
        [$usuario, $token] = $this->crearMiembro($empresa, 'no-administrador');

        $this->solicitudConToken($token)
            ->getJson('/api/roles')
            ->assertForbidden();

        $this->solicitudConToken($token)
            ->postJson('/api/roles', ['nombre' => 'invitado'])
            ->assertForbidden();

        $this->assertDatabaseMissing('roles', [
            'empresa_id' => $empresa->id,
            'name' => 'invitado',
        ]);
        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->id,
            'user_id' => $usuario->id,
            'activo' => true,
        ]);
    }

    public function test_gestor_no_puede_conceder_permisos_ajenos_ni_asignar_el_rol_administrador(): void
    {
        [, $empresa] = $this->prepararAdministrador('50222222223');
        [$gestor, $tokenGestor] = $this->crearMiembro($empresa, 'gestor-limitado');
        $permisoGestionar = Permission::query()
            ->where('name', 'roles.permisos.gestionar')
            ->where('guard_name', 'web')
            ->firstOrFail();
        $permisoAsignar = Permission::query()
            ->where('name', 'usuarios.roles.gestionar')
            ->where('guard_name', 'web')
            ->firstOrFail();
        $rolGestor = $this->crearRol($empresa, 'gestor limitado', null, $permisoGestionar);
        $this->agregarPermisoAlRol($rolGestor, $empresa, $permisoAsignar);
        $this->asignarRol($gestor, $empresa, $rolGestor);

        $permisoInventario = Permission::create([
            'name' => 'inventario.valoracion.ver',
            'guard_name' => 'web',
        ]);
        $rolModificable = $this->crearRol($empresa, 'consulta personalizada', null);
        $rolElevado = $this->crearRol($empresa, 'rol con permiso superior', null, $permisoInventario);
        $rolAdministrador = Role::query()
            ->where('empresa_id', $empresa->id)
            ->where('codigo_sistema', 'administrador')
            ->where('guard_name', 'web')
            ->firstOrFail();

        $this->solicitudConToken($tokenGestor)
            ->putJson('/api/roles/'.$rolModificable->id.'/permisos', [
                'permisos' => [$permisoInventario->id],
            ])
            ->assertForbidden();

        $this->solicitudConToken($tokenGestor)
            ->postJson('/api/usuarios/'.$gestor->id.'/roles', ['rol_id' => $rolElevado->id])
            ->assertForbidden();

        $this->solicitudConToken($tokenGestor)
            ->postJson('/api/usuarios/'.$gestor->id.'/roles', ['rol_id' => $rolAdministrador->id])
            ->assertForbidden();

        $this->assertDatabaseMissing('role_has_permissions', [
            'role_id' => $rolModificable->id,
            'permission_id' => $permisoInventario->id,
        ]);
        $this->assertDatabaseMissing('model_has_roles', [
            'role_id' => $rolElevado->id,
            'empresa_id' => $empresa->id,
            'model_id' => $gestor->id,
            'model_type' => $gestor->getMorphClass(),
        ]);
        $this->assertDatabaseMissing('model_has_roles', [
            'role_id' => $rolAdministrador->id,
            'empresa_id' => $empresa->id,
            'model_id' => $gestor->id,
            'model_type' => $gestor->getMorphClass(),
        ]);
    }

    public function test_empresa_no_puede_consultar_modificar_eliminar_ni_asignar_rol_de_otra_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('50333333331');
        $empresaB = $this->crearEmpresa('50333333332');
        $rolB = $this->crearRol($empresaB, 'gerente', null);
        [$miembroA] = $this->crearMiembro($empresaA, 'miembro-a');
        [$miembroB] = $this->crearMiembro($empresaB, 'miembro-b');

        $this->solicitudConToken($tokenA)
            ->getJson('/api/roles')
            ->assertOk()
            ->assertJsonCount(1, 'roles')
            ->assertJsonMissing(['name' => 'gerente']);

        $this->solicitudConToken($tokenA)
            ->getJson('/api/roles/'.$rolB->id)
            ->assertNotFound();

        $this->solicitudConToken($tokenA)
            ->putJson('/api/roles/'.$rolB->id, ['nombre' => 'alterado'])
            ->assertNotFound();

        $this->solicitudConToken($tokenA)
            ->deleteJson('/api/roles/'.$rolB->id)
            ->assertNotFound();

        $this->solicitudConToken($tokenA)
            ->postJson('/api/usuarios/'.$miembroA->id.'/roles', ['rol_id' => $rolB->id])
            ->assertNotFound();

        $this->solicitudConToken($tokenA)
            ->getJson('/api/usuarios/'.$miembroB->id.'/roles')
            ->assertNotFound();

        $rolA = $this->crearRol($empresaA, 'vendedor', null);
        $this->solicitudConToken($tokenA)
            ->postJson('/api/usuarios/'.$miembroB->id.'/roles', ['rol_id' => $rolA->id])
            ->assertNotFound();

        $this->solicitudConToken($tokenA)
            ->postJson('/api/roles', [
                'nombre' => 'rol con empresa enviada',
                'empresa_id' => $empresaB->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);

        $this->solicitudConToken($tokenA)
            ->postJson('/api/usuarios/'.$miembroA->id.'/roles', [
                'rol_id' => $rolA->id,
                'empresa_id' => $empresaB->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);

        $this->assertDatabaseHas('roles', [
            'id' => $rolB->id,
            'empresa_id' => $empresaB->id,
            'name' => 'gerente',
        ]);
        $this->assertDatabaseMissing('model_has_roles', [
            'role_id' => $rolB->id,
            'empresa_id' => $empresaA->id,
            'model_id' => $miembroA->id,
            'model_type' => $miembroA->getMorphClass(),
        ]);
    }

    public function test_no_se_puede_asignar_un_rol_a_un_usuario_sin_membresia_activa(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('50444444444');
        $rol = $this->crearRol($empresa, 'vendedor', null);
        $usuarioInactivo = User::factory()->create();
        $usuarioInactivo->empresas()->attach($empresa->id, [
            'rol' => 'administrador',
            'activo' => false,
        ]);

        $this->solicitudConToken($token)
            ->postJson('/api/usuarios/'.$usuarioInactivo->id.'/roles', ['rol_id' => $rol->id])
            ->assertNotFound();

        $this->assertDatabaseMissing('model_has_roles', [
            'role_id' => $rol->id,
            'empresa_id' => $empresa->id,
            'model_id' => $usuarioInactivo->id,
            'model_type' => $usuarioInactivo->getMorphClass(),
        ]);
    }

    public function test_administrador_puede_asignar_consultar_y_retirar_un_rol_a_un_miembro_activo(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('50444444445');
        [$usuario] = $this->crearMiembro($empresa, 'miembro-con-rol');
        $rol = $this->crearRol($empresa, 'contador', null);

        $this->solicitudConToken($token)
            ->postJson('/api/usuarios/'.$usuario->id.'/roles', ['rol_id' => $rol->id])
            ->assertOk()
            ->assertJsonPath('roles.0.name', 'contador');

        $this->solicitudConToken($token)
            ->getJson('/api/usuarios/'.$usuario->id.'/roles')
            ->assertOk()
            ->assertJsonPath('roles.0.name', 'contador');

        $this->solicitudConToken($token)
            ->deleteJson('/api/usuarios/'.$usuario->id.'/roles/'.$rol->id)
            ->assertOk()
            ->assertJsonPath('roles', []);

        $this->assertDatabaseMissing('model_has_roles', [
            'role_id' => $rol->id,
            'empresa_id' => $empresa->id,
            'model_id' => $usuario->id,
            'model_type' => $usuario->getMorphClass(),
        ]);
    }

    public function test_rol_personalizado_asignado_no_se_elimina_hasta_retirarlo(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('50444444446');
        [$usuario] = $this->crearMiembro($empresa, 'miembro-rol-eliminable');
        $rol = $this->crearRol($empresa, 'auxiliar', null);

        $this->solicitudConToken($token)
            ->postJson('/api/usuarios/'.$usuario->id.'/roles', ['rol_id' => $rol->id])
            ->assertOk();

        $this->solicitudConToken($token)
            ->deleteJson('/api/roles/'.$rol->id)
            ->assertStatus(409)
            ->assertJsonPath('code', 'rol_asignado');

        $this->solicitudConToken($token)
            ->deleteJson('/api/usuarios/'.$usuario->id.'/roles/'.$rol->id)
            ->assertOk();

        $this->solicitudConToken($token)
            ->deleteJson('/api/roles/'.$rol->id)
            ->assertOk();

        $this->assertDatabaseMissing('roles', ['id' => $rol->id]);
    }

    public function test_permisos_de_rol_se_resuelven_con_can_solo_en_su_empresa(): void
    {
        [$usuario, $empresaA, $tokenA] = $this->prepararAdministrador('50555555551');
        $empresaB = $this->crearEmpresa('50555555552');
        $usuario->empresas()->attach($empresaB->id, [
            'rol' => 'legado-sin-autorizacion',
            'activo' => true,
        ]);
        $tokenB = $this->crearToken($usuario, $empresaB, 'token-empresa-b');
        $permiso = Permission::create(['name' => 'inventario.ver', 'guard_name' => 'web']);
        $rolInventario = $this->crearRol($empresaA, 'consulta inventario', null);
        $this->solicitudConToken($tokenA)
            ->putJson('/api/roles/'.$rolInventario->id.'/permisos', [
                'permisos' => [$permiso->id],
            ])
            ->assertOk()
            ->assertJsonFragment(['name' => 'inventario.ver']);

        $this->solicitudConToken($tokenA)
            ->getJson('/api/roles/'.$rolInventario->id.'/permisos')
            ->assertOk()
            ->assertJsonFragment(['name' => 'inventario.ver']);

        $this->asignarRol($usuario, $empresaA, $rolInventario);

        $this->solicitudConToken($tokenA)
            ->getJson('/api/pruebas/permiso-inventario')
            ->assertOk()
            ->assertJsonPath('autorizado', true);

        $permisoPlataforma = Permission::create([
            'name' => 'plataforma.empresas.administrar',
            'guard_name' => 'web',
        ]);

        $this->solicitudConToken($tokenA)
            ->putJson('/api/roles/'.$rolInventario->id.'/permisos', [
                'permisos' => [$permiso->id, $permisoPlataforma->id],
            ])
            ->assertForbidden();

        $rolDePlataforma = $this->crearRol($empresaA, 'rol de plataforma', null, $permisoPlataforma);
        $this->solicitudConToken($tokenA)
            ->postJson('/api/usuarios/'.$usuario->id.'/roles', ['rol_id' => $rolDePlataforma->id])
            ->assertForbidden();

        $this->assertDatabaseMissing('role_has_permissions', [
            'role_id' => $rolInventario->id,
            'permission_id' => $permisoPlataforma->id,
        ]);
        $this->assertDatabaseMissing('model_has_roles', [
            'role_id' => $rolDePlataforma->id,
            'empresa_id' => $empresaA->id,
            'model_id' => $usuario->id,
            'model_type' => $usuario->getMorphClass(),
        ]);

        $this->solicitudConToken($tokenA)
            ->getJson('/api/permisos')
            ->assertOk()
            ->assertJsonMissing(['name' => 'plataforma.empresas.administrar']);

        $this->solicitudConToken($tokenA)
            ->getJson('/api/roles/'.$rolDePlataforma->id)
            ->assertOk()
            ->assertJsonMissing(['name' => 'plataforma.empresas.administrar']);

        $this->solicitudConToken($tokenA)
            ->getJson('/api/roles/'.$rolDePlataforma->id.'/permisos')
            ->assertOk()
            ->assertJsonMissing(['name' => 'plataforma.empresas.administrar']);

        // Simular una asignación histórica/corrupta y comprobar que la respuesta
        // empresarial no la expone, aunque la mutación API ya la rechaza.
        $this->asignarRol($usuario, $empresaA, $rolDePlataforma);
        $this->solicitudConToken($tokenA)
            ->getJson('/api/roles')
            ->assertOk()
            ->assertJsonMissing(['name' => 'plataforma.empresas.administrar']);

        $this->solicitudConToken($tokenA)
            ->getJson('/api/usuarios/'.$usuario->id.'/roles')
            ->assertOk()
            ->assertJsonMissing(['name' => 'plataforma.empresas.administrar']);

        $this->solicitudConToken($tokenB)
            ->getJson('/api/pruebas/permiso-inventario')
            ->assertForbidden();
    }

    public function test_usuario_sin_membresia_activa_no_obtiene_autorizacion_empresarial(): void
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa('50666666666');
        $usuario->empresas()->attach($empresa->id, ['rol' => 'administrador', 'activo' => false]);
        $token = $this->crearToken($usuario, $empresa, 'membresia-inactiva');

        $this->solicitudConToken($token)
            ->getJson('/api/pruebas/permiso-inventario')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');
    }

    public function test_no_se_puede_eliminar_el_rol_de_sistema_administrador(): void
    {
        [, , $token, $rolAdministrador] = $this->prepararAdministrador('50777777777');

        $this->solicitudConToken($token)
            ->putJson('/api/roles/'.$rolAdministrador->id, [
                'nombre' => 'administrador alterno',
                'codigo_sistema' => null,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['codigo_sistema']);

        $this->solicitudConToken($token)
            ->deleteJson('/api/roles/'.$rolAdministrador->id)
            ->assertStatus(409)
            ->assertJsonPath('code', 'rol_sistema_protegido');

        $this->assertDatabaseHas('roles', [
            'id' => $rolAdministrador->id,
            'codigo_sistema' => 'administrador',
        ]);
    }

    public function test_administrador_protegido_puede_asignar_rol_administrador_a_otro_miembro(): void
    {
        [, $empresa, $token, $rolAdministrador] = $this->prepararAdministrador('50777777778');
        [$nuevoAdministrador] = $this->crearMiembro($empresa, 'nuevo-administrador');

        $this->solicitudConToken($token)
            ->postJson('/api/usuarios/'.$nuevoAdministrador->id.'/roles', [
                'rol_id' => $rolAdministrador->id,
            ])
            ->assertOk();

        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $rolAdministrador->id,
            'empresa_id' => $empresa->id,
            'model_id' => $nuevoAdministrador->id,
            'model_type' => $nuevoAdministrador->getMorphClass(),
        ]);
    }

    public function test_no_se_puede_retirar_el_ultimo_administrador_y_la_operacion_se_revierte(): void
    {
        [$administrador, $empresa, $token, $rolAdministrador] = $this->prepararAdministrador('50888888888');

        $this->solicitudConToken($token)
            ->deleteJson('/api/usuarios/'.$administrador->id.'/roles/'.$rolAdministrador->id)
            ->assertStatus(409)
            ->assertJsonPath('code', 'ultimo_administrador_requerido');

        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $rolAdministrador->id,
            'empresa_id' => $empresa->id,
            'model_id' => $administrador->id,
            'model_type' => $administrador->getMorphClass(),
        ]);
    }

    public function test_asignar_rol_no_duplica_la_asignacion_existente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('50999999999');
        [$usuario] = $this->crearMiembro($empresa, 'miembro-repetido');
        $rol = $this->crearRol($empresa, 'supervisor', null);

        $this->solicitudConToken($token)
            ->postJson('/api/usuarios/'.$usuario->id.'/roles', ['rol_id' => $rol->id])
            ->assertOk();

        $this->solicitudConToken($token)
            ->postJson('/api/usuarios/'.$usuario->id.'/roles', ['rol_id' => $rol->id])
            ->assertOk();

        $this->assertDatabaseCount('model_has_roles', 2);
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $rol->id,
            'empresa_id' => $empresa->id,
            'model_id' => $usuario->id,
            'model_type' => $usuario->getMorphClass(),
        ]);
    }

    /** @return array{User, Empresa, string, Role} */
    private function prepararAdministrador(string $documento): array
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa($documento);
        $usuario->empresas()->attach($empresa->id, ['rol' => 'administrador', 'activo' => true]);
        $teamAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $permisos = collect(PermisosRoles::ADMINISTRACION)
                ->map(fn (string $nombre): Permission => Permission::firstOrCreate([
                    'name' => $nombre,
                    'guard_name' => 'web',
                ]));
            $rol = Role::create([
                'empresa_id' => $empresa->id,
                'name' => 'administrador',
                'guard_name' => 'web',
                'codigo_sistema' => 'administrador',
                'descripcion' => 'Administrador de prueba.',
            ]);
            $rol->givePermissionTo($permisos);
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId($teamAnterior);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }

        $token = $this->crearToken($usuario, $empresa, 'administrador-'.$documento);

        return [$usuario, $empresa, $token, $rol];
    }

    /** @return array{User, string} */
    private function crearMiembro(Empresa $empresa, string $nombreToken): array
    {
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->id, ['rol' => 'usuario', 'activo' => true]);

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

    private function crearRol(
        Empresa $empresa,
        string $nombre,
        ?string $codigoSistema,
        ?Permission $permiso = null,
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

            if ($permiso) {
                $rol->givePermissionTo($permiso);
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

    private function agregarPermisoAlRol(Role $rol, Empresa $empresa, Permission $permiso): void
    {
        $teamAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $rol->givePermissionTo($permiso);
        } finally {
            $this->registrar->setPermissionsTeamId($teamAnterior);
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
