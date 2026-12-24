<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\ProvisionarRolesInicialesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SimulacionIntegracionContablePreliminarTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 20991230000;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        if (! Route::has('contabilidad.reglas-integracion.index')) {
            Route::prefix('api')->group(require base_path('routes/contabilidad_borradores.php'));
        }
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_simula_importe_decimal_exacto_y_guarda_snapshot_sin_crear_voucher(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $regla = $this->crearRegla($token, 'SIM-VENTA-01');
        $antes = DB::table('comprobantes_contables_borrador')->count();

        $respuesta = $this->solicitud($token)->postJson("/api/contabilidad/reglas-integracion/{$regla}/simulaciones", $this->payload())
            ->assertCreated()
            ->assertJsonPath('repetida', false)
            ->assertJsonPath('simulacion_integracion_contable_preliminar.version', 1)
            ->assertJsonPath('simulacion_integracion_contable_preliminar.codigo_moneda', 'PEN')
            ->assertJsonPath('simulacion_integracion_contable_preliminar.importe_referencia', '1250.30')
            ->assertJsonPath('simulacion_integracion_contable_preliminar.lineas.0.debe', '1250.30')
            ->assertJsonPath('simulacion_integracion_contable_preliminar.lineas.1.haber', '1250.30')
            ->assertJsonPath('simulacion_integracion_contable_preliminar.oficial', false)
            ->assertJsonPath('simulacion_integracion_contable_preliminar.contabilizable', false)
            ->assertJsonPath('simulacion_integracion_contable_preliminar.regla_activada', false)
            ->assertJsonPath('simulacion_integracion_contable_preliminar.snapshot_regla.estado_revision', 'pendiente_validacion_profesional');

        $simulacionId = $respuesta->json('simulacion_integracion_contable_preliminar.id');
        $this->assertDatabaseHas('simulaciones_integracion_contable_preliminares', [
            'id' => $simulacionId,
            'empresa_id' => $empresa->getKey(),
            'regla_integracion_contable_preliminar_id' => $regla,
            'importe_referencia' => '1250.30',
        ]);
        $this->assertSame($antes, DB::table('comprobantes_contables_borrador')->count());
        $this->assertDatabaseCount('comprobante_contable_borrador_lineas', 0);
        $this->assertStringContainsString('no oficial y no contabilizable', $respuesta->json('alcance'));
    }

    public function test_idempotencia_retorna_snapshot_igual_y_rechaza_contenido_distinto(): void
    {
        [, $token] = $this->prepararAdministrador();
        $regla = $this->crearRegla($token, 'SIM-IDEM-01');
        $payload = $this->payload();
        $id = $this->solicitud($token)->postJson("/api/contabilidad/reglas-integracion/{$regla}/simulaciones", $payload)
            ->assertCreated()->json('simulacion_integracion_contable_preliminar.id');

        $this->solicitud($token)->postJson("/api/contabilidad/reglas-integracion/{$regla}/simulaciones", $payload)
            ->assertOk()->assertJsonPath('repetida', true)
            ->assertJsonPath('simulacion_integracion_contable_preliminar.id', $id)
            ->assertJsonPath('simulacion_integracion_contable_preliminar.version', 1);

        $payload['importe_referencia'] = '1250.31';
        $this->solicitud($token)->postJson("/api/contabilidad/reglas-integracion/{$regla}/simulaciones", $payload)->assertStatus(409);
        $this->assertDatabaseCount('simulaciones_integracion_contable_preliminares', 1);
    }

    public function test_una_edicion_de_regla_genera_otra_version_y_no_altera_el_snapshot_anterior(): void
    {
        [, $token] = $this->prepararAdministrador();
        $regla = $this->crearRegla($token, 'SIM-VERSION-01');
        $primera = $this->solicitud($token)->postJson("/api/contabilidad/reglas-integracion/{$regla}/simulaciones", $this->payload())
            ->assertCreated()->json('simulacion_integracion_contable_preliminar');
        $datosRegla = [
            'nombre' => 'Nombre revisado de referencia', 'modulo_origen' => 'ventas', 'evento_origen' => 'documento.confirmado',
            'cuenta_debe_id' => $primera['snapshot_regla']['cuentas']['debe']['id'],
            'cuenta_haber_id' => $primera['snapshot_regla']['cuentas']['haber']['id'],
        ];
        $this->solicitud($token)->putJson("/api/contabilidad/reglas-integracion/{$regla}", $datosRegla)->assertOk();

        $payload = $this->payload();
        $payload['clave_idempotencia'] = 'sim-version-02';
        $segunda = $this->solicitud($token)->postJson("/api/contabilidad/reglas-integracion/{$regla}/simulaciones", $payload)
            ->assertCreated()->json('simulacion_integracion_contable_preliminar');

        $this->assertSame(1, $primera['version']);
        $this->assertSame('Regla de simulación', $primera['snapshot_regla']['nombre']);
        $this->assertSame(2, $segunda['version']);
        $this->assertSame('Nombre revisado de referencia', $segunda['snapshot_regla']['nombre']);
    }

    public function test_rechaza_regla_inexistente_o_ajena_y_no_lista_snapshots_de_otra_empresa(): void
    {
        [$empresaA, $tokenA] = $this->prepararAdministrador();
        [$empresaB, $tokenB] = $this->prepararAdministrador();
        $reglaA = $this->crearRegla($tokenA, 'SIM-A-01');
        $reglaB = $this->crearRegla($tokenB, 'SIM-B-01');
        $this->solicitud($tokenA)->postJson("/api/contabilidad/reglas-integracion/{$reglaB}/simulaciones", $this->payload())->assertNotFound();
        $this->solicitud($tokenA)->getJson("/api/contabilidad/reglas-integracion/{$reglaB}/simulaciones")->assertNotFound();
        $this->solicitud($tokenA)->postJson('/api/contabilidad/reglas-integracion/999999/simulaciones', $this->payload())->assertNotFound();

        $this->solicitud($tokenB)->postJson("/api/contabilidad/reglas-integracion/{$reglaB}/simulaciones", $this->payload())->assertCreated();
        $this->solicitud($tokenA)->getJson("/api/contabilidad/reglas-integracion/{$reglaA}/simulaciones")
            ->assertOk()->assertJsonCount(0, 'simulaciones_integracion_contable_preliminares.data');
        $this->assertDatabaseHas('simulaciones_integracion_contable_preliminares', ['empresa_id' => $empresaB->getKey(), 'regla_integracion_contable_preliminar_id' => $reglaB]);
        $this->assertDatabaseMissing('simulaciones_integracion_contable_preliminares', ['empresa_id' => $empresaA->getKey(), 'regla_integracion_contable_preliminar_id' => $reglaB]);
    }

    public function test_rechaza_cuenta_inactiva_y_precision_decimal_invalida(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $regla = $this->crearRegla($token, 'SIM-INACTIVA-01');
        $payload = $this->payload();
        $payload['importe_referencia'] = '1250.301';
        $payload['clave_idempotencia'] = 'sim-decimal-invalid';
        $this->solicitud($token)->postJson("/api/contabilidad/reglas-integracion/{$regla}/simulaciones", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['importe_referencia']);

        $cuentaId = DB::table('reglas_integracion_contable_preliminares')->where('id', $regla)->value('cuenta_haber_id');
        DB::table('cuentas_contables')->where('empresa_id', $empresa->getKey())->where('id', $cuentaId)->update(['activo' => false]);
        $payload = $this->payload();
        $payload['clave_idempotencia'] = 'sim-cuenta-inactiva';
        $this->solicitud($token)->postJson("/api/contabilidad/reglas-integracion/{$regla}/simulaciones", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['regla']);

        $this->assertDatabaseCount('simulaciones_integracion_contable_preliminares', 0);
        $this->assertDatabaseHas('reglas_integracion_contable_preliminares', ['empresa_id' => $empresa->getKey(), 'id' => $regla]);
    }

    public function test_no_acepta_empresa_id_en_el_cuerpo_y_una_membresia_sin_permiso_no_simula(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $regla = $this->crearRegla($token, 'SIM-AUTH-01');
        $payload = $this->payload();
        $payload['empresa_id'] = $empresa->getKey();
        $payload['clave_idempotencia'] = 'sim-forbid-company';
        $this->solicitud($token)->postJson("/api/contabilidad/reglas-integracion/{$regla}/simulaciones", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $miembro = User::factory()->create();
        $empresa->usuarios()->attach($miembro->getKey(), ['rol' => 'lector', 'activo' => true]);
        $tokenMiembro = $this->token($miembro, $empresa, 'lector-simulacion');
        $payload = $this->payload();
        $payload['clave_idempotencia'] = 'sim-without-permission';
        $this->solicitud($tokenMiembro)->postJson("/api/contabilidad/reglas-integracion/{$regla}/simulaciones", $payload)->assertForbidden();
        $this->assertDatabaseCount('simulaciones_integracion_contable_preliminares', 0);
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa simulación '.$this->documento,
            'tipo_documento' => '06', 'numero_documento' => (string) $this->documento++,
            'codigo_pais' => 'PE', 'codigo_moneda' => 'PEN', 'zona_horaria' => 'America/Lima', 'activo' => true,
        ]);
        $usuario->empresas()->attach($empresa->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarRolesInicialesService::class)->paraEmpresaNueva($empresa, $usuario);

        return [$empresa, $this->token($usuario, $empresa, 'administrador')];
    }

    private function crearRegla(string $token, string $codigo): int
    {
        $debe = $this->solicitud($token)->postJson('/api/contabilidad/cuentas', ['codigo' => "{$codigo}-D", 'nombre' => 'Cuenta debe simulada'])
            ->assertCreated()->json('cuenta_contable.id');
        $haber = $this->solicitud($token)->postJson('/api/contabilidad/cuentas', ['codigo' => "{$codigo}-H", 'nombre' => 'Cuenta haber simulada'])
            ->assertCreated()->json('cuenta_contable.id');

        return $this->solicitud($token)->postJson('/api/contabilidad/reglas-integracion', [
            'codigo' => $codigo, 'nombre' => 'Regla de simulación', 'modulo_origen' => 'ventas',
            'evento_origen' => 'documento.confirmado', 'cuenta_debe_id' => $debe, 'cuenta_haber_id' => $haber,
        ])->assertCreated()->json('regla_integracion_contable_preliminar.id');
    }

    private function payload(): array
    {
        return [
            'fecha_supuesto' => '2026-12-24', 'codigo_moneda' => 'PEN', 'importe_referencia' => '1250.30',
            'descripcion_hipotetica' => 'Venta ficticia para probar el mapeo', 'clave_idempotencia' => 'simulacion-prueba-001',
        ];
    }

    private function token(User $usuario, Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken($nombre);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return $token->plainTextToken;
    }

    private function solicitud(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
