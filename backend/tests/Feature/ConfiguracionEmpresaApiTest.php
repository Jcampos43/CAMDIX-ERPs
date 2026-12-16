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

class ConfiguracionEmpresaApiTest extends TestCase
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

    public function test_administrador_consulta_y_actualiza_solo_los_datos_generales_de_su_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('70111111111');
        $empresaB = $this->crearEmpresa('70111111112');

        $this->solicitudConToken($tokenA)
            ->getJson('/api/empresa')
            ->assertOk()
            ->assertJsonPath('empresa.id', $empresaA->id)
            ->assertJsonPath('empresa.razon_social', $empresaA->razon_social)
            ->assertJsonMissing(['numero_documento' => $empresaB->numero_documento]);

        $this->solicitudConToken($tokenA)
            ->patchJson('/api/empresa', [
                'razon_social' => 'Empresa A Actualizada',
                'telefono' => '999111222',
            ])
            ->assertOk()
            ->assertJsonPath('empresa.razon_social', 'Empresa A Actualizada');

        $this->assertDatabaseHas('empresas', [
            'id' => $empresaA->id,
            'razon_social' => 'Empresa A Actualizada',
            'telefono' => '999111222',
        ]);
        $this->assertDatabaseHas('empresas', [
            'id' => $empresaB->id,
            'razon_social' => $empresaB->razon_social,
            'numero_documento' => $empresaB->numero_documento,
        ]);

        $this->solicitudConToken($tokenA)
            ->patchJson('/api/empresa', ['empresa_id' => $empresaB->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);
    }

    public function test_actualizacion_de_empresa_rechaza_y_no_guarda_una_zona_horaria_invalida(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('70111111113');

        $this->solicitudConToken($token)
            ->patchJson('/api/empresa', ['zona_horaria' => 'Zona/No-Valida'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['zona_horaria']);

        $this->assertDatabaseHas('empresas', [
            'id' => $empresa->id,
            'zona_horaria' => 'America/Lima',
        ]);
    }

    public function test_parametros_se_guardan_y_consultan_solo_en_la_empresa_activa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('70222222221');
        $empresaB = $this->crearEmpresa('70222222222');
        $tokenB = $this->agregarAdministrador($empresaB, '70222222223');

        $this->solicitudConToken($tokenA)
            ->putJson('/api/configuracion/decimales_precio', [
                'valor' => '2',
                'tipo' => 'numero',
            ])
            ->assertOk()
            ->assertJsonPath('configuracion.clave', 'decimales_precio')
            ->assertJsonPath('configuracion.valor', '2')
            ->assertJsonPath('configuracion.empresa_id', $empresaA->id);

        $this->solicitudConToken($tokenA)
            ->putJson('/api/configuracion/permitir_stock_negativo', [
                'valor' => false,
                'tipo' => 'booleano',
            ])
            ->assertOk()
            ->assertJsonPath('configuracion.valor', 'false');

        $this->solicitudConToken($tokenA)
            ->putJson('/api/configuracion/opciones_documento', [
                'valor' => ['serie' => 'F001', 'activo' => true],
                'tipo' => 'json',
            ])
            ->assertOk()
            ->assertJsonPath('configuracion.valor', '{"serie":"F001","activo":true}');

        $this->solicitudConToken($tokenA)
            ->getJson('/api/configuracion')
            ->assertOk()
            ->assertJsonCount(3, 'configuraciones');

        $this->solicitudConToken($tokenA)
            ->getJson('/api/configuracion/decimales_precio')
            ->assertOk()
            ->assertJsonPath('configuracion.empresa_id', $empresaA->id);

        $this->solicitudConToken($tokenB)
            ->getJson('/api/configuracion/decimales_precio')
            ->assertNotFound();

        $this->solicitudConToken($tokenB)
            ->getJson('/api/configuracion')
            ->assertOk()
            ->assertJsonCount(0, 'configuraciones');

        $this->solicitudConToken($tokenA)
            ->putJson('/api/configuracion/decimales_precio', [
                'valor' => '3',
                'tipo' => 'numero',
            ])
            ->assertOk()
            ->assertJsonPath('configuracion.valor', '3');

        $this->assertDatabaseCount('empresa_configuraciones', 3);

        $this->solicitudConToken($tokenA)
            ->deleteJson('/api/configuracion/decimales_precio')
            ->assertOk();

        $this->solicitudConToken($tokenA)
            ->getJson('/api/configuracion/decimales_precio')
            ->assertNotFound();

        $this->assertDatabaseHas('empresa_configuraciones', [
            'empresa_id' => $empresaA->id,
            'clave' => 'permitir_stock_negativo',
            'valor' => 'false',
        ]);
        $this->assertDatabaseMissing('empresa_configuraciones', [
            'empresa_id' => $empresaB->id,
            'clave' => 'decimales_precio',
        ]);
    }

    public function test_no_administrador_no_puede_consultar_ni_modificar_configuracion(): void
    {
        [, $empresa, $tokenAdministrador] = $this->prepararAdministrador('70333333331');
        [$miembro, $tokenMiembro] = $this->crearMiembro($empresa, 'sin-permiso-configuracion', 'administrador');

        $this->solicitudConToken($tokenMiembro)
            ->getJson('/api/empresa')
            ->assertForbidden();

        $this->solicitudConToken($tokenMiembro)
            ->getJson('/api/configuracion')
            ->assertForbidden();

        $this->solicitudConToken($tokenMiembro)
            ->putJson('/api/configuracion/decimales_precio', ['valor' => '2', 'tipo' => 'numero'])
            ->assertForbidden();

        $this->assertDatabaseMissing('empresa_configuraciones', [
            'empresa_id' => $empresa->id,
            'clave' => 'decimales_precio',
        ]);
        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->id,
            'user_id' => $miembro->id,
            'rol' => 'administrador',
        ]);
        $this->solicitudConToken($tokenAdministrador)->getJson('/api/configuracion')->assertOk();
    }

    public function test_configuracion_rechaza_claves_de_credenciales_valores_invalidos_y_empresa_del_cliente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('70444444441');

        $this->solicitudConToken($token)
            ->putJson('/api/configuracion/api_token', ['valor' => 'no-guardar', 'tipo' => 'texto'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['clave']);

        $this->solicitudConToken($token)
            ->putJson('/api/configuracion/decimales_precio', ['valor' => 'dos', 'tipo' => 'numero'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['valor']);

        $this->solicitudConToken($token)
            ->putJson('/api/configuracion/opciones', ['valor' => '{mal json', 'tipo' => 'json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['valor']);

        $this->solicitudConToken($token)
            ->putJson('/api/configuracion/opciones', [
                'valor' => '2',
                'tipo' => 'numero',
                'empresa_id' => $empresa->id + 1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);

        $this->assertDatabaseCount('empresa_configuraciones', 0);
    }

    public function test_usuario_sin_empresa_activa_y_usuario_no_autenticado_no_acceden(): void
    {
        $this->getJson('/api/configuracion')->assertUnauthorized();
        $this->getJson('/api/empresa')->assertUnauthorized();

        $usuario = User::factory()->create();
        $token = $usuario->createToken('sin-empresa')->plainTextToken;

        $this->solicitudConToken($token)
            ->getJson('/api/configuracion')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');
    }

    public function test_migracion_concede_permisos_de_configuracion_a_administradores_existentes(): void
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa('70555555551');
        $usuario->empresas()->attach($empresa->id, ['rol' => 'administrador', 'activo' => true]);
        $teamAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $permisosPrevios = collect(PermisosRoles::ADMINISTRACION)
                ->reject(fn (string $nombre): bool => str_starts_with($nombre, 'configuracion.'))
                ->map(fn (string $nombre): Permission => Permission::findOrCreate($nombre, 'web'));
            $rol = Role::create([
                'empresa_id' => $empresa->id,
                'name' => 'administrador',
                'guard_name' => 'web',
                'codigo_sistema' => 'administrador',
            ]);
            $rol->givePermissionTo($permisosPrevios);
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId($teamAnterior);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }

        $migracion = require database_path('migrations/2026_12_04_160000_grant_configuracion_permissions_to_admin_roles.php');
        $migracion->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
            $this->assertTrue($usuario->hasPermissionTo('configuracion.ver', 'web'));
            $this->assertTrue($usuario->hasPermissionTo('configuracion.gestionar', 'web'));
        } finally {
            $this->registrar->setPermissionsTeamId($teamAnterior);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    /** @return array{User, Empresa, string} */
    private function prepararAdministrador(string $documento): array
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa($documento);
        $usuario->empresas()->attach($empresa->id, ['rol' => 'administrador', 'activo' => true]);
        $this->asignarRolAdministrador($usuario, $empresa);

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin-'.$documento)];
    }

    private function agregarAdministrador(Empresa $empresa, string $documento): string
    {
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->id, ['rol' => 'administrador', 'activo' => true]);
        $this->asignarRolAdministrador($usuario, $empresa);

        return $this->crearToken($usuario, $empresa, 'admin-'.$documento);
    }

    /** @return array{User, string} */
    private function crearMiembro(Empresa $empresa, string $nombreToken, string $legado): array
    {
        $usuario = User::factory()->create();
        $usuario->empresas()->attach($empresa->id, ['rol' => $legado, 'activo' => true]);

        return [$usuario, $this->crearToken($usuario, $empresa, $nombreToken)];
    }

    private function asignarRolAdministrador(User $usuario, Empresa $empresa): void
    {
        $teamAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $permisos = collect(PermisosRoles::ADMINISTRACION)
                ->map(fn (string $nombre): Permission => Permission::findOrCreate($nombre, 'web'));
            $rol = Role::create([
                'empresa_id' => $empresa->id,
                'name' => 'administrador',
                'guard_name' => 'web',
                'codigo_sistema' => 'administrador',
            ]);
            $rol->givePermissionTo($permisos);
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId($teamAnterior);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    private function crearEmpresa(string $documento): Empresa
    {
        return Empresa::create([
            'razon_social' => 'Empresa '.$documento,
            'tipo_documento' => '06',
            'numero_documento' => $documento,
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
