<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use App\Support\CatalogoPermisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmpresaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_autenticado_registra_empresa_y_queda_como_administrador(): void
    {
        $usuario = User::factory()->create();

        $response = $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/empresas', $this->datosEmpresa());

        $response->assertCreated()
            ->assertJsonPath('message', 'Empresa registrada correctamente.')
            ->assertJsonPath('empresa.razon_social', 'Comercial Andina SAC')
            ->assertJsonPath('empresa.activo', true);

        $empresa = Empresa::where('numero_documento', '20555555555')->firstOrFail();

        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->id,
            'user_id' => $usuario->id,
            'rol' => 'administrador',
            'activo' => true,
        ]);

        $rolAdministrador = Role::query()
            ->where('empresa_id', $empresa->id)
            ->where('codigo_sistema', 'administrador')
            ->where('guard_name', 'web')
            ->firstOrFail();

        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $rolAdministrador->id,
            'empresa_id' => $empresa->id,
            'model_id' => $usuario->id,
            'model_type' => $usuario->getMorphClass(),
        ]);
        $this->assertEqualsCanonicalizing(
            CatalogoPermisos::nombres(),
            $rolAdministrador->permissions()->pluck('name')->all()
        );
        $this->assertFalse(
            $rolAdministrador->permissions()->where('name', 'like', 'plataforma.%')->exists()
        );
    }

    public function test_registro_revierte_la_empresa_y_membresia_si_falla_la_provision_del_administrador(): void
    {
        $usuario = User::factory()->create();
        $this->mock(ProvisionarAdministradorInicialService::class)
            ->shouldReceive('ejecutar')
            ->once()
            ->andThrow(new \RuntimeException('Fallo controlado de provision.'));

        $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/empresas', $this->datosEmpresa())
            ->assertServerError();

        $this->assertDatabaseCount('empresas', 0);
        $this->assertDatabaseCount('empresa_usuario', 0);
        $this->assertDatabaseCount('roles', 0);
        $this->assertDatabaseCount('model_has_roles', 0);
    }

    public function test_usuario_no_autenticado_no_puede_registrar_empresas(): void
    {
        $this->postJson('/api/empresas', $this->datosEmpresa())
            ->assertUnauthorized();

        $this->assertDatabaseCount('empresas', 0);
    }

    public function test_usuario_no_autenticado_no_puede_listar_empresas(): void
    {
        $this->getJson('/api/empresas')->assertUnauthorized();
    }

    public function test_usuario_lista_solo_sus_empresas_activas(): void
    {
        $usuario = User::factory()->create();
        $empresaActiva = $this->crearEmpresa('20111111111');
        $asociacionInactiva = $this->crearEmpresa('20222222222');
        $empresaInactiva = $this->crearEmpresa('20333333333', activo: false);

        $usuario->empresas()->attach($empresaActiva->id, [
            'rol' => 'administrador',
            'activo' => true,
        ]);
        $usuario->empresas()->attach($asociacionInactiva->id, [
            'rol' => 'usuario',
            'activo' => false,
        ]);
        $usuario->empresas()->attach($empresaInactiva->id, [
            'rol' => 'usuario',
            'activo' => true,
        ]);

        $response = $this->actingAs($usuario, 'sanctum')
            ->getJson('/api/empresas');

        $response->assertOk()
            ->assertJsonCount(1, 'empresas')
            ->assertJsonPath('empresas.0.id', $empresaActiva->id)
            ->assertJsonMissing(['numero_documento' => '20222222222'])
            ->assertJsonMissing(['numero_documento' => '20333333333']);
    }

    public function test_usuario_no_puede_listar_empresas_de_otro_usuario(): void
    {
        $usuarioAutenticado = User::factory()->create();
        $otroUsuario = User::factory()->create();
        $empresaAjena = $this->crearEmpresa('20444444444');

        $otroUsuario->empresas()->attach($empresaAjena->id, [
            'rol' => 'administrador',
            'activo' => true,
        ]);

        $response = $this->actingAs($usuarioAutenticado, 'sanctum')
            ->getJson('/api/empresas');

        $response->assertOk()
            ->assertJsonCount(0, 'empresas')
            ->assertJsonMissing(['numero_documento' => '20444444444']);
    }

    public function test_registro_valida_campos_obligatorios(): void
    {
        $usuario = User::factory()->create();

        $response = $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/empresas', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['razon_social', 'numero_documento']);

        $this->assertDatabaseCount('empresas', 0);
    }

    public function test_registro_rechaza_una_zona_horaria_invalida(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/empresas', [...$this->datosEmpresa(), 'zona_horaria' => 'Zona/No-Valida'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['zona_horaria']);

        $this->assertDatabaseCount('empresas', 0);
        $this->assertDatabaseCount('empresa_usuario', 0);
    }

    public function test_no_se_puede_registrar_un_documento_duplicado(): void
    {
        $usuario = User::factory()->create();
        $this->crearEmpresa('20555555555');

        $response = $this->actingAs($usuario, 'sanctum')
            ->postJson('/api/empresas', $this->datosEmpresa());

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['numero_documento']);

        $this->assertDatabaseCount('empresas', 1);
    }

    /** @return array<string, mixed> */
    private function datosEmpresa(): array
    {
        return [
            'razon_social' => 'Comercial Andina SAC',
            'tipo_documento' => '06',
            'numero_documento' => '20555555555',
            'correo' => 'contacto@andina.example',
            'telefono' => '999123456',
            'direccion' => 'Av. Principal 123',
            'codigo_pais' => 'PE',
            'codigo_moneda' => 'PEN',
            'zona_horaria' => 'America/Lima',
        ];
    }

    private function crearEmpresa(string $numeroDocumento, bool $activo = true): Empresa
    {
        return Empresa::create([
            'razon_social' => 'Empresa '.$numeroDocumento,
            'numero_documento' => $numeroDocumento,
            'activo' => $activo,
        ]);
    }
}
