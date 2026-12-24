<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\LetraPorCobrar;
use App\Models\LetraPorPagar;
use App\Models\User;
use App\Services\LetrasCambioService;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class LetrasCambioServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 91000000000;

    public function test_registra_letra_por_cobrar_y_por_pagar_con_moneda_y_tipo_de_cambio_de_la_obligacion(): void
    {
        [$empresa, $usuario] = $this->prepararEmpresa();
        $cuotaCobrar = $this->crearCuota($empresa, 'cobrar', '100.00', '3.50');
        $cuotaPagar = $this->crearCuota($empresa, 'pagar', '80.00', '3.50');
        $servicio = app(LetrasCambioService::class);

        $cobrar = $servicio->registrar($empresa, $usuario, 'cobrar', $this->datos($cuotaCobrar, 'LC-001', '100.00', 'letra-cobrar-001'));
        $pagar = $servicio->registrar($empresa, $usuario, 'pagar', $this->datos($cuotaPagar, 'LP-001', '80.00', 'letra-pagar-001'));

        $this->assertInstanceOf(LetraPorCobrar::class, $cobrar);
        $this->assertInstanceOf(LetraPorPagar::class, $pagar);
        $this->assertSame('PEN', $cobrar->moneda);
        $this->assertSame('3.5000000000', $cobrar->tipo_cambio);
        $this->assertSame('350.00', $cobrar->importe_moneda_base);
        $this->assertSame('280.00', $pagar->importe_moneda_base);
        $this->assertSame('registrada', $cobrar->estado);
        $this->assertSame('registrada', $pagar->estado);
    }

    public function test_rechaza_importes_distintos_del_saldo_y_una_segunda_letra_vigente_para_la_misma_cuota(): void
    {
        [$empresa, $usuario] = $this->prepararEmpresa();
        $cuota = $this->crearCuota($empresa, 'cobrar', '100.00');
        $servicio = app(LetrasCambioService::class);

        try {
            $servicio->registrar($empresa, $usuario, 'cobrar', $this->datos($cuota, 'LC-002', '100.01', 'letra-cobrar-over'));
            $this->fail('Se esperaba rechazar una letra que excede el saldo.');
        } catch (ValidationException $excepcion) {
            $this->assertArrayHasKey('importe', $excepcion->errors());
        }
        try {
            $servicio->registrar($empresa, $usuario, 'cobrar', $this->datos($cuota, 'LC-002B', '99.99', 'letra-cobrar-under'));
            $this->fail('Se esperaba rechazar una letra que no cubre todo el saldo del vencimiento.');
        } catch (ValidationException $excepcion) {
            $this->assertArrayHasKey('importe', $excepcion->errors());
        }

        $servicio->registrar($empresa, $usuario, 'cobrar', $this->datos($cuota, 'LC-003', '100.00', 'letra-cobrar-first'));
        try {
            $servicio->registrar($empresa, $usuario, 'cobrar', $this->datos($cuota, 'LC-004', '30.00', 'letra-cobrar-second'));
            $this->fail('Se esperaba rechazar una segunda letra vigente para la cuota.');
        } catch (ValidationException $excepcion) {
            $this->assertArrayHasKey('cuota_id', $excepcion->errors());
        }

        $this->assertDatabaseCount('letras_por_cobrar', 1);
    }

    public function test_idempotencia_retorna_la_letra_existente_y_rechaza_reutilizar_la_clave_con_otros_datos(): void
    {
        [$empresa, $usuario] = $this->prepararEmpresa();
        $cuota = $this->crearCuota($empresa, 'pagar', '120.00');
        $servicio = app(LetrasCambioService::class);
        $datos = $this->datos($cuota, 'LP-002', '120.00', 'letra-idem-001');

        $primera = $servicio->registrar($empresa, $usuario, 'pagar', $datos);
        $repetida = $servicio->registrar($empresa, $usuario, 'pagar', $datos);

        $this->assertSame($primera->getKey(), $repetida->getKey());
        $this->assertDatabaseCount('letras_por_pagar', 1);

        $datos['importe'] = '121.00';
        $this->expectException(ConflictHttpException::class);
        $servicio->registrar($empresa, $usuario, 'pagar', $datos);
    }

    public function test_no_resuelve_ni_registra_una_cuota_perteneciente_a_otra_empresa(): void
    {
        [$empresaA, $usuarioA] = $this->prepararEmpresa();
        [$empresaB] = $this->prepararEmpresa();
        $cuotaAjena = $this->crearCuota($empresaB, 'cobrar', '100.00');

        $this->expectException(ModelNotFoundException::class);
        app(LetrasCambioService::class)->registrar(
            $empresaA,
            $usuarioA,
            'cobrar',
            $this->datos($cuotaAjena, 'LC-AJENA', '10.00', 'letra-cobrar-ajena'),
        );
    }

    public function test_transiciones_preservan_historial_y_no_modifican_la_obligacion_financiera(): void
    {
        [$empresa, $usuario] = $this->prepararEmpresa();
        $cuota = $this->crearCuota($empresa, 'cobrar', '100.00');
        $servicio = app(LetrasCambioService::class);
        $letra = $servicio->registrar($empresa, $usuario, 'cobrar', $this->datos($cuota, 'LC-005', '100.00', 'letra-cobrar-state'));

        $letra = $servicio->transicionar($empresa, $usuario, 'cobrar', $letra->getKey(), 'aceptada');
        $letra = $servicio->transicionar($empresa, $usuario, 'cobrar', $letra->getKey(), 'protestada', 'Falta de pago reportada.');
        $letra = $servicio->transicionar($empresa, $usuario, 'cobrar', $letra->getKey(), 'anulada', 'Anulación solicitada para la prueba.');

        $this->assertSame('anulada', $letra->estado);
        $this->assertCount(4, $letra->historial);
        $this->assertSame('protestada', $letra->historial[2]['evento']);
        $this->assertDatabaseHas('cuentas_por_cobrar_cuotas', [
            'id' => $cuota->id,
            'importe' => '100.00',
        ]);
        $this->assertDatabaseHas('letras_por_cobrar', [
            'id' => $letra->getKey(),
            'estado' => 'anulada',
            'motivo_ultimo_evento' => 'Anulación solicitada para la prueba.',
        ]);
    }

    /** @return array{Empresa, User} */
    private function prepararEmpresa(): array
    {
        $empresa = Empresa::create([
            'razon_social' => 'Empresa de letras '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'legado', 'activo' => true]);

        return [$empresa, $usuario];
    }

    private function crearCuota(Empresa $empresa, string $tipo, string $importe, string $tipoCambio = '1.0000000000'): object
    {
        $ahora = now();
        $tablaCuenta = $tipo === 'cobrar' ? 'cuentas_por_cobrar' : 'cuentas_por_pagar';
        $tablaCuota = $tipo === 'cobrar' ? 'cuentas_por_cobrar_cuotas' : 'cuenta_por_pagar_cuotas';
        $columnaCuenta = $tipo === 'cobrar' ? 'documento_financiero_venta_id' : 'factura_proveedor_id';
        $columnaTercero = $tipo === 'cobrar' ? 'tercero_id' : 'proveedor_id';
        $importeTotal = $tipo === 'cobrar' ? 'importe_total' : 'total';
        $importeTotalBase = $tipo === 'cobrar' ? 'importe_total_moneda_base' : 'total_moneda_base';
        $fecha = $tipo === 'cobrar' ? 'fecha_emision' : 'reconocida_at';
        $datosCuenta = [
            'empresa_id' => $empresa->getKey(),
            $columnaCuenta => 999999 + $this->documento,
            $columnaTercero => 999999 + $this->documento,
            'moneda' => 'PEN',
            'tipo_cambio' => $tipoCambio,
            $importeTotal => $importe,
            $importeTotalBase => (string) BigDecimal::of($importe)->multipliedBy($tipoCambio)->toScale(2),
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ];
        $datosCuenta[$fecha] = $tipo === 'cobrar' ? '2026-12-24' : $ahora;

        $cuentaId = null;
        DB::statement('PRAGMA defer_foreign_keys = ON');
        $cuentaId = DB::table($tablaCuenta)->insertGetId($datosCuenta);

        $datosCuota = [
            'empresa_id' => $empresa->getKey(),
            $tipo === 'cobrar' ? 'cuenta_por_cobrar_id' : 'cuenta_por_pagar_id' => $cuentaId,
            'numero' => 1,
            'fecha_vencimiento' => '2026-12-31',
            'porcentaje' => '100.0000',
            'importe' => $importe,
            'importe_moneda_base' => (string) BigDecimal::of($importe)->multipliedBy($tipoCambio)->toScale(2),
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ];
        $cuotaId = null;
        $cuotaId = DB::table($tablaCuota)->insertGetId($datosCuota);

        return (object) ['id' => $cuotaId];
    }

    /** @return array<string, mixed> */
    private function datos(object $cuota, string $numero, string $importe, string $idempotencia): array
    {
        return [
            'cuota_id' => $cuota->id,
            'numero' => $numero,
            'fecha_emision' => '2026-12-24',
            'fecha_vencimiento' => '2026-12-31',
            'importe' => $importe,
            'clave_idempotencia' => $idempotencia,
        ];
    }
}
