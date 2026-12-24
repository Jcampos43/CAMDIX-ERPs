<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LetrasFinancierasApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 95000000000;

    public function test_administrador_consulta_ambas_carteras_de_letras(): void
    {
        [$token] = $this->prepararAdministrador();

        $this->withToken($token)->getJson('/api/letras-por-cobrar')->assertOk()->assertJsonPath('letras_por_cobrar.total', 0);
        $this->withToken($token)->getJson('/api/letras-por-pagar')->assertOk()->assertJsonPath('letras_por_pagar.total', 0);
    }

    public function test_rechaza_solicitudes_sin_autenticacion_o_sin_empresa_activa(): void
    {
        [, $usuario] = $this->prepararAdministrador();
        $this->getJson('/api/letras-por-cobrar')->assertUnauthorized();
        $tokenSinEmpresa = $usuario->createToken('sin-empresa')->plainTextToken;
        $this->withToken($tokenSinEmpresa)->getJson('/api/letras-por-cobrar')->assertConflict();
    }

    public function test_el_endpoint_de_registro_rechaza_empresa_y_cuenta_provenientes_del_cliente(): void
    {
        [$token] = $this->prepararAdministrador();

        $this->withToken($token)->postJson('/api/letras-por-cobrar', [
            'empresa_id' => 999999,
            'cuenta_id' => 999999,
            'cuota_id' => 999999,
            'numero' => 'LETRA-AJENA',
            'fecha_emision' => '2026-12-01',
            'fecha_vencimiento' => '2027-01-01',
            'importe' => '10.00',
            'clave_idempotencia' => 'letra-api-ajena',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id', 'cuenta_id']);
    }

    /** @return array{string, User} */
    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa letras API',
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $token = $usuario->createToken('api-letras-'.$empresa->id);
        $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return [$token->plainTextToken, $usuario];
    }
}
