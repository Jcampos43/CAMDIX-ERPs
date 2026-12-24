<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CierreInventarioApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 94000000000;

    public function test_administrador_cierra_consulta_y_reabre_un_periodo_por_api(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador();

        $creado = $this->withToken($token)->postJson('/api/inventario/cierres', [
            'periodo_inicio' => '2020-01-01',
            'periodo_fin' => '2020-01-31',
        ])->assertCreated()->assertJsonPath('cierre.empresa_id', $empresa->id)->assertJsonPath('cierre.version', 1);

        $id = $creado->json('cierre.id');
        $this->withToken($token)->getJson('/api/inventario/cierres')->assertOk()->assertJsonPath('cierres.total', 1);
        $this->withToken($token)->getJson("/api/inventario/cierres/{$id}/detalles")->assertOk()->assertJsonPath('version', 1);
        $this->withToken($token)->postJson("/api/inventario/cierres/{$id}/reabrir", [
            'motivo' => 'Revisión de conciliación del periodo.',
        ])->assertOk()->assertJsonPath('cierre.estado', 'reabierto');
    }

    public function test_rechaza_contexto_sin_empresa(): void
    {
        [, $usuario] = $this->prepararAdministrador();
        $tokenSinContexto = $usuario->createToken('sin-empresa')->plainTextToken;

        $this->withToken($tokenSinContexto)->getJson('/api/inventario/cierres')->assertConflict();
    }

    public function test_rechaza_empresa_id_del_cliente(): void
    {
        [, , $token] = $this->prepararAdministrador();

        $this->withToken($token)->postJson('/api/inventario/cierres', [
            'empresa_id' => 999999,
            'periodo_inicio' => '2020-01-01',
            'periodo_fin' => '2020-01-31',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
    }

    public function test_rechaza_solicitudes_no_autenticadas_y_usuarios_sin_permiso_de_cierre(): void
    {
        [$empresa] = $this->prepararAdministrador();
        $this->getJson('/api/inventario/cierres')->assertUnauthorized();

        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'legado', 'activo' => true]);
        $token = $this->crearToken($usuario, $empresa);
        $this->withToken($token)->postJson('/api/inventario/cierres', [
            'periodo_inicio' => '2020-01-01',
            'periodo_fin' => '2020-01-31',
        ])->assertForbidden();
    }

    /** @return array{Empresa, User, string} */
    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa cierre API',
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        return [$empresa, $usuario, $this->crearToken($usuario, $empresa)];
    }

    private function crearToken(User $usuario, Empresa $empresa): string
    {
        $token = $usuario->createToken('api-cierre-'.$empresa->id);
        $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return $token->plainTextToken;
    }
}
