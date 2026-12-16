<?php

namespace Tests\Feature;

use App\Models\Empresa;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RolesEsquemaTest extends TestCase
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

    public function test_un_rol_puede_tener_descripcion_y_codigo_de_sistema(): void
    {
        $empresa = $this->crearEmpresa('20555555551');
        $rol = $this->crearRol($empresa, 'administrador', 'administrador', 'Administra la empresa.');

        $this->assertSame('Administra la empresa.', $rol->descripcion);
        $this->assertSame('administrador', $rol->codigo_sistema);
    }

    public function test_descripcion_puede_ser_null(): void
    {
        $empresa = $this->crearEmpresa('20555555552');
        $rol = $this->crearRol($empresa, 'operador', null, null);

        $this->assertNull($rol->descripcion);
    }

    public function test_codigo_sistema_puede_ser_null(): void
    {
        $empresa = $this->crearEmpresa('20555555553');
        $rol = $this->crearRol($empresa, 'personalizado', null, null);

        $this->assertNull($rol->codigo_sistema);
    }

    public function test_empresas_diferentes_pueden_usar_el_mismo_codigo_sistema(): void
    {
        $empresaA = $this->crearEmpresa('20555555554');
        $empresaB = $this->crearEmpresa('20555555555');

        $rolA = $this->crearRol($empresaA, 'administrador', 'administrador');
        $rolB = $this->crearRol($empresaB, 'administrador', 'administrador');

        $this->assertNotSame($rolA->id, $rolB->id);
        $this->assertSame('administrador', $rolA->codigo_sistema);
        $this->assertSame('administrador', $rolB->codigo_sistema);
    }

    public function test_una_empresa_no_puede_repetir_un_codigo_sistema(): void
    {
        $empresa = $this->crearEmpresa('20555555556');
        $this->crearRol($empresa, 'administrador', 'administrador');

        try {
            $this->crearRol($empresa, 'administrador alterno', 'administrador');
            $this->fail('La empresa no debe poder repetir codigo_sistema.');
        } catch (QueryException) {
            $this->assertDatabaseCount('roles', 1);
        }
    }

    public function test_una_empresa_puede_tener_varios_roles_personalizados_sin_codigo_sistema(): void
    {
        $empresa = $this->crearEmpresa('20555555557');

        $rolA = $this->crearRol($empresa, 'auxiliar', null);
        $rolB = $this->crearRol($empresa, 'consultor', null);

        $this->assertNotSame($rolA->id, $rolB->id);
        $this->assertSame(2, Role::query()->where('empresa_id', $empresa->id)->count());
        $this->assertDatabaseHas('roles', [
            'id' => $rolA->id,
            'empresa_id' => $empresa->id,
            'codigo_sistema' => null,
        ]);
        $this->assertDatabaseHas('roles', [
            'id' => $rolB->id,
            'empresa_id' => $empresa->id,
            'codigo_sistema' => null,
        ]);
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
        ?string $descripcion = null,
    ): Role {
        $teamAnterior = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            return Role::create([
                'empresa_id' => $empresa->id,
                'name' => $nombre,
                'guard_name' => 'web',
                'codigo_sistema' => $codigoSistema,
                'descripcion' => $descripcion,
            ]);
        } finally {
            $this->registrar->setPermissionsTeamId($teamAnterior);
        }
    }
}
