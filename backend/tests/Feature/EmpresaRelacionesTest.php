<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\EmpresaConfiguracion;
use App\Models\EmpresaUsuario;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmpresaRelacionesTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_puede_pertenecer_a_varias_empresas(): void
    {
        $usuario = User::factory()->create();
        $primeraEmpresa = $this->crearEmpresa('20123456789');
        $segundaEmpresa = $this->crearEmpresa('20987654321');

        $usuario->empresas()->attach($primeraEmpresa->id, [
            'rol' => 'administrador',
            'activo' => true,
        ]);
        $usuario->empresas()->attach($segundaEmpresa->id, [
            'rol' => 'usuario',
            'activo' => false,
        ]);

        $this->assertCount(2, $usuario->empresas);
        $this->assertSame(
            'administrador',
            $usuario->empresas->firstWhere('id', $primeraEmpresa->id)->pivot->rol
        );
        $this->assertFalse(
            (bool) $usuario->empresas->firstWhere('id', $segundaEmpresa->id)->pivot->activo
        );
        $this->assertCount(2, $usuario->empresaUsuarios);
        $this->assertTrue($primeraEmpresa->usuarios->contains('id', $usuario->id));
        $this->assertSame($usuario->id, $primeraEmpresa->empresaUsuarios->sole()->user_id);
    }

    public function test_modelo_empresa_usuario_expone_empresa_y_usuario(): void
    {
        $usuario = User::factory()->create();
        $empresa = $this->crearEmpresa('20111111111');

        $pertenencia = EmpresaUsuario::create([
            'empresa_id' => $empresa->id,
            'user_id' => $usuario->id,
            'rol' => 'contador',
            'activo' => true,
        ]);

        $this->assertSame('empresa_usuario', $pertenencia->getTable());
        $this->assertSame($empresa->id, $pertenencia->empresa->id);
        $this->assertSame($usuario->id, $pertenencia->usuario->id);
        $this->assertTrue($pertenencia->activo);
    }

    public function test_empresa_se_relaciona_con_sucursales_y_configuraciones(): void
    {
        $empresa = $this->crearEmpresa('20199999999');

        $sucursal = Sucursal::create([
            'empresa_id' => $empresa->id,
            'codigo' => 'PRI',
            'nombre' => 'Principal',
            'es_principal' => true,
            'activo' => true,
        ]);
        $configuracion = EmpresaConfiguracion::create([
            'empresa_id' => $empresa->id,
            'clave' => 'idioma',
            'valor' => 'es',
            'tipo' => 'texto',
        ]);

        $this->assertSame($empresa->id, $sucursal->empresa->id);
        $this->assertSame($empresa->id, $configuracion->empresa->id);
        $this->assertTrue($sucursal->es_principal);
        $this->assertSame($sucursal->id, $empresa->sucursales->sole()->id);
        $this->assertSame($configuracion->id, $empresa->configuraciones->sole()->id);
    }

    private function crearEmpresa(string $numeroDocumento): Empresa
    {
        return Empresa::create([
            'razon_social' => 'Empresa '.$numeroDocumento,
            'tipo_documento' => '06',
            'numero_documento' => $numeroDocumento,
        ]);
    }
}
