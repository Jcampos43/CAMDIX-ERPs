<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SpatieTeamsContextTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registrar = app(PermissionRegistrar::class);
        $this->registrar->setPermissionsTeamId(null);

        Route::middleware([
            'auth:sanctum',
            PrecargarRelacionesSpatieParaPrueba::class,
            'empresa.contexto',
        ])->get('/api/pruebas/spatie-contexto', function (Request $request) {
            $usuario = $request->user();
            /** @var Empresa $empresa */
            $empresa = $request->attributes->get('empresa_actual');

            return response()->json([
                'empresa_id' => $empresa->getKey(),
                'team_id' => getPermissionsTeamId(),
                'roles_precargados' => $request->attributes->get('roles_precargados'),
                'es_administrador' => $usuario->hasRole('administrador'),
                'es_vendedor' => $usuario->hasRole('vendedor'),
                'permiso_empresa_a' => $usuario->hasPermissionTo('prueba.empresa_a'),
                'permiso_empresa_b' => $usuario->hasPermissionTo('prueba.empresa_b'),
                'can_empresa_a' => $usuario->can('prueba.empresa_a'),
                'can_empresa_b' => $usuario->can('prueba.empresa_b'),
            ]);
        });

        Route::middleware(['auth:sanctum', 'empresa.contexto'])
            ->get('/api/pruebas/spatie-excepcion', function () {
                throw new \RuntimeException('Excepcion de prueba posterior al contexto.');
            });
    }

    protected function tearDown(): void
    {
        $this->registrar->setPermissionsTeamId(null);

        parent::tearDown();
    }

    public function test_un_usuario_obtiene_roles_y_permisos_segun_la_empresa_activa_y_no_reutiliza_relaciones_cacheadas(): void
    {
        [$usuario, $empresaA, $empresaB, $token] = $this->prepararUsuarioEnDosEmpresas('40111111111');
        $this->crearRolConPermiso($usuario, $empresaA, 'administrador', 'prueba.empresa_a');
        $this->crearRolConPermiso($usuario, $empresaB, 'vendedor', 'prueba.empresa_b');

        $this->seleccionarEmpresa($token, $empresaA);

        // Simula un estado previo en el worker con las relaciones ya cargadas para B.
        $this->registrar->setPermissionsTeamId($empresaB->id);

        $respuestaA = $this->solicitudConToken($token)
            ->getJson('/api/pruebas/spatie-contexto')
            ->assertOk()
            ->assertJsonPath('empresa_id', $empresaA->id)
            ->assertJsonPath('team_id', $empresaA->id)
            ->assertJsonPath('roles_precargados', ['vendedor'])
            ->assertJsonPath('es_administrador', true)
            ->assertJsonPath('es_vendedor', false)
            ->assertJsonPath('permiso_empresa_a', true)
            ->assertJsonPath('permiso_empresa_b', false)
            ->assertJsonPath('can_empresa_a', true)
            ->assertJsonPath('can_empresa_b', false);

        $this->assertSame($empresaB->id, $this->registrar->getPermissionsTeamId());

        $this->seleccionarEmpresa($token, $empresaB);

        $this->solicitudConToken($token)
            ->getJson('/api/pruebas/spatie-contexto')
            ->assertOk()
            ->assertJsonPath('empresa_id', $empresaB->id)
            ->assertJsonPath('team_id', $empresaB->id)
            ->assertJsonPath('roles_precargados', ['vendedor'])
            ->assertJsonPath('es_administrador', false)
            ->assertJsonPath('es_vendedor', true)
            ->assertJsonPath('permiso_empresa_a', false)
            ->assertJsonPath('permiso_empresa_b', true)
            ->assertJsonPath('can_empresa_a', false)
            ->assertJsonPath('can_empresa_b', true);

        $this->assertSame($empresaB->id, $this->registrar->getPermissionsTeamId());
    }

    public function test_la_fk_compuesta_impide_asignar_rol_de_otra_empresa_y_find_by_name_respeta_el_equipo(): void
    {
        [$usuario, $empresaA, $empresaB] = $this->prepararUsuarioEnDosEmpresas('40222222222');
        $rolA = $this->crearRolConPermiso($usuario, $empresaA, 'administrador', 'prueba.empresa_a');
        $rolB = $this->crearRolConPermiso($usuario, $empresaB, 'vendedor', 'prueba.empresa_b');

        $this->registrar->setPermissionsTeamId($empresaA->id);

        try {
            Role::findByName('vendedor', 'web');
            $this->fail('Spatie no debe encontrar en A un rol que solo existe en B.');
        } catch (RoleDoesNotExist) {
            $this->assertTrue(true);
        }

        $usuario->unsetRelation('roles')->unsetRelation('permissions');
        $usuario->assignRole($rolA);

        try {
            $usuario->assignRole($rolB);
            $this->fail('La FK compuesta debía rechazar el rol de B bajo el team A.');
        } catch (QueryException) {
            $this->assertDatabaseHas('model_has_roles', [
                'role_id' => $rolA->id,
                'empresa_id' => $empresaA->id,
                'model_id' => $usuario->id,
                'model_type' => $usuario->getMorphClass(),
            ]);

            $this->assertDatabaseMissing('model_has_roles', [
                'role_id' => $rolB->id,
                'empresa_id' => $empresaA->id,
                'model_id' => $usuario->id,
                'model_type' => $usuario->getMorphClass(),
            ]);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    public function test_team_anterior_se_restaura_despues_de_una_peticion_exitosa_y_una_excepcion(): void
    {
        [$usuario, $empresaA, , $token] = $this->prepararUsuarioEnDosEmpresas('40333333333');
        $this->crearRolConPermiso($usuario, $empresaA, 'administrador', 'prueba.empresa_a');
        Permission::create([
            'name' => 'prueba.empresa_b',
            'guard_name' => 'web',
        ]);
        $this->seleccionarEmpresa($token, $empresaA);
        $teamAnterior = 987654;
        $this->registrar->setPermissionsTeamId($teamAnterior);

        $this->solicitudConToken($token)
            ->getJson('/api/pruebas/spatie-contexto')
            ->assertOk()
            ->assertJsonPath('team_id', $empresaA->id);

        $this->assertSame($teamAnterior, $this->registrar->getPermissionsTeamId());

        $this->solicitudConToken($token)
            ->getJson('/api/pruebas/spatie-excepcion')
            ->assertServerError();

        $this->assertSame($teamAnterior, $this->registrar->getPermissionsTeamId());
    }

    public function test_membresia_inactiva_no_establece_team_ni_permite_consultar_permisos(): void
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa('40444444444');
        $usuario->empresas()->attach($empresa->id, [
            'rol' => 'usuario',
            'activo' => false,
        ]);
        $this->crearRolConPermiso($usuario, $empresa, 'administrador', 'prueba.empresa_a');
        $token = $usuario->createToken('membresia-inactiva');
        $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        $teamAnterior = 876543;
        $this->registrar->setPermissionsTeamId($teamAnterior);

        $this->solicitudConToken($token->plainTextToken)
            ->getJson('/api/pruebas/spatie-contexto')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');

        $this->assertSame($teamAnterior, $this->registrar->getPermissionsTeamId());
        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->accessToken->id,
            'empresa_id' => null,
        ]);
    }

    public function test_permisos_efectivos_se_limita_a_la_empresa_del_token_y_omite_permisos_de_plataforma(): void
    {
        [$usuario, $empresaA, $empresaB, $token] = $this->prepararUsuarioEnDosEmpresas('40555555555');
        $this->crearRolConPermiso($usuario, $empresaA, 'rol_a', 'prueba.empresa_a');
        $this->crearRolConPermiso($usuario, $empresaB, 'rol_b', 'prueba.empresa_b');

        $plataforma = Permission::create([
            'name' => 'plataforma.prueba_privada',
            'guard_name' => 'web',
        ]);
        $this->registrar->setPermissionsTeamId($empresaA->id);
        $usuario->givePermissionTo($plataforma);
        $this->registrar->setPermissionsTeamId(null);
        $usuario->unsetRelation('roles')->unsetRelation('permissions');

        $this->seleccionarEmpresa($token, $empresaA);
        $this->solicitudConToken($token)->getJson('/api/permisos/efectivos')
            ->assertOk()
            ->assertJsonPath('empresa_id', $empresaA->id)
            ->assertJsonPath('permisos', ['prueba.empresa_a']);

        $this->solicitudConToken($token)->putJson('/api/empresa-activa', ['empresa_id' => $empresaB->id])->assertOk();
        $this->solicitudConToken($token)->getJson('/api/permisos/efectivos')
            ->assertOk()
            ->assertJsonPath('empresa_id', $empresaB->id)
            ->assertJsonPath('permisos', ['prueba.empresa_b']);
    }

    public function test_cache_de_permisos_se_separa_por_empresa_y_se_invalida_globalmente(): void
    {
        [, $empresaA, $empresaB] = $this->prepararUsuarioEnDosEmpresas('40666666666');

        $this->registrar->setPermissionsTeamId($empresaA->id);
        $permisosA = $this->registrar->getPermissions();
        $claveA = $this->registrar->cacheKey;

        $this->registrar->setPermissionsTeamId($empresaB->id);
        $permisosB = $this->registrar->getPermissions();
        $claveB = $this->registrar->cacheKey;

        $this->assertNotSame($claveA, $claveB);
        $this->assertCount(0, $permisosA->where('name', 'prueba.nuevo_catalogo'));
        $this->assertCount(0, $permisosB->where('name', 'prueba.nuevo_catalogo'));

        $this->registrar->setPermissionsTeamId($empresaA->id);
        Permission::create([
            'name' => 'prueba.nuevo_catalogo',
            'guard_name' => 'web',
        ]);

        $this->registrar->setPermissionsTeamId($empresaB->id);

        $this->assertCount(1, $this->registrar->getPermissions()->where('name', 'prueba.nuevo_catalogo'));
    }

    /** @return array{User, Empresa, Empresa, string} */
    private function prepararUsuarioEnDosEmpresas(string $documento): array
    {
        $usuario = User::factory()->create();
        $empresaA = $this->crearEmpresa($documento.'1');
        $empresaB = $this->crearEmpresa($documento.'2');
        $usuario->empresas()->attach($empresaA->id, ['rol' => 'administrador', 'activo' => true]);
        $usuario->empresas()->attach($empresaB->id, ['rol' => 'usuario', 'activo' => true]);
        $token = $usuario->createToken('prueba-teams-'.$documento)->plainTextToken;

        return [$usuario, $empresaA, $empresaB, $token];
    }

    private function crearEmpresa(string $documento): Empresa
    {
        return Empresa::create([
            'razon_social' => 'Empresa '.$documento,
            'numero_documento' => $documento,
            'activo' => true,
        ]);
    }

    private function crearRolConPermiso(
        User $usuario,
        Empresa $empresa,
        string $nombreRol,
        string $nombrePermiso,
    ): Role {
        $teamAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $rol = Role::create([
                'name' => $nombreRol,
                'guard_name' => 'web',
            ]);
            $permiso = Permission::create([
                'name' => $nombrePermiso,
                'guard_name' => 'web',
            ]);
            $rol->givePermissionTo($permiso);
            $usuario->assignRole($rol);

            return $rol;
        } finally {
            $this->registrar->setPermissionsTeamId($teamAnterior);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }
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
}

/** Precarga intencionalmente las relaciones bajo el Team ID previo a la petición. */
class PrecargarRelacionesSpatieParaPrueba
{
    public function handle(Request $request, \Closure $next)
    {
        $usuario = $request->user();
        $usuario->load(['roles.permissions', 'permissions']);
        $request->attributes->set('roles_precargados', $usuario->roles->pluck('name')->all());

        return $next($request);
    }
}
