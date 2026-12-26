<?php

namespace Tests\Feature;

use App\Exceptions\EmpresaSinAdministradorValidoException;
use App\Models\Empresa;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use App\Services\ProvisionarRolesInicialesService;
use App\Support\CatalogoPermisos;
use App\Support\PermisosRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CatalogoRolesTest extends TestCase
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

    public function test_aprovisionamiento_repetido_es_idempotente_y_conserva_roles_personalizados(): void
    {
        [$administrador, $empresa] = $this->crearAdministradorValido('80111111111');
        $permisoPersonalizado = Permission::findOrCreate('ventas.ver', 'web');
        $rolPersonalizado = $this->crearRol($empresa, 'vendedor', null, [$permisoPersonalizado]);
        $this->asignarRol($administrador, $empresa, $rolPersonalizado);
        $cantidadPermisosInicial = Permission::query()->count();
        $servicio = app(ProvisionarRolesInicialesService::class);

        $primero = $servicio->paraEmpresaExistente($empresa);
        $cantidadRolesPrimeraEjecucion = Role::query()->where('empresa_id', $empresa->id)->count();
        $cantidadPermisosPrimeraEjecucion = Permission::query()->count();
        $segundo = $servicio->paraEmpresaExistente($empresa->fresh());

        $this->assertCount(7, $primero['creados']);
        $this->assertCount(8, $segundo['existentes']);
        $this->assertSame($cantidadRolesPrimeraEjecucion, Role::query()->where('empresa_id', $empresa->id)->count());
        $this->assertSame($cantidadPermisosPrimeraEjecucion, Permission::query()->count());
        $this->assertGreaterThan($cantidadPermisosInicial, $cantidadPermisosPrimeraEjecucion);
        $this->assertDatabaseHas('roles', [
            'id' => $rolPersonalizado->id,
            'empresa_id' => $empresa->id,
            'name' => 'vendedor',
            'codigo_sistema' => null,
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $rolPersonalizado->id,
            'empresa_id' => $empresa->id,
            'model_id' => $administrador->id,
            'model_type' => $administrador->getMorphClass(),
        ]);
        $this->assertDatabaseHas('role_has_permissions', [
            'role_id' => $rolPersonalizado->id,
            'permission_id' => $permisoPersonalizado->id,
        ]);
        $this->assertContains(
            'vendedor: el nombre visible ya pertenece a un rol personalizado; se creó vendedor_sistema y se conservó el rol existente.',
            $primero['conflictos'],
        );
        $this->assertDatabaseHas('roles', [
            'empresa_id' => $empresa->id,
            'name' => 'vendedor_sistema',
            'codigo_sistema' => 'vendedor',
        ]);
    }

    public function test_roles_iniciales_y_permisos_quedan_separados_por_empresa(): void
    {
        [$administradorA, $empresaA] = $this->crearAdministradorValido('80222222221');
        [$administradorB, $empresaB] = $this->crearAdministradorValido('80222222222');
        $servicio = app(ProvisionarRolesInicialesService::class);

        $servicio->paraEmpresaExistente($empresaA);
        $servicio->paraEmpresaExistente($empresaB);

        foreach ([$empresaA, $empresaB] as $empresa) {
            $roles = Role::query()->where('empresa_id', $empresa->id)->where('guard_name', 'web')->get();

            $this->assertCount(8, $roles);
            $this->assertEqualsCanonicalizing(
                array_keys(CatalogoPermisos::rolesIniciales()),
                $roles->pluck('codigo_sistema')->all(),
            );

            foreach ($roles as $rol) {
                $esperados = CatalogoPermisos::rolesIniciales()[$rol->codigo_sistema]['permisos'];
                $actuales = $rol->permissions()->pluck('name')->all();

                $this->assertEqualsCanonicalizing($esperados, $actuales, $rol->codigo_sistema);
                $this->assertStringNotContainsString('plataforma.', implode('|', $actuales));
            }

            $administrador = $empresa->is($empresaA) ? $administradorA : $administradorB;
            $this->assertDatabaseHas('model_has_roles', [
                'role_id' => $roles->firstWhere('codigo_sistema', 'administrador')->id,
                'empresa_id' => $empresa->id,
                'model_id' => $administrador->id,
                'model_type' => $administrador->getMorphClass(),
            ]);
        }

        $this->assertNotContains(
            'activos_fijos.gestionar_depreciacion',
            CatalogoPermisos::rolesIniciales()['gerente']['permisos'],
        );

        $this->assertNotSame(
            Role::query()->where('empresa_id', $empresaA->id)->where('codigo_sistema', 'vendedor')->value('id'),
            Role::query()->where('empresa_id', $empresaB->id)->where('codigo_sistema', 'vendedor')->value('id'),
        );
    }

    public function test_permisos_de_recalculo_son_separados_por_nivel_de_riesgo(): void
    {
        $roles = CatalogoPermisos::rolesIniciales();

        $this->assertContains('inventario.recalculos.simular', $roles['gerente']['permisos']);
        $this->assertContains('inventario.recalculos.ejecutar', $roles['gerente']['permisos']);
        $this->assertContains('inventario.recalculos.simular', $roles['supervisor']['permisos']);
        $this->assertNotContains('inventario.recalculos.ejecutar', $roles['supervisor']['permisos']);
        $this->assertNotContains('inventario.recalculos.ejecutar', $roles['almacenero']['permisos']);
    }

    public function test_empresa_sin_administrador_valido_no_se_repara_ni_se_modifica(): void
    {
        $empresa = $this->crearEmpresa('80333333331');
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->id, ['rol' => 'administrador', 'activo' => true]);
        $permisosPrevios = Permission::query()->count();

        try {
            app(ProvisionarRolesInicialesService::class)->paraEmpresaExistente($empresa);
            $this->fail('El aprovisionamiento de empresa existente debe exigir un administrador Spatie válido.');
        } catch (EmpresaSinAdministradorValidoException) {
            $this->assertDatabaseCount('roles', 0);
            $this->assertDatabaseCount('permissions', $permisosPrevios);
            $this->assertDatabaseMissing('model_has_roles', ['empresa_id' => $empresa->id]);
            $this->assertDatabaseHas('empresa_usuario', [
                'empresa_id' => $empresa->id,
                'user_id' => $usuario->id,
                'rol' => 'administrador',
                'activo' => true,
            ]);
        }
    }

    public function test_comando_para_empresa_existente_rechaza_empresa_sin_administrador_valido(): void
    {
        $empresa = $this->crearEmpresa('80333333332');

        $resultado = Artisan::call('camdix:aprovisionar-roles-iniciales', [
            'empresa_id' => $empresa->id,
        ]);

        $this->assertSame(1, $resultado);
        $this->assertStringContainsString('no tiene un administrador activo válido', Artisan::output());
        $this->assertDatabaseCount('roles', 0);
    }

    public function test_administrador_inicial_recibe_todos_los_permisos_del_catalogo_y_no_de_plataforma(): void
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa('80444444441');
        $usuario->empresas()->attach($empresa->id, ['rol' => 'administrador', 'activo' => true]);

        $rol = app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $permisos = $rol->permissions()->pluck('name')->all();

        $this->assertEqualsCanonicalizing(CatalogoPermisos::nombres(), $permisos);
        $this->assertSame([], array_values(array_filter(
            $permisos,
            fn (string $nombre): bool => PermisosRoles::esPermisoDePlataforma($nombre),
        )));
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $rol->id,
            'empresa_id' => $empresa->id,
            'model_id' => $usuario->id,
            'model_type' => $usuario->getMorphClass(),
        ]);
    }

    public function test_gestor_delegado_no_puede_asignarse_administrador_ni_un_rol_superior(): void
    {
        [$administrador, $empresa] = $this->crearAdministradorValido('80555555551');
        app(ProvisionarRolesInicialesService::class)->paraEmpresaExistente($empresa);
        [$gestor, $token] = $this->crearMiembro($empresa, 'gestor-delegado');
        $permisoGestionarUsuarios = Permission::findOrCreate('usuarios.roles.gestionar', 'web');
        $rolGestor = $this->crearRol($empresa, 'gestor delegado', null, [$permisoGestionarUsuarios]);
        $this->asignarRol($gestor, $empresa, $rolGestor);
        $rolAdministrador = Role::query()
            ->where('empresa_id', $empresa->id)
            ->where('codigo_sistema', 'administrador')
            ->firstOrFail();
        $rolGerente = Role::query()
            ->where('empresa_id', $empresa->id)
            ->where('codigo_sistema', 'gerente')
            ->firstOrFail();
        $destino = User::factory()->create();
        $destino->empresas()->attach($empresa->id, ['rol' => 'usuario', 'activo' => true]);

        $this->solicitudConToken($token)
            ->postJson('/api/usuarios/'.$gestor->id.'/roles', ['rol_id' => $rolAdministrador->id])
            ->assertForbidden();

        $this->solicitudConToken($token)
            ->postJson('/api/usuarios/'.$destino->id.'/roles', ['rol_id' => $rolGerente->id])
            ->assertForbidden();

        $this->assertDatabaseMissing('model_has_roles', [
            'role_id' => $rolAdministrador->id,
            'empresa_id' => $empresa->id,
            'model_id' => $gestor->id,
        ]);
        $this->assertDatabaseMissing('model_has_roles', [
            'role_id' => $rolGerente->id,
            'empresa_id' => $empresa->id,
            'model_id' => $destino->id,
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => Role::query()->where('empresa_id', $empresa->id)->where('codigo_sistema', 'administrador')->value('id'),
            'empresa_id' => $empresa->id,
            'model_id' => $administrador->id,
        ]);
    }

    public function test_roles_de_sistema_no_se_eliminan_ni_se_puede_cambiar_su_codigo(): void
    {
        [, $empresa, $token] = $this->crearAdministradorValido('80666666661');
        app(ProvisionarRolesInicialesService::class)->paraEmpresaExistente($empresa);
        $rol = Role::query()->where('empresa_id', $empresa->id)->where('codigo_sistema', 'vendedor')->firstOrFail();

        $this->solicitudConToken($token)
            ->deleteJson('/api/roles/'.$rol->id)
            ->assertStatus(409)
            ->assertJsonPath('code', 'rol_sistema_protegido');

        $this->solicitudConToken($token)
            ->putJson('/api/roles/'.$rol->id, [
                'nombre' => 'vendedor modificado',
                'codigo_sistema' => 'administrador',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['codigo_sistema']);

        $this->assertDatabaseHas('roles', [
            'id' => $rol->id,
            'codigo_sistema' => 'vendedor',
        ]);
    }

    public function test_catalogo_api_incluye_descripciones_y_excluye_permisos_de_plataforma(): void
    {
        [, $empresa, $token] = $this->crearAdministradorValido('80777777771');
        app(ProvisionarRolesInicialesService::class)->paraEmpresaExistente($empresa);

        $this->solicitudConToken($token)
            ->getJson('/api/permisos')
            ->assertOk()
            ->assertJsonFragment([
                'name' => 'ventas.crear',
                'descripcion' => CatalogoPermisos::permisos()['ventas.crear']['descripcion'],
            ])
            ->assertJsonMissing(['name' => 'plataforma.empresas.administrar']);
    }

    /** @return array{User, Empresa, string} */
    private function crearAdministradorValido(string $documento): array
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa($documento);
        $usuario->empresas()->attach($empresa->id, ['rol' => 'administrador', 'activo' => true]);
        $permisos = collect(PermisosRoles::ADMINISTRACION)
            ->map(fn (string $nombre): Permission => Permission::findOrCreate($nombre, 'web'));
        $rol = $this->crearRol($empresa, 'administrador', 'administrador', $permisos->all());
        $this->asignarRol($usuario, $empresa, $rol);

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin-'.$documento)];
    }

    /** @return array{User, string} */
    private function crearMiembro(Empresa $empresa, string $nombreToken): array
    {
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->id, ['rol' => 'gerente', 'activo' => true]);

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

    /** @param list<Permission> $permisos */
    private function crearRol(Empresa $empresa, string $nombre, ?string $codigoSistema, array $permisos): Role
    {
        $teamAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $rol = Role::create([
                'empresa_id' => $empresa->id,
                'name' => $nombre,
                'guard_name' => 'web',
                'codigo_sistema' => $codigoSistema,
            ]);
            $rol->givePermissionTo($permisos);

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
