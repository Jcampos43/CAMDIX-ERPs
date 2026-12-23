<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\ProvisionarRolesInicialesService;
use App\Services\SuscripcionSaasService;
use App\Services\VerificadorLimitesSuscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ContabilidadPreliminarApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 20990000400;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        if (! Route::has('contabilidad.cuentas.index')) {
            Route::prefix('api')->group(require base_path('routes/contabilidad_borradores.php'));
        }
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_administra_catalogo_periodos_y_guarda_comprobante_preliminar_idempotente(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $cuentaDebe = $this->solicitud($token)->postJson('/api/contabilidad/cuentas', [
            'codigo' => ' 1.01 ', 'nombre' => 'Caja operativa', 'descripcion' => 'Cuenta de pruebas',
        ])->assertCreated()->assertJsonPath('cuenta_contable.codigo', '1.01')->json('cuenta_contable.id');
        $cuentaHaber = $this->solicitud($token)->postJson('/api/contabilidad/cuentas', [
            'codigo' => '4.01', 'nombre' => 'Ingreso de referencia',
        ])->assertCreated()->json('cuenta_contable.id');

        $periodo = $this->solicitud($token)->postJson('/api/contabilidad/periodos', ['anio' => 2026, 'mes' => 12])
            ->assertCreated()->assertJsonPath('periodo_contable.fecha_inicio', '2026-12-01')
            ->assertJsonPath('periodo_contable.fecha_fin', '2026-12-31')->json('periodo_contable.id');
        $this->solicitud($token)->postJson('/api/contabilidad/periodos', ['anio' => 2026, 'mes' => 12])
            ->assertUnprocessable()->assertJsonValidationErrors(['mes']);

        $payload = [
            'fecha' => '2026-12-23', 'codigo_moneda' => 'PEN', 'glosa' => 'Borrador de prueba',
            'clave_idempotencia' => 'conta-borrador-001',
            'lineas' => [
                ['cuenta_contable_id' => $cuentaDebe, 'glosa' => 'Debe', 'debe' => '10.01', 'haber' => '0'],
                ['cuenta_contable_id' => $cuentaHaber, 'glosa' => 'Haber', 'debe' => '0', 'haber' => '10.00'],
            ],
        ];
        $primero = $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/comprobantes-borrador", $payload)
            ->assertCreated()->assertJsonPath('comprobante_contable_borrador.estado', 'borrador')
            ->assertJsonPath('comprobante_contable_borrador.total_debe', '10.01')
            ->assertJsonPath('comprobante_contable_borrador.total_haber', '10.00')
            ->assertJsonPath('comprobante_contable_borrador.descuadre', '0.01')
            ->assertJsonPath('comprobante_contable_borrador.cuadrado', false)
            ->assertJsonPath('comprobante_contable_borrador.lineas.0.cuenta.codigo', '1.01')
            ->json('comprobante_contable_borrador.id');
        $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/comprobantes-borrador", $payload)
            ->assertOk()->assertJsonPath('repetida', true)->assertJsonPath('comprobante_contable_borrador.id', $primero);
        $this->solicitud($token)->getJson('/api/contabilidad/comprobantes-borrador?periodo_contable_id='.$periodo)
            ->assertOk()->assertJsonCount(1, 'comprobantes_contables_borrador.data');

        $this->assertDatabaseHas('comprobantes_contables_borrador', [
            'empresa_id' => $empresa->getKey(), 'id' => $primero, 'estado' => 'borrador', 'codigo_moneda' => 'PEN',
        ]);
        $this->assertDatabaseCount('comprobante_contable_borrador_lineas', 2);
    }

    public function test_no_cruza_empresas_ni_acepta_contexto_o_publicacion_del_cliente(): void
    {
        [$empresaA, $tokenA] = $this->prepararAdministrador();
        [$empresaB, $tokenB] = $this->prepararAdministrador();
        $cuentaA = $this->crearCuenta($tokenA, 'A100', 'Cuenta A');
        $cuentaB = $this->crearCuenta($tokenB, 'B100', 'Cuenta B');
        $periodoA = $this->crearPeriodo($tokenA);
        $periodoB = $this->crearPeriodo($tokenB);

        $borradorB = $this->crearBorrador($tokenB, $periodoB, $cuentaB, 'aislado-B', '5.00', '5.00');
        $this->solicitud($tokenA)->getJson('/api/contabilidad/cuentas?empresa_id='.$empresaB->getKey())
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitud($tokenA)->getJson('/api/contabilidad/comprobantes-borrador/'.$borradorB)->assertNotFound();
        $this->solicitud($tokenA)->postJson("/api/contabilidad/periodos/{$periodoA}/comprobantes-borrador", [
            'empresa_id' => $empresaB->getKey(), 'publicar' => true, 'fecha' => '2026-12-23', 'codigo_moneda' => 'PEN',
            'glosa' => 'Intento ajeno', 'clave_idempotencia' => 'cross-company',
            'lineas' => [
                ['cuenta_contable_id' => $cuentaA, 'debe' => '1', 'haber' => '0'],
                ['cuenta_contable_id' => $cuentaB, 'debe' => '0', 'haber' => '1'],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id', 'publicar']);
        $this->solicitud($tokenA)->postJson("/api/contabilidad/periodos/{$periodoA}/comprobantes-borrador", [
            'fecha' => '2026-12-23', 'codigo_moneda' => 'PEN', 'glosa' => 'Referencia de otra empresa',
            'clave_idempotencia' => 'cross-account', 'lineas' => [
                ['cuenta_contable_id' => $cuentaB, 'debe' => '1', 'haber' => '0'],
                ['cuenta_contable_id' => $cuentaA, 'debe' => '0', 'haber' => '1'],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['lineas']);

        $this->assertDatabaseHas('comprobantes_contables_borrador', ['id' => $borradorB, 'empresa_id' => $empresaB->getKey()]);
        $this->assertDatabaseMissing('comprobantes_contables_borrador', ['empresa_id' => $empresaA->getKey(), 'clave_idempotencia' => 'cross-account']);
    }

    public function test_periodo_cerrado_rechaza_nuevos_borradores_y_fechas_fuera_de_periodo(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $cuentaDebe = $this->crearCuenta($token, 'D100', 'Debe');
        $cuentaHaber = $this->crearCuenta($token, 'H100', 'Haber');
        $periodo = $this->crearPeriodo($token);
        $payload = [
            'fecha' => '2027-01-01', 'codigo_moneda' => 'PEN', 'glosa' => 'Fecha fuera de periodo',
            'clave_idempotencia' => 'fecha-fuera-periodo', 'lineas' => [
                ['cuenta_contable_id' => $cuentaDebe, 'debe' => '1', 'haber' => '0'],
                ['cuenta_contable_id' => $cuentaHaber, 'debe' => '0', 'haber' => '1'],
            ],
        ];
        $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/comprobantes-borrador", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['fecha']);
        $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/cerrar")->assertOk()
            ->assertJsonPath('periodo_contable.estado', 'cerrado');
        $payload['fecha'] = '2026-12-15';
        $payload['clave_idempotencia'] = 'periodo-cerrado';
        $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/comprobantes-borrador", $payload)
            ->assertStatus(409);
        $this->assertDatabaseHas('periodos_contables', ['empresa_id' => $empresa->getKey(), 'id' => $periodo, 'estado' => 'cerrado']);
        $this->assertDatabaseCount('comprobantes_contables_borrador', 0);
    }

    public function test_linea_debe_tener_exactamente_un_lado_positivo_y_se_rechaza_usuario_sin_permiso(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $debe = $this->crearCuenta($token, 'E100', 'Debe');
        $haber = $this->crearCuenta($token, 'E200', 'Haber');
        $periodo = $this->crearPeriodo($token);
        $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/comprobantes-borrador", [
            'fecha' => '2026-12-01', 'codigo_moneda' => 'PEN', 'glosa' => 'Lados inválidos', 'clave_idempotencia' => 'lado-invalido',
            'lineas' => [
                ['cuenta_contable_id' => $debe, 'debe' => '1', 'haber' => '1'],
                ['cuenta_contable_id' => $haber, 'debe' => '0', 'haber' => '0'],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['lineas.0', 'lineas.1']);

        $miembro = User::factory()->create();
        $empresa->usuarios()->attach($miembro->getKey(), ['rol' => 'lector', 'activo' => true]);
        $tokenMiembro = $this->token($miembro, $empresa, 'lector');
        $this->solicitud($tokenMiembro)->getJson('/api/contabilidad/cuentas')->assertForbidden();
        $this->solicitud($tokenMiembro)->postJson('/api/contabilidad/cuentas', ['codigo' => 'Z', 'nombre' => 'No autorizado'])->assertForbidden();
        Auth::forgetGuards();
        $this->withToken('token-invalido')->getJson('/api/contabilidad/periodos')->assertUnauthorized();
        $this->assertDatabaseCount('comprobantes_contables_borrador', 0);
    }

    public function test_plan_sin_modulo_contabilidad_bloquea_lecturas_y_la_configuracion_admite_el_modulo(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $suscripcion = $empresa->suscripciones()->orderByDesc('id')->first();
        $suscripcion ??= $empresa->suscripciones()->make([
            'tipo' => 'plan', 'estado' => 'activa', 'plan_nombre' => 'Plan de prueba',
            'periodicidad' => 'mensual', 'precio' => '0.00', 'moneda' => 'PEN',
        ]);
        $suscripcion->forceFill([
            'estado' => 'activa', 'plan_nombre' => 'Plan de prueba', 'limites' => ['modulos' => ['productos']],
            'fecha_inicio' => now()->subDay(), 'fecha_fin' => now()->addMonth(),
        ])->save();

        $verificador = app(VerificadorLimitesSuscripcionService::class);
        $this->assertSame(['productos'], $empresa->fresh()->suscripciones()->firstOrFail()->limites['modulos']);
        $this->assertSame(['productos'], app(SuscripcionSaasService::class)->estado($empresa->fresh())['limites']['modulos']);
        $this->assertContains('contabilidad', $verificador->modulos());
        $this->assertSame('api/contabilidad/cuentas', Request::create('/api/contabilidad/cuentas', 'GET')->path());
        $this->expectException(HttpException::class);
        $verificador->verificarModulo($empresa->fresh(), Request::create('/api/contabilidad/cuentas', 'GET'));
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa contable preliminar '.$this->documento,
            'tipo_documento' => '06', 'numero_documento' => (string) $this->documento++,
            'codigo_pais' => 'PE', 'codigo_moneda' => 'PEN', 'zona_horaria' => 'America/Lima', 'activo' => true,
        ]);
        $usuario->empresas()->attach($empresa->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarRolesInicialesService::class)->paraEmpresaNueva($empresa, $usuario);

        return [$empresa, $this->token($usuario, $empresa, 'administrador')];
    }

    private function token(User $usuario, Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken($nombre);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return $token->plainTextToken;
    }

    private function crearCuenta(string $token, string $codigo, string $nombre): int
    {
        return $this->solicitud($token)->postJson('/api/contabilidad/cuentas', ['codigo' => $codigo, 'nombre' => $nombre])
            ->assertCreated()->json('cuenta_contable.id');
    }

    private function crearPeriodo(string $token): int
    {
        return $this->solicitud($token)->postJson('/api/contabilidad/periodos', ['anio' => 2026, 'mes' => 12])
            ->assertCreated()->json('periodo_contable.id');
    }

    private function crearBorrador(string $token, int $periodo, int $debe, string $key, string $importeDebe, string $importeHaber): int
    {
        $haber = $this->crearCuenta($token, 'H'.substr($key, -4), 'Haber');

        return $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/comprobantes-borrador", [
            'fecha' => '2026-12-23', 'codigo_moneda' => 'PEN', 'glosa' => 'Borrador '.$key, 'clave_idempotencia' => $key,
            'lineas' => [
                ['cuenta_contable_id' => $debe, 'debe' => $importeDebe, 'haber' => '0'],
                ['cuenta_contable_id' => $haber, 'debe' => '0', 'haber' => $importeHaber],
            ],
        ])->assertCreated()->json('comprobante_contable_borrador.id');
    }

    private function solicitud(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
