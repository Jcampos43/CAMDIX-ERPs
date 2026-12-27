<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\PoliticaContableService;
use App\Services\ProvisionarRolesInicialesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LibroSimuladoContableApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 20991234000;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        if (! Route::has('contabilidad.reportes.libro-simulado')) {
            Route::prefix('api')->group(require base_path('routes/contabilidad_libro_simulado.php'));
        }
        if (! Route::has('contabilidad.reglas-integracion.index')) {
            Route::prefix('api')->group(require base_path('routes/contabilidad_borradores.php'));
        }
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_construye_diario_mayor_y_balanza_de_snapshots_hipoteticos_sin_crear_asientos(): void
    {
        [$empresa, $token, $administrador] = $this->prepararAdministrador();
        $politica = app(PoliticaContableService::class)->crearVersionBorrador($empresa, $administrador, [
            'produccion' => ['metodo_costeo' => 'variable_solo_analisis'],
        ]);
        [$regla, $cuentaDebe, $cuentaHaber] = $this->crearRegla($token, 'LIBRO-SIM-01');
        $antes = DB::table('comprobantes_contables_borrador')->count();
        $antesLineas = DB::table('comprobante_contable_borrador_lineas')->count();
        $primera = $this->crearSimulacion($token, $regla, 'libro-sim-001', '125.30');
        $segunda = $this->crearSimulacion($token, $regla, 'libro-sim-002', '75.00');
        $this->assertDatabaseHas('simulaciones_integracion_contable_preliminares', [
            'id' => $primera,
            'empresa_id' => $empresa->getKey(),
        ]);
        $snapshot = DB::table('simulaciones_integracion_contable_preliminares')->where('id', $primera)->value('snapshot_regla');
        $snapshot = is_array($snapshot) ? $snapshot : json_decode((string) $snapshot, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($politica->version, $snapshot['politica_contable']['version']);
        $this->assertSame('variable_solo_analisis', $snapshot['politica_contable']['configuracion']['produccion']['metodo_costeo']);
        $this->assertFalse($snapshot['politica_contable']['contabilizacion_definitiva_habilitada']);

        $this->solicitud($token)->getJson('/api/contabilidad/reportes/libro-simulado?tipo=diario&simulacion_ids[]='.$primera.'&simulacion_ids[]='.$segunda)
            ->assertOk()
            ->assertJsonPath('libro_simulado.es_simulacion', true)
            ->assertJsonPath('libro_simulado.oficial', false)
            ->assertJsonPath('libro_simulado.contabilizable', false)
            ->assertJsonPath('libro_simulado.totales_por_moneda.0.debe', '200.30')
            ->assertJsonPath('libro_simulado.totales_por_moneda.0.haber', '200.30')
            ->assertJsonCount(4, 'libro_simulado.lineas');

        $this->solicitud($token)->getJson('/api/contabilidad/reportes/libro-simulado?tipo=mayor&cuenta_contable_id='.$cuentaDebe.'&simulacion_ids[]='.$primera.'&simulacion_ids[]='.$segunda)
            ->assertOk()
            ->assertJsonCount(2, 'libro_simulado.lineas')
            ->assertJsonPath('libro_simulado.lineas.0.cuenta_contable_id', $cuentaDebe)
            ->assertJsonPath('libro_simulado.totales_por_moneda.0.debe', '200.30')
            ->assertJsonPath('libro_simulado.totales_por_moneda.0.haber', '0.00');

        $this->solicitud($token)->getJson('/api/contabilidad/reportes/libro-simulado?tipo=balanza&simulacion_ids[]='.$primera.'&simulacion_ids[]='.$segunda)
            ->assertOk()
            ->assertJsonCount(2, 'libro_simulado.balanza_por_cuenta_y_moneda')
            ->assertJsonPath('libro_simulado.balanza_por_cuenta_y_moneda.0.movimiento_neto_debe_menos_haber', '200.30')
            ->assertJsonPath('libro_simulado.balanza_por_cuenta_y_moneda.1.movimiento_neto_debe_menos_haber', '-200.30');

        $this->assertSame($antes, DB::table('comprobantes_contables_borrador')->count());
        $this->assertSame($antesLineas, DB::table('comprobante_contable_borrador_lineas')->count());
    }

    public function test_rechaza_simulaciones_ajenas_empresa_id_y_publicacion(): void
    {
        [, $tokenA] = $this->prepararAdministrador();
        [, $tokenB] = $this->prepararAdministrador();
        [$reglaA] = $this->crearRegla($tokenA, 'LIBRO-SIM-A');
        [$reglaB] = $this->crearRegla($tokenB, 'LIBRO-SIM-B');
        $simulacionAjena = $this->crearSimulacion($tokenB, $reglaB, 'libro-sim-b-001', '10.00');

        $this->solicitud($tokenA)->getJson('/api/contabilidad/reportes/libro-simulado?tipo=diario&simulacion_ids[]='.$simulacionAjena)->assertNotFound();
        $this->solicitud($tokenA)->getJson('/api/contabilidad/reportes/libro-simulado?tipo=diario&empresa_id=1&simulacion_ids[]='.$simulacionAjena)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitud($tokenA)->getJson('/api/contabilidad/reportes/libro-simulado?tipo=diario&publicar=1&simulacion_ids[]='.$simulacionAjena)
            ->assertUnprocessable()->assertJsonValidationErrors(['publicar']);
        $this->assertSame(0, DB::table('simulaciones_integracion_contable_preliminares')->where('regla_integracion_contable_preliminar_id', $reglaA)->count());
    }

    public function test_solo_quien_tiene_permiso_de_ver_reglas_preliminares_puede_consultar(): void
    {
        [$empresa, $adminToken] = $this->prepararAdministrador();
        [$regla] = $this->crearRegla($adminToken, 'LIBRO-SIM-AUTH');
        $simulacion = $this->crearSimulacion($adminToken, $regla, 'libro-sim-auth-001', '11.00');
        $lector = User::factory()->create();
        $empresa->usuarios()->attach($lector->getKey(), ['rol' => 'lector', 'activo' => true]);
        $token = $this->token($lector, $empresa, 'libro-sim-sin-permiso');

        $this->solicitud($token)->getJson('/api/contabilidad/reportes/libro-simulado?tipo=diario&simulacion_ids[]='.$simulacion)->assertForbidden();
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa libro simulado '.$this->documento,
            'tipo_documento' => '06',
            'numero_documento' => (string) $this->documento++,
            'codigo_pais' => 'PE',
            'codigo_moneda' => 'PEN',
            'zona_horaria' => 'America/Lima',
            'activo' => true,
        ]);
        $usuario->empresas()->attach($empresa->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarRolesInicialesService::class)->paraEmpresaNueva($empresa, $usuario);

        return [$empresa, $this->token($usuario, $empresa, 'administrador-libro-simulado'), $usuario];
    }

    private function crearRegla(string $token, string $codigo): array
    {
        $cuentaDebe = $this->solicitud($token)->postJson('/api/contabilidad/cuentas', [
            'codigo' => $codigo.'-D', 'nombre' => 'Debe ficticio de simulación',
        ])->assertCreated()->json('cuenta_contable.id');
        $cuentaHaber = $this->solicitud($token)->postJson('/api/contabilidad/cuentas', [
            'codigo' => $codigo.'-H', 'nombre' => 'Haber ficticio de simulación',
        ])->assertCreated()->json('cuenta_contable.id');
        $regla = $this->solicitud($token)->postJson('/api/contabilidad/reglas-integracion', [
            'codigo' => $codigo,
            'nombre' => 'Mapeo hipotético '.$codigo,
            'modulo_origen' => 'ventas',
            'evento_origen' => 'documento.confirmado',
            'cuenta_debe_id' => $cuentaDebe,
            'cuenta_haber_id' => $cuentaHaber,
        ])->assertCreated()->json('regla_integracion_contable_preliminar.id');

        return [$regla, $cuentaDebe, $cuentaHaber];
    }

    private function crearSimulacion(string $token, int $regla, string $clave, string $importe): int
    {
        return $this->solicitud($token)->postJson('/api/contabilidad/reglas-integracion/'.$regla.'/simulaciones', [
            'fecha_supuesto' => '2026-12-26',
            'codigo_moneda' => 'PEN',
            'importe_referencia' => $importe,
            'descripcion_hipotetica' => 'Evento ficticio de prueba',
            'clave_idempotencia' => $clave,
        ])->assertCreated()
            ->assertJsonPath('simulacion_integracion_contable_preliminar.oficial', false)
            ->json('simulacion_integracion_contable_preliminar.id');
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
