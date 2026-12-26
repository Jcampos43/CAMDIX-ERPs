<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\CuentaPorCobrar;
use App\Models\CuentaPorPagar;
use App\Models\Empresa;
use App\Models\MedioPago;
use App\Models\PedidoVenta;
use App\Models\Tercero;
use App\Models\User;
use App\Services\CompraService;
use App\Services\ProvisionarAdministradorInicialService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TesoreriaOperacionesApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 99000000000;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-07 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_una_clave_de_reversion_financiera_no_puede_reutilizarse_en_otro_documento(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('REV-KEY-FIN');
        [$cuentaA, $cuotaA] = $this->prepararCuentaPorCobrar($empresa, $token, 'REV-KEY-CXC-A', '10.00');
        [$cuentaB, $cuotaB] = $this->prepararCuentaPorCobrar($empresa, $token, 'REV-KEY-CXC-B', '10.00');
        [$caja, $medioCaja] = $this->prepararOrigen($empresa, 'REV-KEY-CXC');
        $sesion = $this->solicitudConToken($token)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '100.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');

        $cobroA = $this->solicitudConToken($token)->postJson('/api/cobros', $this->datosCobro(
            $cuentaA, $cuotaA, $caja, $sesion['id'], $medioCaja, '10.00', 'rev-key-cobro-a', '10.00'
        ))->assertCreated()->json('cobro.id');
        $cobroB = $this->solicitudConToken($token)->postJson('/api/cobros', $this->datosCobro(
            $cuentaB, $cuotaB, $caja, $sesion['id'], $medioCaja, '10.00', 'rev-key-cobro-b', '10.00'
        ))->assertCreated()->json('cobro.id');
        $datosReversionCobro = [
            'clave_idempotencia' => 'reversion-cobro-compartida', 'origen_tipo' => 'caja',
            'caja_id' => $caja->getKey(), 'sesion_caja_id' => $sesion['id'],
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'motivo' => 'Corrección solicitada.',
        ];
        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobroA.'/revertir', $datosReversionCobro)->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobroB.'/revertir', $datosReversionCobro)->assertConflict();
        $this->assertDatabaseCount('reversiones_cobros', 1);

        [$cuentaPagar, $cuotaPagar, $proveedor] = $this->prepararCuentaPorPagar($empresa, $usuario, $token, 'REV-KEY-CXP', '20.00');
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-REV-KEY', 'nombre' => 'Banco prueba', 'entidad_financiera' => 'Banco prueba',
            'moneda' => 'PEN', 'activo' => true,
        ]);
        $medioBanco = $empresa->mediosPago()->create([
            'codigo' => 'TRF-REV-KEY', 'nombre' => 'Transferencia', 'tipo' => 'transferencia', 'activo' => true,
        ]);
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-07',
            'tipo_cambio' => '1', 'importe' => '100.00', 'clave_idempotencia' => 'saldo-banco-rev-key',
            'descripcion' => 'Saldo para las pruebas de reversión.',
        ])->assertCreated();
        $pagoIds = [];
        foreach (['A', 'B'] as $sufijo) {
            $pagoIds[] = $this->solicitudConToken($token)->postJson('/api/pagos', [
                'proveedor_id' => $proveedor->getKey(), 'origen_tipo' => 'banco',
                'cuenta_bancaria_id' => $banco->getKey(), 'medio_pago_id' => $medioBanco->getKey(),
                'fecha' => '2026-12-07', 'moneda' => 'PEN', 'tipo_cambio' => '1', 'importe_total' => '5.00',
                'clave_idempotencia' => 'pago-rev-key-'.$sufijo,
                'aplicaciones' => [[
                    'cuenta_id' => $cuentaPagar->getKey(), 'cuota_id' => $cuotaPagar->getKey(),
                    'importe_operacion' => '5.00', 'importe_cuenta' => '5.00',
                ]],
            ])->assertCreated()->json('pago.id');
        }
        $datosReversionPago = [
            'clave_idempotencia' => 'reversion-pago-compartida', 'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-07',
            'tipo_cambio' => '1', 'motivo' => 'Corrección solicitada.',
        ];
        $this->solicitudConToken($token)->postJson('/api/pagos/'.$pagoIds[0].'/revertir', $datosReversionPago)->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/pagos/'.$pagoIds[1].'/revertir', $datosReversionPago)->assertConflict();
        $this->assertDatabaseCount('reversiones_pagos', 1);
    }

    public function test_una_clave_de_reversion_operativa_no_puede_reutilizarse_en_otro_origen(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('REV-KEY-OPS');
        [$cajaOrigen] = $this->prepararOrigen($empresa, 'REV-KEY-OPS-O');
        $cajaDestino = $empresa->cajas()->create([
            'codigo' => 'CAJ-REV-KEY-D', 'nombre' => 'Caja destino', 'moneda' => 'PEN', 'activo' => true,
        ]);
        $sesionOrigen = $this->solicitudConToken($token)->postJson('/api/cajas/'.$cajaOrigen->getKey().'/sesiones', [
            'importe_apertura' => '100.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $sesionDestino = $this->solicitudConToken($token)->postJson('/api/cajas/'.$cajaDestino->getKey().'/sesiones', [
            'importe_apertura' => '10.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');

        $movimientoIds = [];
        foreach (['A', 'B'] as $sufijo) {
            $movimientoIds[] = $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
                'origen_tipo' => 'caja', 'caja_id' => $cajaOrigen->getKey(), 'sesion_caja_id' => $sesionOrigen['id'],
                'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'importe' => '5.00',
                'clave_idempotencia' => 'ingreso-rev-key-'.$sufijo, 'descripcion' => 'Ingreso para prueba.',
            ])->assertCreated()->json('movimiento.id');
        }
        $datosReversionManual = [
            'origen_tipo' => 'caja', 'caja_id' => $cajaOrigen->getKey(), 'sesion_caja_id' => $sesionOrigen['id'],
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'clave_idempotencia' => 'reversion-manual-compartida',
            'motivo' => 'Corrección solicitada.',
        ];
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/'.$movimientoIds[0].'/revertir', $datosReversionManual)->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/'.$movimientoIds[1].'/revertir', $datosReversionManual)->assertConflict();
        $this->assertDatabaseCount('reversiones_movimientos_manuales', 1);

        $transferenciaIds = [];
        foreach (['A', 'B'] as $sufijo) {
            $transferenciaIds[] = $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias', [
                'origen_tipo' => 'caja', 'caja_origen_id' => $cajaOrigen->getKey(), 'sesion_caja_origen_id' => $sesionOrigen['id'],
                'destino_tipo' => 'caja', 'caja_destino_id' => $cajaDestino->getKey(), 'sesion_caja_destino_id' => $sesionDestino['id'],
                'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'importe' => '2.00',
                'clave_idempotencia' => 'transferencia-rev-key-'.$sufijo, 'descripcion' => 'Transferencia para prueba.',
            ])->assertCreated()->json('transferencia.id');
        }
        $datosReversionTransferencia = [
            'sesion_caja_origen_id' => $sesionDestino['id'], 'sesion_caja_destino_id' => $sesionOrigen['id'],
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'clave_idempotencia' => 'reversion-transfer-compartida',
            'motivo' => 'Corrección solicitada.',
        ];
        $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias/'.$transferenciaIds[0].'/revertir', $datosReversionTransferencia)->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias/'.$transferenciaIds[1].'/revertir', $datosReversionTransferencia)->assertConflict();
        $this->assertDatabaseCount('reversiones_transferencias_tesoreria', 1);
    }

    public function test_cobro_parcial_puede_aplicarse_a_vencimientos_y_conservar_un_anticipo(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('COBRO');
        [$cuenta, $cuota] = $this->prepararCuentaPorCobrar($empresa, $token, 'COBRO', '100.00');
        [$caja, $medio] = $this->prepararOrigen($empresa, 'COBRO');
        $sesion = $this->solicitudConToken($token)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '500.00',
            'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');

        $datos = $this->datosCobro($cuenta, $cuota, $caja, $sesion['id'], $medio, '120.00', 'cobro-inicial-0001', '80.00');
        $respuesta = $this->solicitudConToken($token)->postJson('/api/cobros', $datos)
            ->assertCreated()
            ->assertJsonPath('cobro.saldo_no_aplicado', '40.00')
            ->assertJsonPath('cobro.aplicaciones.0.importe_cuenta', '80.00');
        $cobroId = $respuesta->json('cobro.id');
        $this->solicitudConToken($token)->postJson('/api/cobros', $datos)
            ->assertOk()->assertJsonPath('cobro.id', $cobroId);

        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobroId.'/aplicaciones', [
            'clave_idempotencia' => 'cobro-aplica-0002',
            'aplicaciones' => [[
                'cuenta_id' => $cuenta->getKey(),
                'cuota_id' => $cuota->getKey(),
                'importe_operacion' => '20.00',
                'importe_cuenta' => '20.00',
            ]],
        ])->assertOk();
        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobroId.'/aplicaciones', [
            'clave_idempotencia' => 'cobro-aplica-0002',
            'aplicaciones' => [[
                'cuenta_id' => $cuenta->getKey(),
                'cuota_id' => $cuota->getKey(),
                'importe_operacion' => '20.00',
                'importe_cuenta' => '20.00',
            ]],
        ])->assertOk()->assertJsonCount(1, 'aplicaciones');

        $this->solicitudConToken($token)->getJson('/api/cuentas-por-cobrar/'.$cuenta->getKey())
            ->assertOk()
            ->assertJsonPath('cuenta_por_cobrar.saldo_pendiente', '0.00')
            ->assertJsonPath('cuenta_por_cobrar.cuotas.0.estado_saldo', 'pagada');
        $this->solicitudConToken($token)->getJson('/api/cobros/'.$cobroId)
            ->assertOk()
            ->assertJsonPath('cobro.saldo_no_aplicado', '20.00');
        $this->solicitudConToken($token)->getJson('/api/reportes/saldos-favor')
            ->assertOk()
            ->assertJsonPath('reporte.cantidad_operaciones', 1)
            ->assertJsonPath('reporte.por_tipo_y_moneda.0.importe_original', '120.00')
            ->assertJsonPath('reporte.por_tipo_y_moneda.0.importe_aplicado', '100.00')
            ->assertJsonPath('reporte.por_tipo_y_moneda.0.saldo_disponible', '20.00');
        $this->solicitudConToken($token)->getJson('/api/sesiones-caja?estado=abierta')
            ->assertOk()
            ->assertJsonPath('sesiones_caja.data.0.id', $sesion['id'])
            ->assertJsonPath('sesiones_caja.data.0.importe_esperado_cierre', null)
            ->assertJsonPath('sesiones_caja.data.0.importe_esperado_cierre_actual', '620.00');

        $tokenSoloCartera = $this->tokenConPermisos($empresa, 'lector cartera sin caja', ['cuentas_por_cobrar.ver']);
        $cobrosVisibles = $this->solicitudConToken($tokenSoloCartera)->getJson('/api/cobros')->assertOk();
        $cobroVisible = $cobrosVisibles->json('cobros.data.0');
        $this->assertArrayNotHasKey('caja_id', $cobroVisible);
        $this->assertArrayNotHasKey('sesion_caja_id', $cobroVisible);
        $this->assertArrayNotHasKey('caja', $cobroVisible);
        $this->assertArrayNotHasKey('sesion_caja', $cobroVisible);
        $this->solicitudConToken($tokenSoloCartera)->getJson('/api/cobros?origen_tipo=caja')->assertForbidden();
        $detalleCartera = $this->solicitudConToken($tokenSoloCartera)->getJson('/api/cobros/'.$cobroId)->assertOk()->json('cobro');
        $this->assertArrayNotHasKey('caja_id', $detalleCartera);
        $this->assertArrayNotHasKey('sesion_caja_id', $detalleCartera);
        $this->assertArrayNotHasKey('caja', $detalleCartera);
        $this->assertArrayNotHasKey('sesion_caja', $detalleCartera);
        $cuentaCartera = $this->solicitudConToken($tokenSoloCartera)
            ->getJson('/api/cuentas-por-cobrar/'.$cuenta->getKey())
            ->assertOk()
            ->json('cuenta_por_cobrar');
        $cobroEnCuenta = $cuentaCartera['cuotas'][0]['aplicaciones'][0]['cobro'];
        $this->assertArrayNotHasKey('caja_id', $cobroEnCuenta);
        $this->assertArrayNotHasKey('sesion_caja_id', $cobroEnCuenta);
        $this->assertArrayNotHasKey('cuenta_bancaria_id', $cobroEnCuenta);
        $cuentaCarteraLista = $this->solicitudConToken($tokenSoloCartera)
            ->getJson('/api/cuentas-por-cobrar')
            ->assertOk()
            ->json('cuentas_por_cobrar.data.0.cuotas.0.aplicaciones.0.cobro');
        $this->assertArrayNotHasKey('caja_id', $cuentaCarteraLista);

        $tokenCarteraYCaja = $this->tokenConPermisos($empresa, 'lector cartera caja', ['cuentas_por_cobrar.ver', 'caja.ver']);
        $this->solicitudConToken($tokenCarteraYCaja)->getJson('/api/cobros?origen_tipo=caja')->assertOk();
        $this->solicitudConToken($tokenCarteraYCaja)->getJson('/api/cobros/'.$cobroId)
            ->assertOk()
            ->assertJsonPath('cobro.caja.id', $caja->getKey())
            ->assertJsonPath('cobro.sesion_caja.id', $sesion['id']);
        $cobroVisibleEnCuenta = $this->solicitudConToken($tokenCarteraYCaja)
            ->getJson('/api/cuentas-por-cobrar/'.$cuenta->getKey())
            ->assertOk()
            ->json('cuenta_por_cobrar.cuotas.0.aplicaciones.0.cobro');
        $this->assertSame((int) $caja->getKey(), (int) $cobroVisibleEnCuenta['caja_id']);
        $this->solicitudConToken($token)->getJson('/api/movimientos-tesoreria?caja_id='.$caja->getKey())
            ->assertOk()->assertJsonCount(2, 'movimientos_tesoreria.data');

        $this->solicitudConToken($token)->postJson('/api/sesiones-caja/'.$sesion['id'].'/cerrar', [
            'importe_declarado_cierre' => '620.00',
            'tipo_cambio' => '1',
        ])->assertOk()
            ->assertJsonPath('sesion_caja.importe_esperado_cierre', '620.00')
            ->assertJsonPath('sesion_caja.diferencia_cierre', '0.00');

        $this->assertDatabaseCount('cobros', 1);
        $this->assertDatabaseCount('cobro_aplicaciones', 2);
        $this->assertDatabaseCount('movimientos_tesoreria', 2);
    }

    public function test_estimacion_actual_de_caja_usa_solo_movimientos_de_la_empresa_activa(): void
    {
        [$empresaA, , $tokenA] = $this->prepararAdministrador('ESTIMADO-A');
        [$cajaA] = $this->prepararOrigen($empresaA, 'ESTIMADO-A');
        $sesionA = $this->solicitudConToken($tokenA)->postJson('/api/cajas/'.$cajaA->getKey().'/sesiones', [
            'importe_apertura' => '100.00',
            'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');

        [$empresaB, , $tokenB] = $this->prepararAdministrador('ESTIMADO-B');
        [$cajaB] = $this->prepararOrigen($empresaB, 'ESTIMADO-B');
        $this->solicitudConToken($tokenB)->postJson('/api/cajas/'.$cajaB->getKey().'/sesiones', [
            'importe_apertura' => '999.00',
            'tipo_cambio' => '1',
        ])->assertCreated();

        $respuesta = $this->solicitudConToken($tokenA)->getJson('/api/sesiones-caja?estado=abierta')->assertOk();
        $this->assertCount(1, $respuesta->json('sesiones_caja.data'));
        $respuesta->assertJsonPath('sesiones_caja.data.0.id', $sesionA['id'])
            ->assertJsonPath('sesiones_caja.data.0.importe_esperado_cierre_actual', '100.00');
    }

    public function test_anticipo_a_proveedor_no_crea_cxp_y_se_aplica_idempotentemente_tras_confirmar_factura(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('ANTICIPO-PROVEEDOR');
        $proveedor = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => 'CXP-'.$this->documento++,
            'razon_social' => 'Proveedor ANTICIPO-PROVEEDOR',
            'es_proveedor' => true,
            'activo' => true,
        ]);
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-ANTICIPO-PROVEEDOR',
            'nombre' => 'Banco de anticipos',
            'entidad_financiera' => 'Banco de prueba',
            'moneda' => 'PEN',
            'activo' => true,
        ]);
        $medio = $empresa->mediosPago()->create([
            'codigo' => 'TRF-ANTICIPO-PROVEEDOR',
            'nombre' => 'Transferencia',
            'tipo' => 'transferencia',
            'activo' => true,
        ]);
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'fecha' => '2026-12-07',
            'tipo_cambio' => '1',
            'importe' => '150.00',
            'clave_idempotencia' => 'saldo-banco-anticipo-prov',
            'descripcion' => 'Fondos ficticios para anticipos de proveedor.',
        ])->assertCreated();

        $pago = $this->solicitudConToken($token)->postJson('/api/pagos', [
            'proveedor_id' => $proveedor->getKey(),
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'medio_pago_id' => $medio->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'PEN',
            'tipo_cambio' => '1',
            'importe_total' => '120.00',
            'clave_idempotencia' => 'anticipo-proveedor-inicial',
        ])->assertCreated()
            ->assertJsonPath('pago.proveedor_id', $proveedor->getKey())
            ->assertJsonPath('pago.saldo_no_aplicado', '120.00')
            ->assertJsonCount(0, 'pago.aplicaciones')
            ->json('pago');

        $this->assertDatabaseCount('cuentas_por_pagar', 0);
        $this->solicitudConToken($token)->getJson('/api/reportes/saldos-favor')
            ->assertOk()
            ->assertJsonPath('reporte.por_tipo_y_moneda.0.tipo_saldo', 'anticipo_proveedor')
            ->assertJsonPath('reporte.por_tipo_y_moneda.0.saldo_disponible', '120.00');

        [$cuenta, $cuota, $proveedor] = $this->prepararCuentaPorPagar(
            $empresa,
            $usuario,
            $token,
            'ANTICIPO-PROV-FACTURA',
            '100.00',
            $proveedor,
        );
        $datosAplicacion = [
            'clave_idempotencia' => 'anticipo-proveedor-aplica-001',
            'aplicaciones' => [[
                'cuenta_id' => $cuenta->getKey(),
                'cuota_id' => $cuota->getKey(),
                'importe_operacion' => '80.00',
                'importe_cuenta' => '80.00',
            ]],
        ];
        $this->solicitudConToken($token)->postJson('/api/pagos/'.$pago['id'].'/aplicaciones', $datosAplicacion)
            ->assertOk()->assertJsonCount(1, 'aplicaciones');
        $this->solicitudConToken($token)->postJson('/api/pagos/'.$pago['id'].'/aplicaciones', $datosAplicacion)
            ->assertOk()->assertJsonCount(1, 'aplicaciones');

        $this->assertDatabaseCount('pago_aplicaciones', 1);
        $this->solicitudConToken($token)->getJson('/api/pagos/'.$pago['id'])
            ->assertOk()->assertJsonPath('pago.saldo_no_aplicado', '40.00');
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-pagar/'.$cuenta->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_pagar.saldo_pendiente', '20.00');
    }

    public function test_cobros_y_pagos_revierten_toda_la_operacion_si_falla_una_aplicacion_posterior(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('ROLLBACK-LIQ');

        [$cuentaCobrar, $cuotaCobrar] = $this->prepararCuentaPorCobrar($empresa, $token, 'ROLLBACK-CXC-A', '10.00');
        $cliente = Tercero::query()->findOrFail($cuentaCobrar->tercero_id);
        [, $cuotaCobrarOtra] = $this->prepararCuentaPorCobrar($empresa, $token, 'ROLLBACK-CXC-B', '10.00', $cliente);
        [$caja, $medioCaja] = $this->prepararOrigen($empresa, 'ROLLBACK-CXC');
        $sesion = $this->solicitudConToken($token)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '100.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $movimientosAntesDelCobro = DB::table('movimientos_tesoreria')->where('empresa_id', $empresa->getKey())->count();
        $datosCobro = $this->datosCobro(
            $cuentaCobrar, $cuotaCobrar, $caja, (int) $sesion['id'], $medioCaja, '10.00', 'cobro-rollback-linea-01', '5.00'
        );
        $datosCobro['aplicaciones'][] = [
            'cuenta_id' => $cuentaCobrar->getKey(),
            'cuota_id' => $cuotaCobrarOtra->getKey(),
            'importe_operacion' => '5.00',
            'importe_cuenta' => '5.00',
        ];

        $this->solicitudConToken($token)->postJson('/api/cobros', $datosCobro)
            ->assertUnprocessable()->assertJsonValidationErrors(['aplicaciones.1']);
        $this->assertDatabaseCount('cobros', 0);
        $this->assertDatabaseCount('cobro_aplicaciones', 0);
        $this->assertSame($movimientosAntesDelCobro, DB::table('movimientos_tesoreria')->where('empresa_id', $empresa->getKey())->count());
        $this->assertDatabaseMissing('cobro_aplicaciones', ['cuota_id' => $cuotaCobrar->getKey()]);

        [$cuentaPagar, $cuotaPagar, $proveedor] = $this->prepararCuentaPorPagar($empresa, $usuario, $token, 'ROLLBACK-CXP-A', '10.00');
        [$cuentaPagarOtra, $cuotaPagarOtra] = $this->prepararCuentaPorPagar($empresa, $usuario, $token, 'ROLLBACK-CXP-B', '10.00', $proveedor);
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-ROLLBACK-LIQ', 'nombre' => 'Banco rollback liquidaciones',
            'entidad_financiera' => 'Banco de prueba', 'moneda' => 'PEN', 'activo' => true,
        ]);
        $medioBanco = $empresa->mediosPago()->create([
            'codigo' => 'TRF-ROLLBACK-LIQ', 'nombre' => 'Transferencia', 'tipo' => 'transferencia', 'activo' => true,
        ]);
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-07',
            'tipo_cambio' => '1', 'importe' => '100.00', 'clave_idempotencia' => 'ingreso-rollback-liq-01',
            'descripcion' => 'Saldo previo para probar rollback de pagos.',
        ])->assertCreated();
        $movimientosAntesDelPago = DB::table('movimientos_tesoreria')->where('empresa_id', $empresa->getKey())->count();
        $datosPago = [
            'proveedor_id' => $proveedor->getKey(), 'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(),
            'medio_pago_id' => $medioBanco->getKey(), 'fecha' => '2026-12-07', 'moneda' => 'PEN', 'tipo_cambio' => '1',
            'importe_total' => '10.00', 'clave_idempotencia' => 'pago-rollback-linea-01',
            'aplicaciones' => [
                ['cuenta_id' => $cuentaPagar->getKey(), 'cuota_id' => $cuotaPagar->getKey(), 'importe_operacion' => '5.00', 'importe_cuenta' => '5.00'],
                ['cuenta_id' => $cuentaPagar->getKey(), 'cuota_id' => $cuotaPagarOtra->getKey(), 'importe_operacion' => '5.00', 'importe_cuenta' => '5.00'],
            ],
        ];

        $this->solicitudConToken($token)->postJson('/api/pagos', $datosPago)
            ->assertUnprocessable()->assertJsonValidationErrors(['aplicaciones.1']);
        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('pago_aplicaciones', 0);
        $this->assertSame($movimientosAntesDelPago, DB::table('movimientos_tesoreria')->where('empresa_id', $empresa->getKey())->count());
        $this->assertDatabaseMissing('pago_aplicaciones', ['cuota_id' => $cuotaPagar->getKey()]);
    }

    public function test_pago_a_proveedor_se_revierte_con_movimiento_compensatorio_y_reabre_saldo(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('PAGO');
        [$cuenta, $cuota, $proveedor] = $this->prepararCuentaPorPagar($empresa, $usuario, $token, 'PAGO', '60.00');
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-PAGO',
            'nombre' => 'Cuenta de pagos',
            'entidad_financiera' => 'Banco de prueba',
            'moneda' => 'PEN',
            'activo' => true,
        ]);
        $medio = $empresa->mediosPago()->create(['codigo' => 'TRF-PAGO', 'nombre' => 'Transferencia', 'tipo' => 'transferencia', 'activo' => true]);

        $datosPago = [
            'proveedor_id' => $proveedor->getKey(),
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'medio_pago_id' => $medio->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'PEN',
            'tipo_cambio' => '1',
            'importe_total' => '60.00',
            'clave_idempotencia' => 'pago-proveedor-0001',
            'aplicaciones' => [[
                'cuenta_id' => $cuenta->getKey(),
                'cuota_id' => $cuota->getKey(),
                'importe_operacion' => '60.00',
                'importe_cuenta' => '60.00',
            ]],
        ];
        $this->solicitudConToken($token)->postJson('/api/pagos', [
            ...$datosPago,
            'clave_idempotencia' => 'pago-sin-saldo-banco-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['importe_total']);
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-07',
            'tipo_cambio' => '1', 'importe' => '100.00', 'clave_idempotencia' => 'saldo-inicial-banco-pago-01',
            'descripcion' => 'Saldo inicial para pagos de prueba',
        ])->assertCreated();
        $pago = $this->solicitudConToken($token)->postJson('/api/pagos', $datosPago)
            ->assertCreated()->assertJsonPath('pago.saldo_no_aplicado', '0.00');
        $pagoId = $pago->json('pago.id');

        $this->solicitudConToken($token)->getJson('/api/cuentas-por-pagar/'.$cuenta->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_pagar.saldo_pendiente', '0.00');
        $this->solicitudConToken($token)->postJson('/api/pagos/'.$pagoId.'/revertir', [
            'clave_idempotencia' => 'reversion-pago-0001',
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'fecha' => '2026-12-07',
            'tipo_cambio' => '1',
            'motivo' => 'El proveedor devolvió el pago.',
        ])->assertCreated()
            ->assertJsonPath('reversion.importe', '60.00')
            ->assertJsonPath('reversion.diferencia_cambio', '0.00');
        $datosReversion = [
            'clave_idempotencia' => 'reversion-pago-0001',
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'fecha' => '2026-12-07',
            'tipo_cambio' => '1',
            'motivo' => 'El proveedor devolvió el pago.',
        ];
        $this->solicitudConToken($token)->postJson('/api/pagos/'.$pagoId.'/revertir', $datosReversion)->assertOk();

        $this->solicitudConToken($token)->getJson('/api/cuentas-por-pagar/'.$cuenta->getKey())
            ->assertOk()
            ->assertJsonPath('cuenta_por_pagar.saldo_pendiente', '60.00')
            ->assertJsonPath('cuenta_por_pagar.cuotas.0.estado_saldo', 'pendiente');
        $this->solicitudConToken($token)->getJson('/api/reportes/antiguedad-saldos?tipo=pagar&fecha_corte=2026-12-08')
            ->assertOk()->assertJsonPath('reporte.totales_por_moneda.PEN.1_30_dias', '60.00');

        $tokenSoloCxp = $this->tokenConPermisos($empresa, 'lector cxp sin bancos', ['cuentas_por_pagar.ver']);
        $pagosVisibles = $this->solicitudConToken($tokenSoloCxp)->getJson('/api/pagos')->assertOk();
        $pagoVisible = $pagosVisibles->json('pagos.data.0');
        $this->assertArrayNotHasKey('cuenta_bancaria_id', $pagoVisible);
        $this->assertArrayNotHasKey('cuenta_bancaria', $pagoVisible);
        $this->solicitudConToken($tokenSoloCxp)->getJson('/api/pagos?origen_tipo=banco')->assertForbidden();
        $detalleCxp = $this->solicitudConToken($tokenSoloCxp)->getJson('/api/pagos/'.$pagoId)->assertOk()->json('pago');
        $this->assertArrayNotHasKey('cuenta_bancaria_id', $detalleCxp);
        $this->assertArrayNotHasKey('cuenta_bancaria', $detalleCxp);
        $this->assertArrayNotHasKey('cuenta_bancaria_id', $detalleCxp['reversion']);
        $this->assertArrayNotHasKey('sesion_caja_id', $detalleCxp['reversion']);
        $this->assertArrayNotHasKey('cuenta_bancaria_id', $detalleCxp['movimientos'][0]);
        $cuentaCxp = $this->solicitudConToken($tokenSoloCxp)
            ->getJson('/api/cuentas-por-pagar/'.$cuenta->getKey())
            ->assertOk()
            ->json('cuenta_por_pagar');
        $pagoEnCuenta = $cuentaCxp['cuotas'][0]['aplicaciones'][0]['pago'];
        $this->assertArrayNotHasKey('cuenta_bancaria_id', $pagoEnCuenta);
        $this->assertArrayNotHasKey('cuenta_bancaria_id', $pagoEnCuenta['reversion']);
        $cuentaCxpLista = $this->solicitudConToken($tokenSoloCxp)
            ->getJson('/api/cuentas-por-pagar')
            ->assertOk()
            ->json('cuentas_por_pagar.data.0.cuotas.0.aplicaciones.0.pago');
        $this->assertArrayNotHasKey('cuenta_bancaria_id', $cuentaCxpLista);

        $tokenCxpYBancos = $this->tokenConPermisos($empresa, 'lector cxp bancos', ['cuentas_por_pagar.ver', 'bancos.ver']);
        $this->solicitudConToken($tokenCxpYBancos)->getJson('/api/pagos?origen_tipo=banco')->assertOk();
        $this->solicitudConToken($tokenCxpYBancos)->getJson('/api/pagos/'.$pagoId)
            ->assertOk()
            ->assertJsonPath('pago.cuenta_bancaria.id', $banco->getKey());
        $tokenSoloBanco = $this->tokenConPermisos($empresa, 'lector banco sin cartera', ['bancos.ver']);
        $movimientoPagoSinPermisoDeCartera = $this->solicitudConToken($tokenSoloBanco)
            ->getJson('/api/movimientos-tesoreria?cuenta_bancaria_id='.$banco->getKey().'&tipo=pago')
            ->assertOk()
            ->assertJsonMissingPath('movimientos_tesoreria.data.0.pago')
            ->assertJsonMissingPath('movimientos_tesoreria.data.0.pago_id')
            ->assertJsonMissingPath('movimientos_tesoreria.data.0.reversion_pago_id');
        $this->assertSame(1, $movimientoPagoSinPermisoDeCartera->json('movimientos_tesoreria.total'));
        $this->solicitudConToken($tokenCxpYBancos)
            ->getJson('/api/movimientos-tesoreria?cuenta_bancaria_id='.$banco->getKey().'&tipo=pago')
            ->assertOk()
            ->assertJsonPath('movimientos_tesoreria.data.0.pago.proveedor.razon_social', 'Proveedor PAGO');
        $pagoVisibleEnCuenta = $this->solicitudConToken($tokenCxpYBancos)
            ->getJson('/api/cuentas-por-pagar/'.$cuenta->getKey())
            ->assertOk()
            ->json('cuenta_por_pagar.cuotas.0.aplicaciones.0.pago');
        $this->assertSame((int) $banco->getKey(), (int) $pagoVisibleEnCuenta['cuenta_bancaria_id']);
        $movimientos = $this->solicitudConToken($token)->getJson('/api/movimientos-tesoreria?cuenta_bancaria_id='.$banco->getKey())
            ->assertOk()->assertJsonCount(3, 'movimientos_tesoreria.data');
        $this->assertSame(['ingreso', 'egreso', 'ingreso'], array_column($movimientos->json('movimientos_tesoreria.data'), 'sentido'));
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseCount('reversiones_pagos', 1);
        $this->assertDatabaseCount('movimientos_tesoreria', 3);
    }

    public function test_respuestas_de_alta_y_reversion_ocultan_el_origen_a_roles_solo_escritura(): void
    {
        [$empresa, $usuarioAdministrador, $tokenAdministrador] = $this->prepararAdministrador('ORIGEN-ESCRITURA');
        [$cuentaCobrar, $cuotaCobrar] = $this->prepararCuentaPorCobrar($empresa, $tokenAdministrador, 'ORIGEN-ESCRITURA', '100.00');
        [$caja, $medioEfectivo] = $this->prepararOrigen($empresa, 'ORIGEN-ESCRITURA');
        $sesion = $this->solicitudConToken($tokenAdministrador)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '50.00',
            'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');

        $tokenRegistrarCobros = $this->tokenConPermisos($empresa, 'registrador sin lectura de caja', [
            'cuentas_por_cobrar.registrar_cobros', 'caja.registrar_ingresos',
        ]);
        $cobro = $this->solicitudConToken($tokenRegistrarCobros)->postJson('/api/cobros', $this->datosCobro(
            $cuentaCobrar, $cuotaCobrar, $caja, $sesion['id'], $medioEfectivo, '10.00', 'cobro-origen-oculto-01', '10.00'
        ))->assertCreated()->json('cobro');
        $this->assertArrayNotHasKey('caja_id', $cobro);
        $this->assertArrayNotHasKey('sesion_caja_id', $cobro);
        $this->assertArrayNotHasKey('caja', $cobro);
        $this->assertArrayNotHasKey('sesion_caja', $cobro);

        [$cuentaPagar, $cuotaPagar, $proveedor] = $this->prepararCuentaPorPagar(
            $empresa, $usuarioAdministrador, $tokenAdministrador, 'ORIGEN-ESCRITURA', '100.00'
        );
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-ORIGEN-ESCRITURA',
            'nombre' => 'Banco privado',
            'entidad_financiera' => 'Banco de prueba',
            'moneda' => 'PEN',
            'activo' => true,
        ]);
        $medioTransferencia = $empresa->mediosPago()->create([
            'codigo' => 'TRF-ORIGEN-ESCRITURA', 'nombre' => 'Transferencia', 'tipo' => 'transferencia', 'activo' => true,
        ]);
        $this->solicitudConToken($tokenAdministrador)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'fecha' => '2026-12-07',
            'tipo_cambio' => '1',
            'importe' => '50.00',
            'clave_idempotencia' => 'saldo-origen-oculto-01',
            'descripcion' => 'Fondo para la prueba de permisos.',
        ])->assertCreated();

        $tokenRegistrarPagos = $this->tokenConPermisos($empresa, 'registrador sin lectura de banco', [
            'cuentas_por_pagar.registrar_pagos', 'bancos.registrar_movimientos',
        ]);
        $pago = $this->solicitudConToken($tokenRegistrarPagos)->postJson('/api/pagos', [
            'proveedor_id' => $proveedor->getKey(),
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'medio_pago_id' => $medioTransferencia->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'PEN',
            'tipo_cambio' => '1',
            'importe_total' => '10.00',
            'clave_idempotencia' => 'pago-origen-oculto-01',
            'aplicaciones' => [[
                'cuenta_id' => $cuentaPagar->getKey(),
                'cuota_id' => $cuotaPagar->getKey(),
                'importe_operacion' => '10.00',
                'importe_cuenta' => '10.00',
            ]],
        ])->assertCreated()->json('pago');
        $this->assertArrayNotHasKey('cuenta_bancaria_id', $pago);
        $this->assertArrayNotHasKey('cuenta_bancaria', $pago);

        $reversion = $this->solicitudConToken($tokenRegistrarPagos)->postJson('/api/pagos/'.$pago['id'].'/revertir', [
            'clave_idempotencia' => 'reversion-origen-oculto-01',
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'fecha' => '2026-12-07',
            'tipo_cambio' => '1',
            'motivo' => 'Reversión para probar permisos.',
        ])->assertCreated()->json('reversion');
        $this->assertArrayNotHasKey('cuenta_bancaria_id', $reversion);
        $this->assertIsArray($reversion['movimiento']);
        $this->assertArrayNotHasKey('cuenta_bancaria_id', $reversion['movimiento']);
    }

    public function test_empresa_no_puede_aplicar_cobros_a_cuentas_ajenas_y_no_se_permite_saldo_negativo(): void
    {
        [$empresaA, $usuarioA, $tokenA] = $this->prepararAdministrador('AISLAR-A');
        [$empresaB, , $tokenB] = $this->prepararAdministrador('AISLAR-B');
        [$cuentaA] = $this->prepararCuentaPorCobrar($empresaA, $tokenA, 'AISLAR-A', '25.00');
        [$cuentaB, $cuotaB] = $this->prepararCuentaPorCobrar($empresaB, $tokenB, 'AISLAR-B', '25.00');
        [, $cuotaPagarA, $proveedorA] = $this->prepararCuentaPorPagar($empresaA, $usuarioA, $tokenA, 'AISLAR-A', '25.00');
        [$cajaA, $medioA] = $this->prepararOrigen($empresaA, 'AISLAR-A');
        $sesionA = $this->solicitudConToken($tokenA)->postJson('/api/cajas/'.$cajaA->getKey().'/sesiones', [
            'importe_apertura' => '10.00',
            'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $cuentaPagarA = CuentaPorPagar::query()->where('empresa_id', $empresaA->getKey())->latest('id')->firstOrFail();
        $this->solicitudConToken($tokenA)->postJson('/api/pagos', [
            'proveedor_id' => $proveedorA->getKey(), 'origen_tipo' => 'caja', 'caja_id' => $cajaA->getKey(),
            'sesion_caja_id' => $sesionA['id'], 'medio_pago_id' => $medioA->getKey(), 'fecha' => '2026-12-07',
            'moneda' => 'PEN', 'tipo_cambio' => '1', 'importe_total' => '11.00', 'clave_idempotencia' => 'pago-saldo-neg-01',
            'aplicaciones' => [['cuenta_id' => $cuentaPagarA->getKey(), 'cuota_id' => $cuotaPagarA->getKey(), 'importe_operacion' => '11.00', 'importe_cuenta' => '11.00']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['importe_total']);
        $solicitud = [
            'cliente_id' => $cuentaA->tercero_id,
            'origen_tipo' => 'caja',
            'caja_id' => $cajaA->getKey(),
            'sesion_caja_id' => $sesionA['id'],
            'medio_pago_id' => $medioA->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'PEN',
            'tipo_cambio' => '1',
            'importe_total' => '10.00',
            'clave_idempotencia' => 'cobro-ajeno-0001',
        ];
        $solicitud['aplicaciones'] = [[
            'cuenta_id' => $cuentaB->getKey(),
            'cuota_id' => $cuotaB->getKey(),
            'importe_operacion' => '10.00',
            'importe_cuenta' => '10.00',
        ]];
        $this->solicitudConToken($tokenA)->postJson('/api/cobros', $solicitud)
            ->assertUnprocessable()->assertJsonValidationErrors(['aplicaciones']);
        $this->assertDatabaseCount('cobros', 0);
        $this->assertDatabaseCount('cobro_aplicaciones', 0);
        $this->assertSame((int) $empresaB->getKey(), (int) CuentaPorCobrar::query()->findOrFail($cuentaB->getKey())->empresa_id);
    }

    public function test_cobro_puede_aplicarse_a_varios_documentos_y_registra_diferencia_de_cambio(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('MULTICXC');
        [$cuentaA, $cuotaA] = $this->prepararCuentaPorCobrar($empresa, $token, 'MULTICXC-A', '100.00');
        [$cuentaB, $cuotaB] = $this->prepararCuentaPorCobrar($empresa, $token, 'MULTICXC-B', '100.00', $cuentaA->cliente);
        $bancoUsd = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-USD-MULTI', 'nombre' => 'Banco USD', 'entidad_financiera' => 'Banco de prueba', 'moneda' => 'USD', 'activo' => true,
        ]);
        $medio = $empresa->mediosPago()->create(['codigo' => 'TRF-USD-MULTI', 'nombre' => 'Transferencia USD', 'tipo' => 'transferencia', 'activo' => true]);

        $cobro = $this->solicitudConToken($token)->postJson('/api/cobros', [
            'cliente_id' => $cuentaA->tercero_id,
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $bancoUsd->getKey(),
            'medio_pago_id' => $medio->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'USD',
            'tipo_cambio' => '3.9',
            'importe_total' => '20.00',
            'clave_idempotencia' => 'multi-doc-usd-0001',
            'aplicaciones' => [
                ['cuenta_id' => $cuentaA->getKey(), 'cuota_id' => $cuotaA->getKey(), 'importe_operacion' => '10.00', 'importe_cuenta' => '38.00'],
                ['cuenta_id' => $cuentaB->getKey(), 'cuota_id' => $cuotaB->getKey(), 'importe_operacion' => '10.00', 'importe_cuenta' => '39.00'],
            ],
        ])->assertCreated();

        $this->assertSame('1.00', $cobro->json('cobro.aplicaciones.0.diferencia_cambio'));
        $this->assertSame('0.00', $cobro->json('cobro.aplicaciones.1.diferencia_cambio'));
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-cobrar/'.$cuentaA->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_cobrar.saldo_pendiente', '62.00');
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-cobrar/'.$cuentaB->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_cobrar.saldo_pendiente', '61.00');
    }

    public function test_pago_puede_aplicarse_a_varios_documentos_del_mismo_proveedor(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('MULTICXP');
        [$cuentaA, $cuotaA, $proveedor] = $this->prepararCuentaPorPagar($empresa, $usuario, $token, 'MULTICXP-A', '100.00');
        [$cuentaB, $cuotaB] = $this->prepararCuentaPorPagar($empresa, $usuario, $token, 'MULTICXP-B', '100.00', $proveedor);
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-MULTICXP', 'nombre' => 'Banco de pagos múltiples', 'entidad_financiera' => 'Banco de prueba', 'moneda' => 'PEN', 'activo' => true,
        ]);
        $medio = $empresa->mediosPago()->create([
            'codigo' => 'TRF-MULTICXP', 'nombre' => 'Transferencia', 'tipo' => 'transferencia', 'activo' => true,
        ]);
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-07',
            'tipo_cambio' => '1', 'importe' => '100.00', 'clave_idempotencia' => 'ingreso-pago-multi-01',
            'descripcion' => 'Saldo inicial para probar pago a varias facturas.',
        ])->assertCreated();

        $pago = $this->solicitudConToken($token)->postJson('/api/pagos', [
            'proveedor_id' => $proveedor->getKey(),
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'medio_pago_id' => $medio->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'PEN',
            'tipo_cambio' => '1',
            'importe_total' => '60.00',
            'clave_idempotencia' => 'pago-multi-doc-01',
            'aplicaciones' => [
                ['cuenta_id' => $cuentaA->getKey(), 'cuota_id' => $cuotaA->getKey(), 'importe_operacion' => '30.00', 'importe_cuenta' => '30.00'],
                ['cuenta_id' => $cuentaB->getKey(), 'cuota_id' => $cuotaB->getKey(), 'importe_operacion' => '30.00', 'importe_cuenta' => '30.00'],
            ],
        ])->assertCreated()
            ->assertJsonPath('pago.saldo_no_aplicado', '0.00')
            ->assertJsonCount(2, 'pago.aplicaciones')
            ->json('pago');

        $this->assertDatabaseCount('pago_aplicaciones', 2);
        $this->assertSame('30.00', $pago['aplicaciones'][0]['importe_operacion']);
        $this->assertSame('30.00', $pago['aplicaciones'][1]['importe_operacion']);
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-pagar/'.$cuentaA->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_pagar.saldo_pendiente', '70.00');
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-pagar/'.$cuentaB->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_pagar.saldo_pendiente', '70.00');
        $this->solicitudConToken($token)->getJson('/api/reportes/antiguedad-saldos?tipo=pagar&fecha_corte=2026-12-08')
            ->assertOk()->assertJsonPath('reporte.totales_por_moneda.PEN.total', '140.00');
    }

    public function test_pago_a_factura_usd_registra_diferencia_de_cambio_realizada(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('PAGO-FX-CXP');
        [$cuenta, $cuota, $proveedor] = $this->prepararCuentaPorPagar(
            $empresa,
            $usuario,
            $token,
            'PAGO-FX-CXP',
            '100.00',
            null,
            ['moneda' => 'USD', 'tipo_cambio' => '3.75', 'importe' => '10.00'],
        );
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-PAGO-FX-CXP',
            'nombre' => 'Banco USD para pagos',
            'entidad_financiera' => 'Banco de prueba',
            'moneda' => 'USD',
            'activo' => true,
        ]);
        $medio = $empresa->mediosPago()->create([
            'codigo' => 'TRF-PAGO-FX-CXP',
            'nombre' => 'Transferencia USD',
            'tipo' => 'transferencia',
            'activo' => true,
        ]);

        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'USD',
            'tipo_cambio' => '3.80',
            'importe' => '100.00',
            'clave_idempotencia' => 'ingreso-pago-fx-cxp-01',
            'descripcion' => 'Fondos para probar pago de factura en USD.',
        ])->assertCreated();

        $pago = $this->solicitudConToken($token)->postJson('/api/pagos', [
            'proveedor_id' => $proveedor->getKey(),
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'medio_pago_id' => $medio->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'USD',
            'tipo_cambio' => '3.90',
            'importe_total' => '10.00',
            'clave_idempotencia' => 'pago-fx-cxp-0001',
            'aplicaciones' => [[
                'cuenta_id' => $cuenta->getKey(),
                'cuota_id' => $cuota->getKey(),
                'importe_operacion' => '10.00',
                'importe_cuenta' => '10.00',
            ]],
        ])->assertCreated()
            ->assertJsonPath('pago.importe_total_moneda_base', '39.00')
            ->assertJsonPath('pago.aplicaciones.0.importe_moneda_base', '37.50')
            ->assertJsonPath('pago.aplicaciones.0.diferencia_cambio', '1.50')
            ->json('pago');

        $this->assertDatabaseHas('pagos', [
            'id' => $pago['id'],
            'moneda' => 'USD',
            'tipo_cambio' => '3.9000000000',
            'importe_total_moneda_base' => '39.00',
        ]);
        $this->assertDatabaseHas('pago_aplicaciones', [
            'pago_id' => $pago['id'],
            'cuenta_por_pagar_id' => $cuenta->getKey(),
            'cuenta_por_pagar_cuota_id' => $cuota->getKey(),
            'importe_moneda_base' => '37.50',
            'diferencia_cambio' => '1.50',
        ]);
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-pagar/'.$cuenta->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_pagar.saldo_pendiente', '0.00');
        $totalesPorMoneda = $this->solicitudConToken($token)
            ->getJson('/api/reportes/antiguedad-saldos?tipo=pagar&fecha_corte=2026-12-08')
            ->assertOk()
            ->json('reporte.totales_por_moneda');
        $this->assertArrayNotHasKey('USD', $totalesPorMoneda);
    }

    public function test_pago_en_pen_puede_cancelar_una_cuenta_por_pagar_en_usd(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('PAGO-PEN-CXP-USD');
        [$cuenta, $cuota, $proveedor] = $this->prepararCuentaPorPagar(
            $empresa,
            $usuario,
            $token,
            'PAGO-PEN-CXP-USD',
            '100.00',
            null,
            ['moneda' => 'USD', 'tipo_cambio' => '3.75', 'importe' => '10.00'],
        );
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-PAGO-PEN-CXP-USD',
            'nombre' => 'Banco PEN para CxP en dólares',
            'entidad_financiera' => 'Banco de prueba',
            'moneda' => 'PEN',
            'activo' => true,
        ]);
        $medio = $empresa->mediosPago()->create([
            'codigo' => 'TRF-PAGO-PEN-CXP-USD',
            'nombre' => 'Transferencia PEN',
            'tipo' => 'transferencia',
            'activo' => true,
        ]);

        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'PEN',
            'tipo_cambio' => '1',
            'importe' => '50.00',
            'clave_idempotencia' => 'ingreso-pago-pen-cxp-usd-01',
            'descripcion' => 'Fondos para pagar una factura CxP en dólares.',
        ])->assertCreated();

        $pago = $this->solicitudConToken($token)->postJson('/api/pagos', [
            'proveedor_id' => $proveedor->getKey(),
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'medio_pago_id' => $medio->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'PEN',
            'tipo_cambio' => '1',
            'importe_total' => '40.00',
            'clave_idempotencia' => 'pago-pen-cxp-usd-0001',
            'aplicaciones' => [[
                'cuenta_id' => $cuenta->getKey(),
                'cuota_id' => $cuota->getKey(),
                'importe_operacion' => '40.00',
                'importe_cuenta' => '10.00',
            ]],
        ])->assertCreated()
            ->assertJsonPath('pago.importe_total_moneda_base', '40.00')
            ->assertJsonPath('pago.aplicaciones.0.importe_operacion', '40.00')
            ->assertJsonPath('pago.aplicaciones.0.importe_cuenta', '10.00')
            ->assertJsonPath('pago.aplicaciones.0.importe_moneda_base', '37.50')
            ->assertJsonPath('pago.aplicaciones.0.diferencia_cambio', '2.50')
            ->json('pago');

        $this->assertDatabaseHas('pagos', [
            'id' => $pago['id'],
            'moneda' => 'PEN',
            'importe_total' => '40.00',
            'importe_total_moneda_base' => '40.00',
        ]);
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-pagar/'.$cuenta->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_pagar.saldo_pendiente', '0.00');
    }

    public function test_reversion_de_pago_usd_conserva_diferencias_y_reabre_la_deuda(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('REVERSION-PAGO-FX');
        [$cuenta, $cuota, $proveedor] = $this->prepararCuentaPorPagar(
            $empresa,
            $usuario,
            $token,
            'REVERSION-PAGO-FX',
            '100.00',
            null,
            ['moneda' => 'USD', 'tipo_cambio' => '3.75', 'importe' => '10.00'],
        );
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-REVERSION-PAGO-FX',
            'nombre' => 'Banco USD para reversión',
            'entidad_financiera' => 'Banco de prueba',
            'moneda' => 'USD',
            'activo' => true,
        ]);
        $medio = $empresa->mediosPago()->create([
            'codigo' => 'TRF-REVERSION-PAGO-FX',
            'nombre' => 'Transferencia USD',
            'tipo' => 'transferencia',
            'activo' => true,
        ]);
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'USD',
            'tipo_cambio' => '3.80',
            'importe' => '100.00',
            'clave_idempotencia' => 'ingreso-reversion-pago-fx-01',
            'descripcion' => 'Fondos para probar reversión de pago USD.',
        ])->assertCreated();
        $pago = $this->solicitudConToken($token)->postJson('/api/pagos', [
            'proveedor_id' => $proveedor->getKey(),
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'medio_pago_id' => $medio->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'USD',
            'tipo_cambio' => '3.90',
            'importe_total' => '10.00',
            'clave_idempotencia' => 'pago-reversion-fx-0001',
            'aplicaciones' => [[
                'cuenta_id' => $cuenta->getKey(),
                'cuota_id' => $cuota->getKey(),
                'importe_operacion' => '10.00',
                'importe_cuenta' => '10.00',
            ]],
        ])->assertCreated()->json('pago');
        $datosReversion = [
            'clave_idempotencia' => 'reversion-pago-fx-0001',
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'fecha' => '2026-12-08',
            'tipo_cambio' => '3.95',
            'motivo' => 'Revertir pago registrado con diferencia de cambio.',
        ];

        $reversion = $this->solicitudConToken($token)
            ->postJson('/api/pagos/'.$pago['id'].'/revertir', $datosReversion)
            ->assertCreated()
            ->assertJsonPath('reversion.importe', '10.00')
            ->assertJsonPath('reversion.importe_moneda_base', '39.50')
            ->assertJsonPath('reversion.diferencia_cambio', '-0.50')
            ->json('reversion');
        $this->solicitudConToken($token)
            ->postJson('/api/pagos/'.$pago['id'].'/revertir', $datosReversion)
            ->assertOk()
            ->assertJsonPath('reversion.id', $reversion['id']);

        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseCount('reversiones_pagos', 1);
        $this->assertDatabaseCount('movimientos_tesoreria', 3);
        $this->assertDatabaseHas('reversiones_pagos', [
            'id' => $reversion['id'],
            'pago_id' => $pago['id'],
            'tipo_cambio' => '3.9500000000',
            'diferencia_cambio' => '-0.50',
        ]);
        $this->assertDatabaseHas('movimientos_tesoreria', [
            'reversion_pago_id' => $reversion['id'],
            'moneda' => 'USD',
            'tipo_cambio' => '3.9500000000',
            'importe_moneda_base' => '39.50',
        ]);
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-pagar/'.$cuenta->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_pagar.saldo_pendiente', '10.00');
        $this->solicitudConToken($token)->getJson('/api/reportes/antiguedad-saldos?tipo=pagar&fecha_corte=2026-12-08')
            ->assertOk()->assertJsonPath('reporte.totales_por_moneda.USD.total', '10.00');
    }

    public function test_pago_rechaza_cuentas_por_pagar_de_otra_empresa_y_revierte_toda_la_operacion(): void
    {
        [$empresaA, $usuarioA, $tokenA] = $this->prepararAdministrador('PAGO-AISLADO-A');
        [$empresaB, $usuarioB, $tokenB] = $this->prepararAdministrador('PAGO-AISLADO-B');
        [$cuentaA, $cuotaA, $proveedorA] = $this->prepararCuentaPorPagar(
            $empresaA,
            $usuarioA,
            $tokenA,
            'PAGO-AISLADO-A',
            '25.00'
        );
        [$cuentaB, $cuotaB] = $this->prepararCuentaPorPagar(
            $empresaB,
            $usuarioB,
            $tokenB,
            'PAGO-AISLADO-B',
            '25.00'
        );
        [$cajaA, $medioA] = $this->prepararOrigen($empresaA, 'PAGO-AISLADO-A');
        $sesionA = $this->solicitudConToken($tokenA)->postJson('/api/cajas/'.$cajaA->getKey().'/sesiones', [
            'importe_apertura' => '100.00',
            'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $movimientosAntes = DB::table('movimientos_tesoreria')->count();

        $this->solicitudConToken($tokenA)->postJson('/api/pagos', [
            'proveedor_id' => $proveedorA->getKey(),
            'origen_tipo' => 'caja',
            'caja_id' => $cajaA->getKey(),
            'sesion_caja_id' => $sesionA['id'],
            'medio_pago_id' => $medioA->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'PEN',
            'tipo_cambio' => '1',
            'importe_total' => '10.00',
            'clave_idempotencia' => 'pago-cuenta-ajena-0001',
            'aplicaciones' => [[
                'cuenta_id' => $cuentaB->getKey(),
                'cuota_id' => $cuotaB->getKey(),
                'importe_operacion' => '10.00',
                'importe_cuenta' => '10.00',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['aplicaciones']);

        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('pago_aplicaciones', 0);
        $this->assertSame($movimientosAntes, DB::table('movimientos_tesoreria')->count());
        $this->assertSame((int) $empresaA->getKey(), (int) $cuentaA->fresh()->empresa_id);
        $this->assertSame((int) $empresaB->getKey(), (int) $cuentaB->fresh()->empresa_id);
        $this->solicitudConToken($tokenB)->getJson('/api/cuentas-por-pagar/'.$cuentaB->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_pagar.saldo_pendiente', '25.00');
    }

    public function test_clave_de_aplicacion_no_se_puede_reutilizar_en_otro_cobro(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('IDEMP-CXC');
        [$cuenta, $cuota] = $this->prepararCuentaPorCobrar($empresa, $token, 'IDEMP-CXC', '100.00');
        [$caja, $medio] = $this->prepararOrigen($empresa, 'IDEMP-CXC');
        $sesion = $this->solicitudConToken($token)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '100.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $aplicaciones = [[
            'cuenta_id' => $cuenta->getKey(), 'cuota_id' => $cuota->getKey(),
            'importe_operacion' => '10.00', 'importe_cuenta' => '10.00',
        ]];

        $primero = $this->solicitudConToken($token)->postJson('/api/cobros', $this->datosCobro(
            $cuenta, $cuota, $caja, $sesion['id'], $medio, '10.00', 'cobro-idemp-primero', '10.00'
        ))->assertCreated()->json('cobro');
        $datosSegundo = $this->datosCobro($cuenta, $cuota, $caja, $sesion['id'], $medio, '10.00', 'cobro-idemp-segundo', '10.00');
        unset($datosSegundo['aplicaciones']);
        $segundo = $this->solicitudConToken($token)->postJson('/api/cobros', $datosSegundo)->assertCreated()->json('cobro');

        $this->solicitudConToken($token)->postJson('/api/cobros/'.$segundo['id'].'/aplicaciones', [
            'clave_idempotencia' => 'cobro-idemp-primero', 'aplicaciones' => $aplicaciones,
        ])->assertStatus(409);

        $this->assertDatabaseCount('cobro_aplicaciones', 1);
        $this->assertDatabaseMissing('cobro_aplicaciones', ['cobro_id' => $segundo['id']]);
        $this->solicitudConToken($token)->getJson('/api/cobros/'.$segundo['id'])
            ->assertOk()->assertJsonPath('cobro.saldo_no_aplicado', '10.00');
        $this->assertNotSame($primero['id'], $segundo['id']);
    }

    public function test_clave_de_aplicacion_no_se_puede_reutilizar_en_otro_pago(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('IDEMP-CXP');
        [$cuenta, $cuota, $proveedor] = $this->prepararCuentaPorPagar($empresa, $usuario, $token, 'IDEMP-CXP', '100.00');
        [$caja, $medio] = $this->prepararOrigen($empresa, 'IDEMP-CXP');
        $sesion = $this->solicitudConToken($token)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '100.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $aplicaciones = [[
            'cuenta_id' => $cuenta->getKey(), 'cuota_id' => $cuota->getKey(),
            'importe_operacion' => '10.00', 'importe_cuenta' => '10.00',
        ]];
        $datos = [
            'proveedor_id' => $proveedor->getKey(), 'origen_tipo' => 'caja', 'caja_id' => $caja->getKey(),
            'sesion_caja_id' => $sesion['id'], 'medio_pago_id' => $medio->getKey(), 'fecha' => '2026-12-07',
            'moneda' => 'PEN', 'tipo_cambio' => '1', 'importe_total' => '10.00', 'aplicaciones' => $aplicaciones,
        ];
        $primero = $this->solicitudConToken($token)->postJson('/api/pagos', [
            ...$datos, 'clave_idempotencia' => 'pago-idemp-primero',
        ])->assertCreated()->json('pago');
        $datosSegundo = $datos;
        unset($datosSegundo['aplicaciones']);
        $segundo = $this->solicitudConToken($token)->postJson('/api/pagos', [
            ...$datosSegundo, 'clave_idempotencia' => 'pago-idemp-segundo',
        ])->assertCreated()->json('pago');

        $this->solicitudConToken($token)->postJson('/api/pagos/'.$segundo['id'].'/aplicaciones', [
            'clave_idempotencia' => 'pago-idemp-primero', 'aplicaciones' => $aplicaciones,
        ])->assertStatus(409);

        $this->assertDatabaseCount('pago_aplicaciones', 1);
        $this->assertDatabaseMissing('pago_aplicaciones', ['pago_id' => $segundo['id']]);
        $this->solicitudConToken($token)->getJson('/api/pagos/'.$segundo['id'])
            ->assertOk()->assertJsonPath('pago.saldo_no_aplicado', '10.00');
        $this->assertNotSame($primero['id'], $segundo['id']);
    }

    public function test_reversion_de_cobro_en_caja_requiere_saldo_disponible_y_es_idempotente(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('REVERSA-CAJA');
        [$cuenta, $cuota] = $this->prepararCuentaPorCobrar($empresa, $token, 'REVERSA-CAJA', '100.00');
        [$caja, $medio] = $this->prepararOrigen($empresa, 'REVERSA-CAJA');
        $sesion = $this->solicitudConToken($token)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '0.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $cobro = $this->solicitudConToken($token)->postJson('/api/cobros', $this->datosCobro(
            $cuenta, $cuota, $caja, $sesion['id'], $medio, '10.00', 'cobro-reversa-caja-01', '10.00'
        ))->assertCreated()->json('cobro');
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/egresos', [
            'origen_tipo' => 'caja', 'caja_id' => $caja->getKey(), 'sesion_caja_id' => $sesion['id'],
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'importe' => '10.00',
            'clave_idempotencia' => 'egreso-cobro-caja-01', 'descripcion' => 'Salida del cobro recibido.',
        ])->assertCreated();
        $reversion = [
            'clave_idempotencia' => 'reversion-cobro-caja-01', 'origen_tipo' => 'caja',
            'caja_id' => $caja->getKey(), 'sesion_caja_id' => $sesion['id'], 'fecha' => '2026-12-07',
            'tipo_cambio' => '1', 'motivo' => 'Devolver el cobro registrado.',
        ];

        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/revertir', $reversion)
            ->assertUnprocessable()->assertJsonValidationErrors(['origen_tipo']);
        $this->assertDatabaseCount('reversiones_cobros', 0);
        $this->assertDatabaseMissing('movimientos_tesoreria', ['tipo' => 'reversion_cobro']);

        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'caja', 'caja_id' => $caja->getKey(), 'sesion_caja_id' => $sesion['id'],
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'importe' => '10.00',
            'clave_idempotencia' => 'ingreso-cobro-caja-01', 'descripcion' => 'Reponer saldo para reversión.',
        ])->assertCreated();

        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/revertir', $reversion)->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/revertir', $reversion)->assertOk();
        $this->assertDatabaseCount('reversiones_cobros', 1);
        $this->assertSame('0.00', $this->solicitudConToken($token)->getJson('/api/tesoreria/saldos')->assertOk()
            ->json('saldos_tesoreria.cajas.0.saldo'));
    }

    public function test_reversion_de_cobro_bancario_requiere_saldo_disponible(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('REVERSA-BANCO');
        [$cuenta, $cuota] = $this->prepararCuentaPorCobrar($empresa, $token, 'REVERSA-BANCO', '100.00');
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-REVERSA-CAJ', 'nombre' => 'Banco de reversión',
            'entidad_financiera' => 'Banco de prueba', 'moneda' => 'PEN', 'activo' => true,
        ]);
        $medio = $empresa->mediosPago()->create([
            'codigo' => 'TRF-REVERSA-CAJ', 'nombre' => 'Transferencia', 'tipo' => 'transferencia', 'activo' => true,
        ]);
        $cobro = $this->solicitudConToken($token)->postJson('/api/cobros', [
            'cliente_id' => $cuenta->tercero_id, 'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(),
            'medio_pago_id' => $medio->getKey(), 'fecha' => '2026-12-07', 'moneda' => 'PEN', 'tipo_cambio' => '1',
            'importe_total' => '10.00', 'clave_idempotencia' => 'cobro-reversa-banco-01',
            'aplicaciones' => [[
                'cuenta_id' => $cuenta->getKey(), 'cuota_id' => $cuota->getKey(),
                'importe_operacion' => '10.00', 'importe_cuenta' => '10.00',
            ]],
        ])->assertCreated()->json('cobro');
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/egresos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-07',
            'tipo_cambio' => '1', 'importe' => '10.00', 'clave_idempotencia' => 'egreso-cobro-banco-01',
            'descripcion' => 'Salida del cobro recibido.',
        ])->assertCreated();
        $reversion = [
            'clave_idempotencia' => 'reversion-cobro-banco-01', 'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-07', 'tipo_cambio' => '1',
            'motivo' => 'Devolver el cobro registrado.',
        ];

        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/revertir', $reversion)
            ->assertUnprocessable()->assertJsonValidationErrors(['origen_tipo']);
        $this->assertDatabaseCount('reversiones_cobros', 0);
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-07',
            'tipo_cambio' => '1', 'importe' => '10.00', 'clave_idempotencia' => 'ingreso-cobro-banco-01',
            'descripcion' => 'Reponer saldo para reversión.',
        ])->assertCreated();

        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/revertir', $reversion)->assertCreated();
        $this->assertDatabaseCount('reversiones_cobros', 1);
        $saldos = $this->solicitudConToken($token)->getJson('/api/tesoreria/saldos')->assertOk()->json('saldos_tesoreria.cuentas_bancarias');
        $this->assertSame('0.00', collect($saldos)->firstWhere('cuenta_bancaria_id', $banco->getKey())['saldo']);
    }

    public function test_movimientos_manuales_transferencias_y_saldos_se_registran_idempotentemente(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('MOVS');
        [$cajaOrigen] = $this->prepararOrigen($empresa, 'MOVS-O');
        $cajaDestino = $empresa->cajas()->create(['codigo' => 'CAJ-MOVS-D', 'nombre' => 'Caja destino', 'moneda' => 'PEN', 'activo' => true]);
        $sesionOrigen = $this->solicitudConToken($token)->postJson('/api/cajas/'.$cajaOrigen->getKey().'/sesiones', [
            'importe_apertura' => '100.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $sesionDestino = $this->solicitudConToken($token)->postJson('/api/cajas/'.$cajaDestino->getKey().'/sesiones', [
            'importe_apertura' => '10.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');

        $ingreso = [
            'origen_tipo' => 'caja', 'caja_id' => $cajaOrigen->getKey(), 'sesion_caja_id' => $sesionOrigen['id'],
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'importe' => '20.00',
            'clave_idempotencia' => 'ingreso-manual-movs-01', 'descripcion' => 'Ingreso de caja manual',
        ];
        $ingresoCreado = $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', $ingreso)->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', $ingreso)->assertOk();
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/egresos', [
            ...$ingreso, 'importe' => '30.00', 'clave_idempotencia' => 'egreso-manual-movs-01', 'descripcion' => 'Egreso de caja manual',
        ])->assertCreated();

        $transferencia = [
            'origen_tipo' => 'caja', 'caja_origen_id' => $cajaOrigen->getKey(), 'sesion_caja_origen_id' => $sesionOrigen['id'],
            'destino_tipo' => 'caja', 'caja_destino_id' => $cajaDestino->getKey(), 'sesion_caja_destino_id' => $sesionDestino['id'],
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'importe' => '25.00', 'clave_idempotencia' => 'transf-caja-movs-01',
            'descripcion' => 'Traslado entre cajas',
        ];
        $transferenciaCreada = $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias', $transferencia)->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias', $transferencia)->assertOk();
        $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias', [
            ...$transferencia,
            'importe' => '24.00',
        ])->assertUnprocessable()->assertJsonValidationErrors(['clave_idempotencia']);
        $revertirTransferencia = [
            'sesion_caja_origen_id' => $sesionDestino['id'],
            'sesion_caja_destino_id' => $sesionOrigen['id'],
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'clave_idempotencia' => 'reversion-transf-movs-01',
            'motivo' => 'El traslado fue capturado por error.',
        ];
        $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias/'.$transferenciaCreada->json('transferencia.id').'/revertir', $revertirTransferencia)->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias/'.$transferenciaCreada->json('transferencia.id').'/revertir', $revertirTransferencia)->assertOk();
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/'.$ingresoCreado->json('movimiento.id').'/revertir', [
            'origen_tipo' => 'caja', 'caja_id' => $cajaOrigen->getKey(), 'sesion_caja_id' => $sesionOrigen['id'],
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'clave_idempotencia' => 'reversion-ingreso-movs-01',
            'motivo' => 'El ingreso manual fue duplicado.',
        ])->assertCreated();
        $movimientos = $this->solicitudConToken($token)->getJson('/api/movimientos-tesoreria')->assertOk()
            ->json('movimientos_tesoreria.data');
        $movimientoOriginal = collect($movimientos)->firstWhere('movimiento_manual.id', $ingresoCreado->json('movimiento.id'));
        $this->assertNotNull($movimientoOriginal['movimiento_manual']['reversion']['id']);
        $transferenciaOriginal = collect($movimientos)->firstWhere('transferencia.id', $transferenciaCreada->json('transferencia.id'));
        $this->assertNotNull($transferenciaOriginal['transferencia']['reversion']['id']);
        $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias', [
            ...$transferencia, 'importe' => '500.00', 'clave_idempotencia' => 'transf-caja-movs-02',
        ])->assertUnprocessable()->assertJsonValidationErrors(['importe']);

        $saldos = $this->solicitudConToken($token)->getJson('/api/tesoreria/saldos')->assertOk();
        $this->assertSame('70.00', $saldos->json('saldos_tesoreria.cajas.0.saldo'));
        $this->assertSame('10.00', $saldos->json('saldos_tesoreria.cajas.1.saldo'));
        $this->assertDatabaseCount('movimientos_manuales_tesoreria', 2);
        $this->assertDatabaseCount('transferencias_tesoreria', 1);
        $this->assertDatabaseCount('reversiones_transferencias_tesoreria', 1);
        $this->assertDatabaseCount('reversiones_movimientos_manuales', 1);
        $this->assertDatabaseCount('movimientos_tesoreria', 9);
    }

    public function test_transferencia_entre_monedas_registra_importes_cambios_y_reversion_compensatoria(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('FX');
        [$cajaPen] = $this->prepararOrigen($empresa, 'FX-PEN');
        $cajaUsd = $empresa->cajas()->create([
            'codigo' => 'CAJ-FX-USD',
            'nombre' => 'Caja USD',
            'moneda' => 'USD',
            'activo' => true,
        ]);
        $sesionPen = $this->solicitudConToken($token)->postJson('/api/cajas/'.$cajaPen->getKey().'/sesiones', [
            'importe_apertura' => '500.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $sesionUsd = $this->solicitudConToken($token)->postJson('/api/cajas/'.$cajaUsd->getKey().'/sesiones', [
            'importe_apertura' => '10.00', 'tipo_cambio' => '3.75',
        ])->assertCreated()->json('sesion_caja');

        $transferencia = [
            'origen_tipo' => 'caja', 'caja_origen_id' => $cajaPen->getKey(), 'sesion_caja_origen_id' => $sesionPen['id'],
            'destino_tipo' => 'caja', 'caja_destino_id' => $cajaUsd->getKey(), 'sesion_caja_destino_id' => $sesionUsd['id'],
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'importe' => '375.00',
            'tipo_cambio_destino' => '3.70', 'importe_destino' => '100.00',
            'clave_idempotencia' => 'transferencia-fx-2026-01', 'descripcion' => 'Cambio de PEN a USD',
        ];

        $incompleta = $transferencia;
        unset($incompleta['tipo_cambio_destino'], $incompleta['importe_destino']);
        $incompleta['clave_idempotencia'] = 'transferencia-fx-invalida';
        $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias', $incompleta)->assertUnprocessable();
        $this->assertDatabaseCount('transferencias_tesoreria', 0);

        $respuesta = $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias', $transferencia)
            ->assertCreated()
            ->assertJsonPath('transferencia.moneda', 'PEN')
            ->assertJsonPath('transferencia.moneda_destino', 'USD')
            ->assertJsonPath('transferencia.importe', '375.00')
            ->assertJsonPath('transferencia.importe_destino', '100.00')
            ->assertJsonPath('transferencia.tipo_cambio_conversion', '0.2666666667')
            ->assertJsonPath('transferencia.importe_destino_moneda_base', '370.00')
            ->assertJsonPath('transferencia.diferencia_cambio', '-5.00');
        $transferenciaId = $respuesta->json('transferencia.id');
        $this->assertDatabaseHas('movimientos_tesoreria', [
            'transferencia_id' => $transferenciaId, 'transferencia_lado' => 'salida', 'moneda' => 'PEN', 'importe' => '375.00',
        ]);
        $this->assertDatabaseHas('movimientos_tesoreria', [
            'transferencia_id' => $transferenciaId, 'transferencia_lado' => 'entrada', 'moneda' => 'USD', 'importe' => '100.00', 'tipo_cambio' => '3.7000000000',
        ]);

        $reversion = $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias/'.$transferenciaId.'/revertir', [
            'sesion_caja_origen_id' => $sesionUsd['id'],
            'sesion_caja_destino_id' => $sesionPen['id'],
            'fecha' => '2026-12-08',
            'tipo_cambio' => '3.80',
            'tipo_cambio_destino' => '1',
            'clave_idempotencia' => 'reversion-transferencia-fx-01',
            'motivo' => 'Se registró un tipo de cambio incorrecto.',
        ])->assertCreated()
            ->assertJsonPath('reversion.moneda', 'USD')
            ->assertJsonPath('reversion.importe', '100.00')
            ->assertJsonPath('reversion.moneda_destino', 'PEN')
            ->assertJsonPath('reversion.importe_destino', '375.00')
            ->assertJsonPath('reversion.diferencia_cambio', '-5.00');
        $this->assertDatabaseHas('movimientos_tesoreria', [
            'reversion_transferencia_id' => $reversion->json('reversion.id'), 'transferencia_lado' => 'salida', 'moneda' => 'USD', 'importe' => '100.00',
        ]);
        $this->assertDatabaseHas('movimientos_tesoreria', [
            'reversion_transferencia_id' => $reversion->json('reversion.id'), 'transferencia_lado' => 'entrada', 'moneda' => 'PEN', 'importe' => '375.00',
        ]);
    }

    public function test_exportacion_de_movimientos_incluye_snapshots_fx_y_respeta_permisos_de_ambos_origenes(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('CSV-TRANSFERENCIA-FX');
        [$cajaPen] = $this->prepararOrigen($empresa, 'CSV-TRANSFERENCIA-FX');
        $sesionPen = $this->solicitudConToken($token)->postJson('/api/cajas/'.$cajaPen->getKey().'/sesiones', [
            'importe_apertura' => '500.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $bancoUsd = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-CSV-FX', 'nombre' => 'Banco USD privado', 'entidad_financiera' => 'Banco prueba', 'moneda' => 'USD', 'activo' => true,
        ]);

        $transferencia = $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias', [
            'origen_tipo' => 'caja', 'caja_origen_id' => $cajaPen->getKey(), 'sesion_caja_origen_id' => $sesionPen['id'],
            'destino_tipo' => 'banco', 'cuenta_bancaria_destino_id' => $bancoUsd->getKey(),
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'importe' => '375.00',
            'tipo_cambio_destino' => '3.70', 'importe_destino' => '100.00',
            'clave_idempotencia' => 'transferencia-csv-fx-01', 'descripcion' => 'Cambio para exportación',
        ])->assertCreated()->json('transferencia');
        $this->solicitudConToken($token)->postJson('/api/tesoreria/transferencias/'.$transferencia['id'].'/revertir', [
            'sesion_caja_destino_id' => $sesionPen['id'], 'fecha' => '2026-12-08',
            'tipo_cambio' => '3.80', 'tipo_cambio_destino' => '1',
            'clave_idempotencia' => 'reversion-csv-fx-01', 'motivo' => 'Corrección de cambio para CSV.',
        ])->assertCreated();

        $contenido = $this->solicitudConToken($token)
            ->get('/api/reportes/tesoreria/movimientos/exportar?desde=2026-12-07&hasta=2026-12-08')
            ->assertOk()->streamedContent();
        $lineas = preg_split('/\r\n|\n|\r/', substr($contenido, 3), -1, PREG_SPLIT_NO_EMPTY);
        $encabezados = str_getcsv(array_shift($lineas));
        $filas = array_map(static fn (string $linea): array => array_combine($encabezados, str_getcsv($linea)), $lineas);
        $filasTransferencia = array_values(array_filter(
            $filas,
            static fn (array $fila): bool => $fila['referencia_transferencia_id'] === (string) $transferencia['id'],
        ));

        $this->assertContains('diferencia_cambio', $encabezados);
        $this->assertCount(4, $filasTransferencia);
        $transferenciasOriginales = array_values(array_filter($filasTransferencia, static fn (array $fila): bool => $fila['operacion_transferencia'] === 'transferencia'));
        $reversiones = array_values(array_filter($filasTransferencia, static fn (array $fila): bool => $fila['operacion_transferencia'] === 'reversion'));
        $this->assertCount(2, $transferenciasOriginales);
        $this->assertCount(2, $reversiones);
        $this->assertSame('PEN', $transferenciasOriginales[0]['moneda_base']);
        $this->assertSame('USD', $transferenciasOriginales[0]['moneda_destino']);
        $this->assertSame('100.00', $transferenciasOriginales[0]['importe_destino']);
        $this->assertSame('3.7000000000', $transferenciasOriginales[0]['tipo_cambio_destino']);
        $this->assertSame('370.00', $transferenciasOriginales[0]['importe_destino_moneda_base']);
        $this->assertSame('0.2666666667', $transferenciasOriginales[0]['tipo_cambio_conversion']);
        $this->assertSame('-5.00', $transferenciasOriginales[0]['diferencia_cambio']);
        $this->assertSame('PEN', $reversiones[0]['moneda_destino']);
        $this->assertSame('375.00', $reversiones[0]['importe_destino']);
        $this->assertSame('3.7500000000', $reversiones[0]['tipo_cambio_conversion']);
        $this->assertSame('-5.00', $reversiones[0]['diferencia_cambio']);

        $tokenSoloCaja = $this->tokenConPermisos($empresa, 'exportador con caja solamente', ['reportes.exportar', 'caja.ver']);
        $csvSoloCaja = $this->solicitudConToken($tokenSoloCaja)
            ->get('/api/reportes/tesoreria/movimientos/exportar?desde=2026-12-07&hasta=2026-12-08')
            ->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Banco USD privado', $csvSoloCaja);
        $this->assertStringNotContainsString('100.00', $csvSoloCaja);
        $this->assertStringNotContainsString('0.2666666667', $csvSoloCaja);
        $this->assertStringNotContainsString('-5.00', $csvSoloCaja);
    }

    public function test_transferencias_y_reversiones_no_cruzan_empresas(): void
    {
        [$empresaA, , $tokenA] = $this->prepararAdministrador('AISLA-TRANSF-A');
        [$cajaA] = $this->prepararOrigen($empresaA, 'AISLA-TRANSF-A');
        $sesionA = $this->solicitudConToken($tokenA)->postJson('/api/cajas/'.$cajaA->getKey().'/sesiones', [
            'importe_apertura' => '100.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $bancoA = $empresaA->cuentasBancarias()->create([
            'codigo' => 'BCO-AISLA-A', 'nombre' => 'Banco empresa A', 'entidad_financiera' => 'Banco de prueba',
            'moneda' => 'PEN', 'activo' => true,
        ]);
        $transferencia = [
            'origen_tipo' => 'caja', 'caja_origen_id' => $cajaA->getKey(), 'sesion_caja_origen_id' => $sesionA['id'],
            'destino_tipo' => 'banco', 'cuenta_bancaria_destino_id' => $bancoA->getKey(),
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'importe' => '20.00',
            'clave_idempotencia' => 'transferencia-aislamiento-001',
        ];
        $transferenciaId = $this->solicitudConToken($tokenA)
            ->postJson('/api/tesoreria/transferencias', $transferencia)
            ->assertCreated()->json('transferencia.id');

        [$empresaB, , $tokenB] = $this->prepararAdministrador('AISLA-TRANSF-B');
        $bancoB = $empresaB->cuentasBancarias()->create([
            'codigo' => 'BCO-AISLA-B', 'nombre' => 'Banco empresa B', 'entidad_financiera' => 'Banco de prueba',
            'moneda' => 'PEN', 'activo' => true,
        ]);
        $this->solicitudConToken($tokenA)->postJson('/api/tesoreria/transferencias', [
            ...$transferencia,
            'cuenta_bancaria_destino_id' => $bancoB->getKey(),
            'clave_idempotencia' => 'transferencia-cruzada-001',
        ])->assertNotFound();

        $this->solicitudConToken($tokenB)->postJson('/api/tesoreria/transferencias/'.$transferenciaId.'/revertir', [
            'fecha' => '2026-12-08', 'tipo_cambio' => '1',
            'clave_idempotencia' => 'reversion-cruzada-001', 'motivo' => 'Intento de acceso entre empresas.',
        ])->assertNotFound();

        $this->assertDatabaseHas('transferencias_tesoreria', [
            'id' => $transferenciaId, 'empresa_id' => $empresaA->getKey(),
        ]);
        $this->assertDatabaseMissing('transferencias_tesoreria', [
            'id' => $transferenciaId, 'empresa_id' => $empresaB->getKey(),
        ]);
        $this->assertDatabaseCount('reversiones_transferencias_tesoreria', 0);
        $this->assertDatabaseCount('movimientos_tesoreria', 3);
        $movimientosA = $this->solicitudConToken($tokenA)->getJson('/api/movimientos-tesoreria')
            ->assertOk()->json('movimientos_tesoreria.data');
        $this->assertCount(3, $movimientosA);
        $this->assertTrue(collect($movimientosA)->contains(
            fn (array $movimiento): bool => (int) ($movimiento['transferencia']['id'] ?? 0) === (int) $transferenciaId,
        ));
    }

    public function test_listado_de_sesiones_caja_filtra_por_fecha_local_de_empresa(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('FECHA-LOCAL-SESION');
        [$caja] = $this->prepararOrigen($empresa, 'FECHA-LOCAL-SESION');
        $sesionId = $this->solicitudConToken($token)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '10.00',
            'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja.id');
        DB::table('sesiones_caja')->where('id', $sesionId)->update(['abierta_at' => '2026-12-08 02:30:00']);

        $this->solicitudConToken($token)
            ->getJson('/api/sesiones-caja?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('sesiones_caja.total', 1)
            ->assertJsonPath('sesiones_caja.data.0.id', $sesionId);
        $this->solicitudConToken($token)
            ->getJson('/api/sesiones-caja?desde=2026-12-08&hasta=2026-12-08')
            ->assertOk()
            ->assertJsonPath('sesiones_caja.total', 0);
    }

    public function test_reporte_de_antiguedad_calcula_saldos_por_fecha_de_corte(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('AGING');
        [$cuenta, $cuota] = $this->prepararCuentaPorCobrar($empresa, $token, 'AGING', '75.00');
        $respuesta = $this->solicitudConToken($token)->getJson('/api/reportes/antiguedad-saldos?tipo=cobrar&fecha_corte=2026-12-08')
            ->assertOk()
            ->assertJsonPath('reporte.fecha_corte', '2026-12-08')
            ->assertJsonPath('reporte.filas.0.cuenta_id', $cuenta->getKey())
            ->assertJsonPath('reporte.filas.0.cuota_id', $cuota->getKey())
            ->assertJsonPath('reporte.filas.0.dias_vencidos', 1)
            ->assertJsonPath('reporte.filas.0.tramo_antiguedad', '1_30_dias')
            ->assertJsonPath('reporte.totales_por_moneda.PEN.1_30_dias', '75.00');
        $this->assertSame((int) $cuenta->tercero_id, (int) $respuesta->json('reporte.filas.0.tercero_id'));

        DB::table('cuentas_por_cobrar')->where('id', $cuenta->getKey())->update(['fecha_emision' => '2026-12-09']);
        $this->solicitudConToken($token)->getJson('/api/reportes/antiguedad-saldos?tipo=cobrar&fecha_corte=2026-12-08')
            ->assertOk()->assertJsonPath('reporte.paginacion.total', 0);
        DB::table('cuentas_por_cobrar')->where('id', $cuenta->getKey())->update(['fecha_emision' => '2026-12-07']);

        [$caja, $medio] = $this->prepararOrigen($empresa, 'AGING');
        $sesion = $this->solicitudConToken($token)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '100.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $cobro = $this->solicitudConToken($token)->postJson('/api/cobros', [
            ...$this->datosCobro($cuenta, $cuota, $caja, (int) $sesion['id'], $medio, '25.00', 'aging-futuro-0001', '25.00'),
        ])->assertCreated()->json('cobro');
        // 00:00 UTC del 9 de diciembre aún pertenece al día 8 en America/Lima.
        DB::table('cobro_aplicaciones')->where('cobro_id', $cobro['id'])->update(['created_at' => '2026-12-09 00:00:00']);

        $this->solicitudConToken($token)->getJson('/api/reportes/antiguedad-saldos?tipo=cobrar&fecha_corte=2026-12-08')
            ->assertOk()->assertJsonPath('reporte.totales_por_moneda.PEN.1_30_dias', '50.00');
        $this->solicitudConToken($token)->getJson('/api/reportes/antiguedad-saldos?tipo=cobrar&fecha_corte=2026-12-10')
            ->assertOk()->assertJsonPath('reporte.totales_por_moneda.PEN.1_30_dias', '50.00');

        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/revertir', [
            'clave_idempotencia' => 'aging-reversion-0001',
            'origen_tipo' => 'caja',
            'caja_id' => $caja->getKey(),
            'sesion_caja_id' => $sesion['id'],
            'fecha' => '2026-12-10',
            'tipo_cambio' => '1',
            'motivo' => 'Verificar el corte historico de la reversion.',
        ])->assertCreated();

        $this->solicitudConToken($token)->getJson('/api/reportes/antiguedad-saldos?tipo=cobrar&fecha_corte=2026-12-09')
            ->assertOk()->assertJsonPath('reporte.totales_por_moneda.PEN.1_30_dias', '50.00');
        $this->solicitudConToken($token)->getJson('/api/reportes/antiguedad-saldos?tipo=cobrar&fecha_corte=2026-12-10')
            ->assertOk()->assertJsonPath('reporte.totales_por_moneda.PEN.1_30_dias', '75.00');
    }

    public function test_exportar_antiguedad_entrega_toda_la_cartera_aislada_y_protegida_por_permisos(): void
    {
        [$empresaA, $usuarioA, $tokenA] = $this->prepararAdministrador('AGING-CSV-A');
        [$empresaB, $usuarioB, $tokenB] = $this->prepararAdministrador('AGING-CSV-B');
        [$cuentaA1, $cuotaA1] = $this->prepararCuentaPorCobrar($empresaA, $tokenA, 'AGING-CSV-A1', '25.00');
        [$cuentaA2] = $this->prepararCuentaPorCobrar($empresaA, $tokenA, 'AGING-CSV-A2', '40.00');
        $this->prepararCuentaPorCobrar($empresaB, $tokenB, 'AGING-CSV-B1', '90.00');
        $this->prepararCuentaPorPagar($empresaB, $usuarioB, $tokenB, 'AGING-CSV-PB', '55.00');
        [$cuentaPagar, $cuotaPagar, $proveedor] = $this->prepararCuentaPorPagar($empresaA, $usuarioA, $tokenA, 'AGING-CSV-P', '35.00');

        DB::table('cuentas_por_cobrar_cuotas')->where('id', $cuotaA1->getKey())->update(['fecha_vencimiento' => '2026-10-01']);
        DB::table('terceros')->where('id', $cuentaA1->tercero_id)->update([
            'razon_social' => " \u{00A0}=HYPERLINK(\"https://example.invalid\")",
        ]);
        DB::table('cuenta_por_pagar_cuotas')->where('id', $cuotaPagar->getKey())->update(['fecha_vencimiento' => '2026-10-01']);

        $csv = $this->solicitudConToken($tokenA)
            ->get('/api/reportes/antiguedad-saldos/exportar?tipo=cobrar&fecha_corte=2026-12-08')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();

        $this->assertStringContainsString('cuenta_id,cuota,fecha_emision,fecha_vencimiento', $csv);
        $this->assertStringContainsString("' \u{00A0}=HYPERLINK", $csv);
        $this->assertStringContainsString('61_90_dias', $csv);
        $this->assertStringContainsString((string) $cuentaA1->getKey(), $csv);
        $this->assertStringContainsString((string) $cuentaA2->getKey(), $csv);
        $this->assertStringNotContainsString('Cliente AGING-CSV-B1', $csv);

        $csvPagar = $this->solicitudConToken($tokenA)
            ->get('/api/reportes/antiguedad-saldos/exportar?tipo=pagar&fecha_corte=2026-12-08')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Proveedor AGING-CSV-P', $csvPagar);
        $this->assertStringContainsString((string) $cuentaPagar->getKey(), $csvPagar);
        $this->assertStringNotContainsString('Proveedor AGING-CSV-PB', $csvPagar);

        $this->solicitudConToken($tokenA)
            ->getJson('/api/reportes/antiguedad-saldos/exportar?tipo=cobrar&fecha_corte=2026-12-08&empresa_id='.$empresaB->getKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('empresa_id');

        $tokenSinExportar = $this->tokenConPermisos($empresaA, 'solo lectura cartera', ['reportes.ver', 'cuentas_por_cobrar.ver']);
        $this->solicitudConToken($tokenSinExportar)
            ->get('/api/reportes/antiguedad-saldos/exportar?tipo=cobrar&fecha_corte=2026-12-08')
            ->assertForbidden();

        $tokenSinLectura = $this->tokenConPermisos($empresaA, 'exportar sin cartera', ['reportes.exportar']);
        $this->solicitudConToken($tokenSinLectura)
            ->get('/api/reportes/antiguedad-saldos/exportar?tipo=cobrar&fecha_corte=2026-12-08')
            ->assertForbidden();

        $this->assertSame((int) $empresaA->getKey(), (int) DB::table('cuentas_por_cobrar')->where('id', $cuentaA1->getKey())->value('empresa_id'));
        $this->assertSame((int) $empresaA->getKey(), (int) DB::table('cuenta_por_pagar_cuotas')->where('id', $cuotaPagar->getKey())->value('empresa_id'));
        $this->assertSame((int) $empresaA->getKey(), (int) DB::table('terceros')->where('id', $proveedor->getKey())->value('empresa_id'));
        $this->assertSame((int) $usuarioA->getKey(), (int) DB::table('empresa_usuario')->where('empresa_id', $empresaA->getKey())->where('user_id', $usuarioA->getKey())->value('user_id'));
    }

    public function test_lector_de_caja_no_recibe_movimientos_bancarios_ni_puede_forzar_el_filtro(): void
    {
        [$empresa, , $adminToken] = $this->prepararAdministrador('PERMISO-MOV');
        [$caja, $medio] = $this->prepararOrigen($empresa, 'PERMISO-MOV');
        $sesion = $this->solicitudConToken($adminToken)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '10.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        [$cuentaCobrar, $cuotaCobrar] = $this->prepararCuentaPorCobrar($empresa, $adminToken, 'PERMISO-MOV', '100.00');
        $this->solicitudConToken($adminToken)->postJson('/api/cobros', $this->datosCobro(
            $cuentaCobrar, $cuotaCobrar, $caja, $sesion['id'], $medio, '5.00', 'cobro-permiso-mov-01', '5.00'
        ))->assertCreated();
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-PERMISO-MOV', 'nombre' => 'Banco privado', 'entidad_financiera' => 'Banco de prueba', 'moneda' => 'PEN', 'activo' => true,
        ]);
        $this->solicitudConToken($adminToken)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-07',
            'tipo_cambio' => '1', 'importe' => '50.00', 'clave_idempotencia' => 'mov-banco-permiso-01',
            'descripcion' => 'Movimiento bancario privado',
        ])->assertCreated();

        $transferencia = $this->solicitudConToken($adminToken)->postJson('/api/tesoreria/transferencias', [
            'origen_tipo' => 'caja', 'caja_origen_id' => $caja->getKey(), 'sesion_caja_origen_id' => $sesion['id'],
            'destino_tipo' => 'banco', 'cuenta_bancaria_destino_id' => $banco->getKey(),
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'importe' => '5.00',
            'clave_idempotencia' => 'transf-mixta-permiso-01', 'descripcion' => 'Transferencia caja banco',
        ])->assertCreated()->json('transferencia');

        $lector = User::factory()->create();
        $empresa->usuarios()->attach($lector->getKey(), ['rol' => 'legado', 'activo' => true]);
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($empresa->getKey());
        $permiso = Permission::findOrCreate('caja.ver', 'web');
        $rol = Role::create(['name' => 'lector caja tesoreria', 'guard_name' => 'web', 'empresa_id' => $empresa->getKey()]);
        $rol->givePermissionTo($permiso);
        $lector->assignRole($rol);
        $lector->unsetRelation('roles')->unsetRelation('permissions');
        $registrar->setPermissionsTeamId(null);
        $token = $lector->createToken('lector-caja');
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        $respuesta = $this->solicitudConToken($token->plainTextToken)->getJson('/api/movimientos-tesoreria')->assertOk();
        $this->assertSame(3, $respuesta->json('movimientos_tesoreria.total'));
        $this->assertSame((int) $caja->getKey(), (int) $respuesta->json('movimientos_tesoreria.data.0.caja_id'));
        $this->solicitudConToken($token->plainTextToken)->getJson('/api/movimientos-tesoreria?cuenta_bancaria_id='.$banco->getKey())->assertForbidden();
        $this->solicitudConToken($token->plainTextToken)->getJson('/api/movimientos-tesoreria?caja_id='.$caja->getKey().'&cuenta_bancaria_id='.$banco->getKey())->assertUnprocessable();
        $this->assertSame((int) $sesion['id'], (int) $respuesta->json('movimientos_tesoreria.data.0.sesion_caja_id'));

        $cobroSinPermisoDeCartera = $this->solicitudConToken($token->plainTextToken)
            ->getJson('/api/movimientos-tesoreria?caja_id='.$caja->getKey().'&tipo=cobro')
            ->assertOk()
            ->assertJsonMissingPath('movimientos_tesoreria.data.0.cobro')
            ->assertJsonMissingPath('movimientos_tesoreria.data.0.cobro_id')
            ->assertJsonMissingPath('movimientos_tesoreria.data.0.reversion_cobro_id');
        $this->assertSame(1, $cobroSinPermisoDeCartera->json('movimientos_tesoreria.total'));
        $tokenCajaYcartera = $this->tokenConPermisos($empresa, 'lector caja y cartera', ['caja.ver', 'cuentas_por_cobrar.ver']);
        $this->solicitudConToken($tokenCajaYcartera)
            ->getJson('/api/movimientos-tesoreria?caja_id='.$caja->getKey().'&tipo=cobro')
            ->assertOk()
            ->assertJsonPath('movimientos_tesoreria.data.0.cobro.cliente.razon_social', 'Cliente PERMISO-MOV');

        $movimientosCaja = $this->solicitudConToken($token->plainTextToken)
            ->getJson('/api/movimientos-tesoreria?caja_id='.$caja->getKey())
            ->assertOk()
            ->json('movimientos_tesoreria.data');
        $movimientoTransferenciaCaja = collect($movimientosCaja)->firstWhere('tipo', 'transferencia_salida');
        $this->assertNotNull($movimientoTransferenciaCaja);
        $this->assertArrayNotHasKey('transferencia', $movimientoTransferenciaCaja);

        $tokenBanco = $this->tokenConPermisos($empresa, 'solo banco tesoreria', ['bancos.ver']);
        $saldosCaja = $this->solicitudConToken($token->plainTextToken)->getJson('/api/tesoreria/saldos')->assertOk();
        $this->assertNotEmpty($saldosCaja->json('saldos_tesoreria.cajas'));
        $this->assertSame([], $saldosCaja->json('saldos_tesoreria.cuentas_bancarias'));

        $saldosBanco = $this->solicitudConToken($tokenBanco)->getJson('/api/tesoreria/saldos')->assertOk();
        $this->assertSame([], $saldosBanco->json('saldos_tesoreria.cajas'));
        $this->assertNotEmpty($saldosBanco->json('saldos_tesoreria.cuentas_bancarias'));

        $movimientosBanco = $this->solicitudConToken($tokenBanco)
            ->getJson('/api/movimientos-tesoreria?cuenta_bancaria_id='.$banco->getKey())
            ->assertOk()
            ->json('movimientos_tesoreria.data');
        $this->assertCount(2, $movimientosBanco);
        $movimientoTransferencia = collect($movimientosBanco)->firstWhere('tipo', 'transferencia_entrada');
        $this->assertNotNull($movimientoTransferencia);
        $this->assertArrayNotHasKey('transferencia', $movimientoTransferencia);

        $this->solicitudConToken($adminToken)->postJson('/api/tesoreria/transferencias/'.$transferencia['id'].'/revertir', [
            'sesion_caja_destino_id' => $sesion['id'], 'fecha' => '2026-12-07', 'tipo_cambio' => '1',
            'clave_idempotencia' => 'reversion-mixta-permiso-01', 'motivo' => 'Prueba de privacidad',
        ])->assertCreated();

        $reversionCaja = $this->solicitudConToken($token->plainTextToken)
            ->getJson('/api/movimientos-tesoreria?caja_id='.$caja->getKey())
            ->assertOk()
            ->json('movimientos_tesoreria.data');
        $movimientoReversionCaja = collect($reversionCaja)->firstWhere('tipo', 'reversion_transfer');
        $this->assertNotNull($movimientoReversionCaja);
        $this->assertArrayNotHasKey('reversion_transferencia', $movimientoReversionCaja);

        $reversionBanco = $this->solicitudConToken($tokenBanco)
            ->getJson('/api/movimientos-tesoreria?cuenta_bancaria_id='.$banco->getKey())
            ->assertOk()
            ->json('movimientos_tesoreria.data');
        $movimientoReversionBanco = collect($reversionBanco)->firstWhere('tipo', 'reversion_transfer');
        $this->assertNotNull($movimientoReversionBanco);
        $this->assertArrayNotHasKey('reversion_transferencia', $movimientoReversionBanco);
    }

    public function test_exportacion_de_movimientos_es_completa_filtrada_por_empresa_y_segura_para_csv(): void
    {
        [$empresaA, , $tokenA] = $this->prepararAdministrador('CSV-A');
        [$empresaB, , $tokenB] = $this->prepararAdministrador('CSV-B');
        [$cajaA] = $this->prepararOrigen($empresaA, 'CSV-A');
        $this->solicitudConToken($tokenA)->postJson('/api/cajas/'.$cajaA->getKey().'/sesiones', [
            'importe_apertura' => '10.00', 'tipo_cambio' => '1',
        ])->assertCreated();

        $bancoA = $empresaA->cuentasBancarias()->create([
            'codigo' => 'BCO-CSV-A', 'nombre' => 'Banco CSV A', 'entidad_financiera' => 'Banco prueba', 'moneda' => 'PEN', 'activo' => true,
        ]);
        $this->solicitudConToken($tokenA)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $bancoA->getKey(), 'fecha' => '2026-12-07',
            'tipo_cambio' => '1', 'importe' => '25.00', 'clave_idempotencia' => 'csv-a-ingreso',
            'descripcion' => '=HYPERLINK("https://example.invalid")',
        ])->assertCreated();

        $bancoB = $empresaB->cuentasBancarias()->create([
            'codigo' => 'BCO-CSV-B', 'nombre' => 'Banco CSV B privado', 'entidad_financiera' => 'Banco prueba', 'moneda' => 'PEN', 'activo' => true,
        ]);
        $this->solicitudConToken($tokenB)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $bancoB->getKey(), 'fecha' => '2026-12-07',
            'tipo_cambio' => '1', 'importe' => '99.00', 'clave_idempotencia' => 'csv-b-ingreso',
            'descripcion' => 'MOVIMIENTO-EMPRESA-B-PRIVADO',
        ])->assertCreated();

        $csv = $this->solicitudConToken($tokenA)
            ->get('/api/reportes/tesoreria/movimientos/exportar?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('fecha,tipo,sentido,origen_tipo,origen,moneda,importe', $csv);
        $this->assertStringContainsString('Caja CSV-A', $csv);
        $this->assertStringContainsString('Banco CSV A', $csv);
        $this->assertStringContainsString("'=HYPERLINK(\"\"https://example.invalid\"\")", $csv);
        $this->assertStringNotContainsString('Banco CSV B privado', $csv);
        $this->assertStringNotContainsString('MOVIMIENTO-EMPRESA-B-PRIVADO', $csv);
        $this->assertStringNotContainsString('empresa_id', $csv);
    }

    public function test_exportacion_respeta_permisos_de_caja_y_banco(): void
    {
        [$empresa, , $adminToken] = $this->prepararAdministrador('CSV-PERMISOS');
        [$caja] = $this->prepararOrigen($empresa, 'CSV-PERMISOS');
        $this->solicitudConToken($adminToken)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '10.00', 'tipo_cambio' => '1',
        ])->assertCreated();
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-CSV-PERMISO', 'nombre' => 'Banco CSV restringido', 'entidad_financiera' => 'Banco prueba', 'moneda' => 'PEN', 'activo' => true,
        ]);
        $this->solicitudConToken($adminToken)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-07',
            'tipo_cambio' => '1', 'importe' => '25.00', 'clave_idempotencia' => 'csv-permiso-banco', 'descripcion' => 'Solo banco',
        ])->assertCreated();

        $tokenCaja = $this->tokenConPermisos($empresa, 'exportador solo caja', ['reportes.exportar', 'caja.ver']);
        $csv = $this->solicitudConToken($tokenCaja)
            ->get('/api/reportes/tesoreria/movimientos/exportar?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Caja CSV-PERMISOS', $csv);
        $this->assertStringNotContainsString('Banco CSV restringido', $csv);
        $this->solicitudConToken($tokenCaja)
            ->get('/api/reportes/tesoreria/movimientos/exportar?origen_tipo=banco&desde=2026-12-07&hasta=2026-12-07')
            ->assertForbidden();

        $tokenSinOrigen = $this->tokenConPermisos($empresa, 'exportador sin tesoreria', ['reportes.exportar']);
        $this->solicitudConToken($tokenSinOrigen)
            ->get('/api/reportes/tesoreria/movimientos/exportar?desde=2026-12-07&hasta=2026-12-07')
            ->assertForbidden();
    }

    public function test_exportacion_de_movimientos_valida_periodo_y_rechaza_contexto_o_paginacion_cliente(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('CSV-VALIDACIONES');

        $this->solicitudConToken($token)
            ->getJson('/api/reportes/tesoreria/movimientos/exportar')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['desde', 'hasta']);
        $this->solicitudConToken($token)
            ->getJson('/api/reportes/tesoreria/movimientos/exportar?desde=2025-12-01&hasta=2026-12-07')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('hasta');
        $this->solicitudConToken($token)
            ->getJson('/api/reportes/tesoreria/movimientos/exportar?desde=2026-12-07&hasta=2026-12-07&empresa_id='.$empresa->getKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('empresa_id');
        $this->solicitudConToken($token)
            ->getJson('/api/reportes/tesoreria/movimientos/exportar?desde=2026-12-07&hasta=2026-12-07&por_pagina=50')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('por_pagina');

        $this->solicitudConToken($token)
            ->get('/api/reportes/tesoreria/movimientos/exportar?desde=2024-01-01&hasta=2024-12-31')
            ->assertOk();
        $this->solicitudConToken($token)
            ->getJson('/api/reportes/tesoreria/movimientos/exportar?desde=2024-01-01&hasta=2025-01-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hasta']);
    }

    public function test_detalle_y_csv_de_movimientos_de_sesion_se_aislan_por_empresa_y_permiso(): void
    {
        [$empresaA, , $tokenA] = $this->prepararAdministrador('SESION-DETALLE-A');
        [$cajaA] = $this->prepararOrigen($empresaA, 'SESION-DETALLE-A');
        $sesionA = $this->solicitudConToken($tokenA)->postJson('/api/cajas/'.$cajaA->getKey().'/sesiones', [
            'importe_apertura' => '100.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');

        foreach ([
            ['importe' => '20.00', 'clave' => 'sesion-detalle-a-01', 'descripcion' => '=HYPERLINK("https://example.invalid")'],
            ['importe' => '5.00', 'clave' => 'sesion-detalle-a-02', 'descripcion' => 'Ingreso de caja A'],
        ] as $movimiento) {
            $this->solicitudConToken($tokenA)->postJson('/api/tesoreria/movimientos/ingresos', [
                'origen_tipo' => 'caja', 'caja_id' => $cajaA->getKey(), 'sesion_caja_id' => $sesionA['id'],
                'fecha' => '2026-12-11', 'tipo_cambio' => '1', 'importe' => $movimiento['importe'],
                'clave_idempotencia' => $movimiento['clave'], 'descripcion' => $movimiento['descripcion'],
            ])->assertCreated();
        }

        [$empresaB, , $tokenB] = $this->prepararAdministrador('SESION-DETALLE-B');
        [$cajaB] = $this->prepararOrigen($empresaB, 'SESION-DETALLE-B');
        $sesionB = $this->solicitudConToken($tokenB)->postJson('/api/cajas/'.$cajaB->getKey().'/sesiones', [
            'importe_apertura' => '50.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $this->solicitudConToken($tokenB)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'caja', 'caja_id' => $cajaB->getKey(), 'sesion_caja_id' => $sesionB['id'],
            'fecha' => '2026-12-11', 'tipo_cambio' => '1', 'importe' => '9.00',
            'clave_idempotencia' => 'sesion-detalle-b-01', 'descripcion' => 'MOVIMIENTO PRIVADO B',
        ])->assertCreated();

        $detalle = $this->solicitudConToken($tokenA)
            ->getJson('/api/sesiones-caja/'.$sesionA['id'].'/movimientos?por_pagina=1&page=1')
            ->assertOk()
            ->assertJsonPath('movimientos_tesoreria.total', 3)
            ->assertJsonPath('movimientos_tesoreria.last_page', 3);
        $fila = $detalle->json('movimientos_tesoreria.data.0');
        $this->assertSame('100.00', $fila['importe']);
        $this->assertSame('apertura_caja', $fila['tipo']);
        $this->assertArrayNotHasKey('empresa_id', $fila);
        $this->assertArrayNotHasKey('cobro_id', $fila);
        $this->assertArrayNotHasKey('pago_id', $fila);
        $detalleCompleto = $this->solicitudConToken($tokenA)
            ->getJson('/api/sesiones-caja/'.$sesionA['id'].'/movimientos?por_pagina=100')
            ->assertOk();
        $this->assertSame(3, $detalleCompleto->json('movimientos_tesoreria.total'));
        $this->assertStringNotContainsString('MOVIMIENTO PRIVADO B', $detalleCompleto->getContent());

        $this->solicitudConToken($tokenA)
            ->getJson('/api/sesiones-caja/'.$sesionB['id'].'/movimientos')
            ->assertNotFound();
        $this->solicitudConToken($tokenA)
            ->getJson('/api/sesiones-caja/'.$sesionA['id'].'/movimientos?empresa_id='.$empresaB->getKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('empresa_id');

        $tokenSoloCaja = $this->tokenConPermisos($empresaA, 'lector caja detalle', ['caja.ver']);
        $this->solicitudConToken($tokenSoloCaja)
            ->get('/api/sesiones-caja/'.$sesionA['id'].'/movimientos/exportar')
            ->assertForbidden();
        $tokenSoloReportes = $this->tokenConPermisos($empresaA, 'exportador detalle', ['reportes.exportar']);
        $this->solicitudConToken($tokenSoloReportes)
            ->get('/api/sesiones-caja/'.$sesionA['id'].'/movimientos/exportar')
            ->assertForbidden();

        $csv = $this->solicitudConToken($tokenA)
            ->get('/api/sesiones-caja/'.$sesionA['id'].'/movimientos/exportar')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('fecha,tipo,sentido,moneda,importe,tipo_cambio,importe_moneda_base,descripcion', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('Ingreso de caja A', $csv);
        $this->assertStringNotContainsString('MOVIMIENTO PRIVADO B', $csv);
        $this->assertStringNotContainsString('empresa_id', $csv);

        $this->solicitudConToken($tokenA)
            ->getJson('/api/sesiones-caja/'.$sesionA['id'].'/movimientos/exportar?page=1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page');
    }

    public function test_reembolso_parcial_y_total_de_cobro_son_idempotentes_limitados_y_compensatorios(): void
    {
        [$empresa, , $token] = $this->prepararAdministrador('REEMBOLSO-COBRO');
        [$cuenta, $cuota] = $this->prepararCuentaPorCobrar($empresa, $token, 'REEMBOLSO-COBRO', '40.00');
        [$caja, $medio] = $this->prepararOrigen($empresa, 'REEMBOLSO-COBRO');
        $sesion = $this->solicitudConToken($token)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '100.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $datosCobro = $this->datosCobro(
            $cuenta, $cuota, $caja, $sesion['id'], $medio, '40.00', 'cobro-reembolso-0001', '10.00'
        );
        unset($datosCobro['aplicaciones']);
        $cobro = $this->solicitudConToken($token)->postJson('/api/cobros', $datosCobro)->assertCreated()->json('cobro');
        $datos = [
            'origen_tipo' => 'caja', 'caja_id' => $caja->getKey(), 'sesion_caja_id' => $sesion['id'],
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'importe' => '15.00',
            'clave_idempotencia' => 'reembolso-cobro-parcial-01', 'motivo' => 'Devolución de dinero.',
        ];

        $parcial = $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/reembolsos', $datos)
            ->assertCreated()
            ->assertJsonPath('reembolso.importe', '15.00')
            ->assertJsonPath('reembolso.movimiento.sentido', 'egreso');
        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/reembolsos', $datos)
            ->assertOk()
            ->assertJsonPath('reembolso.id', $parcial->json('reembolso.id'));
        $this->assertDatabaseCount('reembolsos_financieros', 1);
        $this->assertDatabaseHas('movimientos_tesoreria', [
            'reembolso_id' => $parcial->json('reembolso.id'), 'tipo' => 'reembolso_cobro', 'sentido' => 'egreso', 'importe' => '15.00',
        ]);

        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/reembolsos', [
            ...$datos, 'clave_idempotencia' => 'reembolso-cobro-excesivo-01', 'importe' => '25.01',
        ])->assertUnprocessable()->assertJsonValidationErrors('importe');
        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/revertir', [
            'origen_tipo' => 'caja', 'caja_id' => $caja->getKey(), 'sesion_caja_id' => $sesion['id'],
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'clave_idempotencia' => 'reversion-cobro-tras-reembolso',
            'motivo' => 'No duplicar la devolución.',
        ])->assertConflict();

        $total = $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/reembolsos', [
            ...$datos, 'clave_idempotencia' => 'reembolso-cobro-saldo-02', 'importe' => '25.00',
        ])->assertCreated()->json('reembolso');
        $this->assertDatabaseCount('reembolsos_financieros', 2);
        $this->solicitudConToken($token)->getJson('/api/cobros/'.$cobro['id'])
            ->assertOk()
            ->assertJsonPath('cobro.saldo_reembolsable', '0.00')
            ->assertJsonCount(2, 'cobro.reembolsos');
        $this->assertDatabaseHas('movimientos_tesoreria', [
            'reembolso_id' => $total['id'], 'tipo' => 'reembolso_cobro', 'sentido' => 'egreso', 'importe' => '25.00',
        ]);
    }

    public function test_reembolso_reabre_parcialmente_cuotas_liquidadas_y_conserva_la_trazabilidad(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('REEMBOLSO-APLICADO');
        [$cuentaCxC, $cuotaCxC] = $this->prepararCuentaPorCobrar($empresa, $token, 'REEMBOLSO-APLICADO', '10.00');
        [$cajaCxC, $medioCxC] = $this->prepararOrigen($empresa, 'REEMBOLSO-APLICADO-CXC');
        $sesionCxC = $this->solicitudConToken($token)->postJson('/api/cajas/'.$cajaCxC->getKey().'/sesiones', [
            'importe_apertura' => '100.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $cobro = $this->solicitudConToken($token)->postJson('/api/cobros', $this->datosCobro(
            $cuentaCxC, $cuotaCxC, $cajaCxC, $sesionCxC['id'], $medioCxC, '10.00', 'cobro-reembolso-aplicado', '10.00'
        ))->assertCreated()->json('cobro');
        $datosReembolsoCaja = [
            'origen_tipo' => 'caja', 'caja_id' => $cajaCxC->getKey(), 'sesion_caja_id' => $sesionCxC['id'],
            'fecha' => '2026-12-07', 'tipo_cambio' => '1', 'importe' => '4.00',
            'clave_idempotencia' => 'reembolso-aplicado-cxc', 'motivo' => 'Solicitud de reembolso.',
        ];

        $reembolsoCobro = $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/reembolsos', $datosReembolsoCaja)
            ->assertCreated()
            ->assertJsonPath('reembolso.importe', '4.00')
            ->assertJsonCount(1, 'reembolso.reversiones_aplicaciones_cobros')
            ->json('reembolso');
        $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/reembolsos', $datosReembolsoCaja)
            ->assertOk()->assertJsonPath('reembolso.id', $reembolsoCobro['id']);
        $this->solicitudConToken($token)->getJson('/api/cobros/'.$cobro['id'])
            ->assertOk()->assertJsonPath('cobro.saldo_reembolsable', '6.00');
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-cobrar/'.$cuentaCxC->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_cobrar.saldo_pendiente', '4.00');
        $this->assertDatabaseHas('reversiones_aplicaciones_cobros', [
            'empresa_id' => $empresa->getKey(), 'reembolso_id' => $reembolsoCobro['id'],
            'cobro_aplicacion_id' => $cobro['aplicaciones'][0]['id'], 'importe_operacion' => '4.00', 'importe_cuenta' => '4.00',
        ]);
        $reembolsoCobroFinal = $this->solicitudConToken($token)->postJson('/api/cobros/'.$cobro['id'].'/reembolsos', [
            ...$datosReembolsoCaja, 'importe' => '6.00', 'clave_idempotencia' => 'reembolso-aplicado-cxc-final',
        ])->assertCreated()->json('reembolso');
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-cobrar/'.$cuentaCxC->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_cobrar.saldo_pendiente', '10.00');
        $this->assertDatabaseHas('reversiones_aplicaciones_cobros', [
            'empresa_id' => $empresa->getKey(), 'reembolso_id' => $reembolsoCobroFinal['id'],
            'cobro_aplicacion_id' => $cobro['aplicaciones'][0]['id'], 'importe_operacion' => '6.00', 'importe_cuenta' => '6.00',
        ]);

        [$cuentaCxP, $cuotaCxP, $proveedor] = $this->prepararCuentaPorPagar($empresa, $usuario, $token, 'REEMBOLSO-APLICADO', '10.00');
        [$cajaCxP, $medioCxP] = $this->prepararOrigen($empresa, 'REEMBOLSO-APLICADO-CXP');
        $sesionCxP = $this->solicitudConToken($token)->postJson('/api/cajas/'.$cajaCxP->getKey().'/sesiones', [
            'importe_apertura' => '100.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $pago = $this->solicitudConToken($token)->postJson('/api/pagos', [
            'proveedor_id' => $proveedor->getKey(), 'origen_tipo' => 'caja', 'caja_id' => $cajaCxP->getKey(),
            'sesion_caja_id' => $sesionCxP['id'], 'medio_pago_id' => $medioCxP->getKey(), 'fecha' => '2026-12-07',
            'moneda' => 'PEN', 'tipo_cambio' => '1', 'importe_total' => '10.00', 'clave_idempotencia' => 'pago-reembolso-aplicado',
            'aplicaciones' => [[
                'cuenta_id' => $cuentaCxP->getKey(), 'cuota_id' => $cuotaCxP->getKey(),
                'importe_operacion' => '10.00', 'importe_cuenta' => '10.00',
            ]],
        ])->assertCreated()->json('pago');

        $reembolsoPago = $this->solicitudConToken($token)->postJson('/api/pagos/'.$pago['id'].'/reembolsos', [
            ...$datosReembolsoCaja,
            'caja_id' => $cajaCxP->getKey(), 'sesion_caja_id' => $sesionCxP['id'],
            'clave_idempotencia' => 'reembolso-aplicado-cxp',
        ])->assertCreated()
            ->assertJsonPath('reembolso.importe', '4.00')
            ->assertJsonCount(1, 'reembolso.reversiones_aplicaciones_pagos')
            ->json('reembolso');
        $this->solicitudConToken($token)->getJson('/api/pagos/'.$pago['id'])
            ->assertOk()->assertJsonPath('pago.saldo_reembolsable', '6.00');
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-pagar/'.$cuentaCxP->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_pagar.saldo_pendiente', '4.00');
        $this->assertDatabaseHas('reversiones_aplicaciones_pagos', [
            'empresa_id' => $empresa->getKey(), 'reembolso_id' => $reembolsoPago['id'],
            'pago_aplicacion_id' => $pago['aplicaciones'][0]['id'], 'importe_operacion' => '4.00', 'importe_cuenta' => '4.00',
        ]);
        $reembolsoPagoFinal = $this->solicitudConToken($token)->postJson('/api/pagos/'.$pago['id'].'/reembolsos', [
            ...$datosReembolsoCaja, 'caja_id' => $cajaCxP->getKey(), 'sesion_caja_id' => $sesionCxP['id'],
            'importe' => '6.00', 'clave_idempotencia' => 'reembolso-aplicado-cxp-final',
        ])->assertCreated()->json('reembolso');
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-pagar/'.$cuentaCxP->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_pagar.saldo_pendiente', '10.00');
        $this->assertDatabaseHas('reversiones_aplicaciones_pagos', [
            'empresa_id' => $empresa->getKey(), 'reembolso_id' => $reembolsoPagoFinal['id'],
            'pago_aplicacion_id' => $pago['aplicaciones'][0]['id'], 'importe_operacion' => '6.00', 'importe_cuenta' => '6.00',
        ]);
        $this->assertDatabaseCount('reembolsos_financieros', 4);
    }

    public function test_reembolso_de_pago_se_recibe_en_banco_y_no_se_confunde_con_devolucion_de_inventario(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('REEMBOLSO-PAGO');
        [$cuenta, , $proveedor] = $this->prepararCuentaPorPagar($empresa, $usuario, $token, 'REEMBOLSO-PAGO', '35.00');
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-REEMBOLSO-PAGO', 'nombre' => 'Banco prueba', 'entidad_financiera' => 'Banco prueba', 'moneda' => 'PEN', 'activo' => true,
        ]);
        $medio = $empresa->mediosPago()->create([
            'codigo' => 'TRF-REEMBOLSO-PAGO', 'nombre' => 'Transferencia', 'tipo' => 'transferencia', 'activo' => true,
        ]);
        $this->solicitudConToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-07', 'tipo_cambio' => '1',
            'importe' => '100.00', 'clave_idempotencia' => 'saldo-banco-reembolso-01', 'descripcion' => 'Saldo de prueba.',
        ])->assertCreated();
        $pago = $this->solicitudConToken($token)->postJson('/api/pagos', [
            'proveedor_id' => $proveedor->getKey(), 'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(),
            'medio_pago_id' => $medio->getKey(), 'fecha' => '2026-12-07', 'moneda' => 'PEN', 'tipo_cambio' => '1',
            'importe_total' => '35.00', 'clave_idempotencia' => 'pago-reembolso-proveedor-01',
        ])->assertCreated()->json('pago');

        $reembolso = $this->solicitudConToken($token)->postJson('/api/pagos/'.$pago['id'].'/reembolsos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-07', 'tipo_cambio' => '1',
            'importe' => '35.00', 'clave_idempotencia' => 'reembolso-pago-proveedor-01', 'motivo' => 'Ajuste de pago devuelto.',
        ])->assertCreated()->assertJsonPath('reembolso.movimiento.sentido', 'ingreso')->json('reembolso');

        $this->assertDatabaseHas('movimientos_tesoreria', [
            'reembolso_id' => $reembolso['id'], 'tipo' => 'reembolso_pago', 'sentido' => 'ingreso', 'importe' => '35.00',
        ]);
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-pagar/'.$cuenta->getKey())
            ->assertOk()->assertJsonPath('cuenta_por_pagar.saldo_pendiente', '35.00');
        $this->assertDatabaseCount('devoluciones_compra', 0);
    }

    public function test_reembolso_rechaza_operacion_de_otra_empresa_y_usuario_sin_permiso(): void
    {
        [$empresaA, , $tokenA] = $this->prepararAdministrador('REEMBOLSO-AISL-A');
        [$cuenta, $cuota] = $this->prepararCuentaPorCobrar($empresaA, $tokenA, 'REEMBOLSO-AISL-A', '10.00');
        [$caja, $medio] = $this->prepararOrigen($empresaA, 'REEMBOLSO-AISL-A');
        $sesion = $this->solicitudConToken($tokenA)->postJson('/api/cajas/'.$caja->getKey().'/sesiones', [
            'importe_apertura' => '50.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $cobroId = $this->solicitudConToken($tokenA)->postJson('/api/cobros', $this->datosCobro(
            $cuenta, $cuota, $caja, $sesion['id'], $medio, '10.00', 'cobro-reembolso-aisl-01', '10.00'
        ))->assertCreated()->json('cobro.id');
        [$empresaB, , $tokenB] = $this->prepararAdministrador('REEMBOLSO-AISL-B');
        [$cuentaB, $cuotaB] = $this->prepararCuentaPorCobrar($empresaB, $tokenB, 'REEMBOLSO-AISL-B', '10.00');
        [$cajaB, $medioB] = $this->prepararOrigen($empresaB, 'REEMBOLSO-AISL-B');
        $sesionB = $this->solicitudConToken($tokenB)->postJson('/api/cajas/'.$cajaB->getKey().'/sesiones', [
            'importe_apertura' => '50.00', 'tipo_cambio' => '1',
        ])->assertCreated()->json('sesion_caja');
        $cobroB = $this->solicitudConToken($tokenB)->postJson('/api/cobros', $this->datosCobro(
            $cuentaB, $cuotaB, $cajaB, $sesionB['id'], $medioB, '10.00', 'cobro-reembolso-aisl-02', '10.00'
        ))->assertCreated()->json('cobro.id');
        $payload = [
            'origen_tipo' => 'caja', 'caja_id' => $caja->getKey(), 'sesion_caja_id' => $sesion['id'], 'fecha' => '2026-12-07',
            'tipo_cambio' => '1', 'importe' => '1.00', 'clave_idempotencia' => 'reembolso-aislamiento-01', 'motivo' => 'Prueba aislada.',
        ];

        $this->solicitudConToken($tokenA)->postJson('/api/cobros/'.$cobroB.'/reembolsos', $payload)->assertNotFound();
        $this->assertDatabaseCount('reembolsos_financieros', 0);
        $sinPermiso = $this->tokenConPermisos($empresaA, 'solo lectura reembolso', ['cuentas_por_cobrar.ver', 'caja.ver']);
        $this->solicitudConToken($sinPermiso)->postJson('/api/cobros/'.$cobroId.'/reembolsos', $payload)->assertForbidden();
        $this->assertDatabaseCount('reembolsos_financieros', 0);
    }

    private function prepararAdministrador(string $prefijo): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa tesorería '.$prefijo.' '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $token = $usuario->createToken('tesoreria-'.$prefijo);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return [$empresa, $usuario, $token->plainTextToken];
    }

    /** @param list<string> $nombresPermisos */
    private function tokenConPermisos(Empresa $empresa, string $nombreRol, array $nombresPermisos): string
    {
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'legado', 'activo' => true]);
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($empresa->getKey());
        $permisos = array_map(fn (string $nombre): Permission => Permission::findOrCreate($nombre, 'web'), $nombresPermisos);
        $rol = Role::create([
            'name' => $nombreRol.' '.$empresa->getKey(),
            'guard_name' => 'web',
            'empresa_id' => $empresa->getKey(),
        ]);
        $rol->syncPermissions($permisos);
        $usuario->assignRole($rol);
        $usuario->unsetRelation('roles')->unsetRelation('permissions');
        $token = $usuario->createToken($nombreRol);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();
        $registrar->setPermissionsTeamId(null);

        return $token->plainTextToken;
    }

    private function prepararOrigen(Empresa $empresa, string $prefijo): array
    {
        $caja = $empresa->cajas()->create([
            'codigo' => 'CAJ-'.$prefijo,
            'nombre' => 'Caja '.$prefijo,
            'moneda' => 'PEN',
            'activo' => true,
        ]);
        $medio = $empresa->mediosPago()->create([
            'codigo' => 'EFE-'.$prefijo,
            'nombre' => 'Efectivo',
            'tipo' => 'efectivo',
            'activo' => true,
        ]);

        return [$caja, $medio];
    }

    private function prepararCuentaPorCobrar(Empresa $empresa, string $token, string $prefijo, string $total, ?Tercero $cliente = null): array
    {
        $cliente ??= $empresa->terceros()->create([
            'tipo_documento' => 'RUC', 'numero_documento' => 'CXC-'.$this->documento++, 'razon_social' => 'Cliente '.$prefijo, 'es_cliente' => true, 'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create(['codigo' => 'UND-'.$prefijo, 'descripcion' => 'Unidad', 'simbolo' => 'und', 'activo' => true]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->getKey(), 'codigo' => 'PROD-'.$prefijo, 'nombre' => 'Producto '.$prefijo,
            'tipo' => 'producto', 'precio_venta' => $total, 'controla_existencias' => true, 'activo' => true,
        ]);
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-'.$prefijo, 'nombre' => 'Almacén '.$prefijo, 'activo' => true]);
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->getKey(), 'producto_id' => $producto->getKey(), 'cantidad' => '1', 'costo_unitario' => '5.00',
        ])->assertCreated();
        $pedidoResponse = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'tercero_id' => $cliente->getKey(), 'fecha' => '2026-12-07', 'condicion_pago' => 'contado',
            'detalles' => [['producto_id' => $producto->getKey(), 'cantidad' => '1']],
        ])->assertCreated();
        $pedidoId = $pedidoResponse->json('pedido.id');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/aprobar')->assertOk();
        $pedido = PedidoVenta::query()->with('detalles')->findOrFail($pedidoId);
        $detalle = $pedido->detalles->firstOrFail();
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/despachos', [
            'numero' => 'DESP-'.$prefijo, 'almacen_id' => $almacen->getKey(), 'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->getKey(), 'cantidad' => '1']],
        ])->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/documentos-financieros/confirmar', [
            'idempotency_key' => 'doc-fin-'.$prefijo.'-'.$this->documento++,
            'fecha' => '2026-12-07',
            'condicion_pago' => 'contado',
            'detalles' => [['pedido_venta_detalle_id' => $detalle->getKey(), 'cantidad' => '1']],
        ])->assertCreated();
        $cuenta = $empresa->cuentasPorCobrar()->with('cuotas')->latest('id')->firstOrFail();

        return [$cuenta, $cuenta->cuotas->firstOrFail()];
    }

    private function prepararCuentaPorPagar(
        Empresa $empresa,
        User $usuario,
        string $token,
        string $prefijo,
        string $total,
        ?Tercero $proveedor = null,
        array $opcionesFactura = [],
    ): array {
        $proveedor ??= $empresa->terceros()->create([
            'tipo_documento' => 'RUC', 'numero_documento' => 'CXP-'.$this->documento++, 'razon_social' => 'Proveedor '.$prefijo, 'es_proveedor' => true, 'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create(['codigo' => 'UND-P-'.$prefijo, 'descripcion' => 'Unidad', 'simbolo' => 'und', 'activo' => true]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->getKey(), 'codigo' => 'PROD-P-'.$prefijo, 'nombre' => 'Producto '.$prefijo,
            'tipo' => 'producto', 'precio_venta' => $total, 'controla_existencias' => true, 'activo' => true,
        ]);
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-P-'.$prefijo, 'nombre' => 'Almacén '.$prefijo, 'activo' => true]);
        $compras = app(CompraService::class);
        $orden = $compras->crear($empresa, $usuario, [
            'tercero_id' => $proveedor->getKey(), 'numero' => 'OC-'.$prefijo, 'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->getKey(), 'cantidad' => '1', 'precio_unitario' => $total]],
        ]);
        $compras->aprobar($empresa, $usuario, (int) $orden->getKey());
        $detalle = $orden->detalles()->firstOrFail();
        $recepcion = $compras->registrarRecepcion($empresa, $usuario, (int) $orden->getKey(), [
            'numero' => 'REC-'.$prefijo, 'almacen_id' => $almacen->getKey(), 'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->getKey(), 'cantidad' => '1', 'costo_unitario' => $total]],
        ]);
        $recepcionDetalle = $recepcion->detalles()->firstOrFail();
        $monedaFactura = $opcionesFactura['moneda'] ?? 'PEN';
        $tipoCambioFactura = $opcionesFactura['tipo_cambio'] ?? '1';
        $importeFactura = $opcionesFactura['importe'] ?? $total;
        $factura = $this->solicitudConToken($token)->postJson('/api/facturas-proveedor', [
            'proveedor_id' => $proveedor->getKey(), 'orden_compra_id' => $orden->getKey(),
            'documento_tipo' => '01', 'documento_serie' => 'F001', 'documento_numero' => 'F-'.$prefijo,
            'fecha_documento' => '2026-12-07', 'moneda' => $monedaFactura, 'tipo_cambio' => $tipoCambioFactura,
            'condicion_pago' => 'contado', 'total' => $importeFactura,
            'detalles' => [[
                'recepcion_compra_id' => $recepcion->getKey(), 'compra_detalle_id' => $recepcionDetalle->compra_detalle_id,
                'cantidad' => '1', 'importe' => $importeFactura,
            ]],
        ])->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/facturas-proveedor/'.$factura->json('factura.id').'/confirmar')->assertCreated();
        $cuenta = CuentaPorPagar::query()->with('cuotas')->latest('id')->firstOrFail();

        return [$cuenta, $cuenta->cuotas->firstOrFail(), $proveedor];
    }

    private function datosCobro(CuentaPorCobrar $cuenta, $cuota, Caja $caja, int $sesionId, MedioPago $medio, string $total, string $clave, string $importeCuenta): array
    {
        return [
            'cliente_id' => $cuenta->tercero_id,
            'origen_tipo' => 'caja',
            'caja_id' => $caja->getKey(),
            'sesion_caja_id' => $sesionId,
            'medio_pago_id' => $medio->getKey(),
            'fecha' => '2026-12-07',
            'moneda' => 'PEN',
            'tipo_cambio' => '1',
            'importe_total' => $total,
            'clave_idempotencia' => $clave,
            'aplicaciones' => [[
                'cuenta_id' => $cuenta->getKey(),
                'cuota_id' => $cuota->getKey(),
                'importe_operacion' => $importeCuenta,
                'importe_cuenta' => $importeCuenta,
            ]],
        ];
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
