<?php

namespace Tests\Feature;

use App\Models\AdministradorPlataforma;
use App\Models\Empresa;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class IndicadoresSaasPlataformaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_indicadores_agrupan_la_ultima_suscripcion_sin_exponer_empresas_ni_sumar_monedas(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-26 12:00:00', 'UTC'));

        $empresaActiva = $this->crearEmpresa('20512345671');
        $empresaActiva->suscripciones()->firstOrFail()->forceFill([
            'estado' => 'activa',
            'plan_nombre' => 'Profesional',
            'fecha_inicio' => now('UTC')->subMonth(),
            'fecha_fin' => now('UTC')->addDays(6),
        ])->save();
        $empresaActiva->suscripciones()->create([
            'plan_id' => null,
            'administrador_plataforma_id' => null,
            'tipo' => 'pagada',
            'estado' => 'activa',
            'plan_nombre' => 'Profesional futuro',
            'periodicidad' => 'mensual',
            'precio' => '59.90',
            'moneda' => 'USD',
            'limites' => [],
            'fecha_inicio' => now('UTC')->addMonth(),
            'fecha_fin' => now('UTC')->addMonths(2),
        ]);

        $empresaVencida = $this->crearEmpresa('20512345672');
        $empresaVencida->suscripciones()->firstOrFail()->forceFill([
            'estado' => 'activa',
            'plan_nombre' => 'Básico',
            'fecha_inicio' => now('UTC')->subMonths(2),
            'fecha_fin' => now('UTC')->subDay(),
        ])->save();

        $empresaSinSuscripcion = $this->crearEmpresa('20512345673');
        $empresaSinSuscripcion->suscripciones()->delete();
        $empresaSuspendida = $this->crearEmpresa('20512345674');
        $empresaSuspendida->forceFill(['activo' => false])->save();
        $empresaSuspendida->suscripciones()->firstOrFail()->forceFill([
            'estado' => 'cancelada',
            'plan_nombre' => 'Básico',
            'fecha_inicio' => now('UTC')->subMonths(2),
            'fecha_fin' => now('UTC')->subMonth(),
        ])->save();

        $operador = AdministradorPlataforma::query()->create([
            'name' => 'Operador indicadores',
            'email' => 'indicadores@camdix.test',
            'password' => bcrypt('Prueba-Segura-Indicadores-2026'),
            'activo' => true,
        ]);
        $token = $operador->createToken('indicadores-test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/plataforma/indicadores-saas')
            ->assertOk()
            ->assertJsonPath('indicadores.corte_utc', '2026-12-26 12:00:00')
            ->assertJsonPath('indicadores.empresas.total', 4)
            ->assertJsonPath('indicadores.empresas.activas', 3)
            ->assertJsonPath('indicadores.empresas.suspendidas', 1)
            ->assertJsonPath('indicadores.empresas.sin_suscripcion', 1)
            ->assertJsonPath('indicadores.suscripciones.por_estado.activa', 1)
            ->assertJsonPath('indicadores.suscripciones.por_estado.vencida', 1)
            ->assertJsonPath('indicadores.suscripciones.por_estado.cancelada', 1)
            ->assertJsonPath('indicadores.suscripciones.por_plan.1.plan', 'Profesional')
            ->assertJsonPath('indicadores.suscripciones.vencen_en_7_dias', 1)
            ->assertJsonPath('indicadores.suscripciones.vencen_en_30_dias', 1)
            ->assertJsonPath('indicadores.naturaleza', 'Indicadores operativos agregados de administración de plataforma; no son ingresos, facturación ni métricas contables.')
            ->assertJsonMissingPath('indicadores.empresas.razon_social')
            ->assertJsonMissingPath('indicadores.suscripciones.por_plan.0.precio');
    }

    public function test_endpoint_de_indicadores_requiere_operador_de_plataforma(): void
    {
        $this->getJson('/api/plataforma/indicadores-saas')->assertUnauthorized();

        $usuario = User::factory()->create();
        $tokenEmpresarial = $usuario->createToken('token-empresa');
        PersonalAccessToken::query()->whereKey($tokenEmpresarial->accessToken->getKey())->update(['empresa_id' => null]);

        $this->withToken($tokenEmpresarial->plainTextToken)
            ->getJson('/api/plataforma/indicadores-saas')
            ->assertForbidden();
    }

    public function test_indicadores_aplican_la_cancelacion_efectiva_en_el_corte_utc(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-26 12:00:00', 'UTC'));
        $empresa = $this->crearEmpresa('20512345675');
        $empresa->suscripciones()->firstOrFail()->forceFill([
            'estado' => 'cancelacion_pendiente',
            'plan_nombre' => 'Plan ficticio de prueba',
            'fecha_inicio' => now('UTC')->subDay(),
            'fecha_fin' => now('UTC')->addMonth(),
            'cancelacion_efectiva_en' => now('UTC')->subMinute(),
        ])->save();

        $operador = AdministradorPlataforma::query()->create([
            'name' => 'Operador cancelación efectiva',
            'email' => 'indicadores-cancelacion@camdix.test',
            'password' => bcrypt('Prueba-Segura-Cancelacion-2026'),
            'activo' => true,
        ]);

        $this->withToken($operador->createToken('cancelacion-efectiva')->plainTextToken)
            ->getJson('/api/plataforma/indicadores-saas')
            ->assertOk()
            ->assertJsonPath('indicadores.suscripciones.con_registro_actual', 1)
            ->assertJsonPath('indicadores.suscripciones.por_estado.cancelada', 1)
            ->assertJsonPath('indicadores.suscripciones.por_estado.cancelacion_pendiente', 0);
    }

    private function crearEmpresa(string $documento): Empresa
    {
        return Empresa::query()->create([
            'razon_social' => 'Empresa SaaS '.$documento,
            'tipo_documento' => '06',
            'numero_documento' => $documento,
            'codigo_pais' => 'PE',
            'codigo_moneda' => 'PEN',
            'zona_horaria' => 'America/Lima',
            'activo' => true,
        ]);
    }
}
