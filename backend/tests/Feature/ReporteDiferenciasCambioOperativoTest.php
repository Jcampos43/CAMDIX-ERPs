<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\CompraService;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ReporteDiferenciasCambioOperativoTest extends TestCase
{
    use RefreshDatabase;

    private static int $documento = 97000000000;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);

        $ruta = 'api/reportes/diferencias-cambio-operativas';
        $registrada = collect(Route::getRoutes())->contains(
            static fn ($route): bool => $route->uri() === $ruta,
        );

        if (! $registrada) {
            Route::prefix('api')
                ->middleware(['auth:sanctum', 'empresa.contexto'])
                ->group(require base_path('routes/reportes_diferencias_cambio_operativo.php'));
        }
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_transferencias_y_reversiones_se_paginan_aislan_y_filtran_por_permisos_de_origen(): void
    {
        [$empresaA, $usuarioA, $tokenA] = $this->crearEmpresa('FX-REP-A');
        [$empresaB, $usuarioB, $tokenB] = $this->crearEmpresa('FX-REP-B');
        $bancoA = $empresaA->cuentasBancarias()->create([
            'codigo' => 'BCO-FX-A', 'nombre' => 'Banco FX A', 'entidad_financiera' => 'Banco prueba', 'moneda' => 'USD', 'activo' => true,
        ]);
        $bancoB = $empresaB->cuentasBancarias()->create([
            'codigo' => 'BCO-FX-B', 'nombre' => 'Banco FX B', 'entidad_financiera' => 'Banco prueba', 'moneda' => 'USD', 'activo' => true,
        ]);

        $transferenciaId = $this->insertarTransferencia($empresaA, $usuarioA, $bancoA->getKey(), 'fx-transfer-a', '2026-12-20', '1.25');
        $reversionId = $this->insertarReversionTransferencia($empresaA, $usuarioA, $bancoA->getKey(), $transferenciaId, 'fx-reversal-a', '2026-12-21', '-1.25');
        $transferenciaAjena = $this->insertarTransferencia($empresaB, $usuarioB, $bancoB->getKey(), 'fx-transfer-b', '2026-12-20', '9.99');

        $pagina = $this->conToken($tokenA)
            ->getJson('/api/reportes/diferencias-cambio-operativas?desde=2026-12-20&hasta=2026-12-21&pagina=1&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.clasificacion', 'operativa_no_contable')
            ->assertJsonPath('reporte.eventos.total', 2)
            ->assertJsonPath('reporte.eventos.last_page', 2)
            ->assertJsonPath('reporte.eventos.data.0.id', $reversionId)
            ->assertJsonPath('reporte.eventos.data.0.origen_id', $transferenciaId);
        $this->assertStringNotContainsString('9.99', $pagina->getContent());

        $paginaSiguiente = $this->conToken($tokenA)
            ->getJson('/api/reportes/diferencias-cambio-operativas?desde=2026-12-20&hasta=2026-12-21&pagina=2&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.eventos.data.0.id', $transferenciaId);
        $this->assertStringNotContainsString('9.99', $paginaSiguiente->getContent());

        $csv = $this->conToken($tokenA)
            ->get('/api/reportes/diferencias-cambio-operativas/exportar?desde=2026-12-20&hasta=2026-12-21')
            ->assertOk()
            ->assertHeader('X-Report-Classification', 'operativa-no-contable')
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString((string) $transferenciaId, $csv);
        $this->assertStringContainsString((string) $reversionId, $csv);
        $this->assertStringNotContainsString('9.99', $csv);

        $soloCaja = $this->tokenConPermisos($empresaA, 'fx-solo-caja', ['reportes.ver', 'reportes.exportar', 'caja.ver']);
        $this->conToken($soloCaja)
            ->getJson('/api/reportes/diferencias-cambio-operativas?desde=2026-12-20&hasta=2026-12-21')
            ->assertOk()
            ->assertJsonPath('reporte.eventos.total', 0);
        $this->conToken($soloCaja)
            ->get('/api/reportes/diferencias-cambio-operativas/exportar?desde=2026-12-20&hasta=2026-12-21')
            ->assertOk()
            ->assertDontSee((string) $transferenciaId);

        $sinFuente = $this->tokenConPermisos($empresaA, 'fx-sin-fuente', ['reportes.ver', 'reportes.exportar']);
        $this->conToken($sinFuente)
            ->getJson('/api/reportes/diferencias-cambio-operativas?desde=2026-12-20&hasta=2026-12-21')
            ->assertForbidden();
        $sinReportes = $this->tokenConPermisos($empresaA, 'fx-sin-reportes', ['bancos.ver']);
        $this->conToken($sinReportes)
            ->getJson('/api/reportes/diferencias-cambio-operativas?desde=2026-12-20&hasta=2026-12-21')
            ->assertForbidden();
        $soloExportar = $this->tokenConPermisos($empresaA, 'fx-exportar', ['reportes.exportar', 'bancos.ver']);
        $this->conToken($soloExportar)
            ->getJson('/api/reportes/diferencias-cambio-operativas?desde=2026-12-20&hasta=2026-12-21')
            ->assertForbidden();
        $this->conToken($soloExportar)
            ->get('/api/reportes/diferencias-cambio-operativas/exportar?desde=2026-12-20&hasta=2026-12-21')
            ->assertOk();
        $this->conToken($sinFuente)
            ->get('/api/reportes/diferencias-cambio-operativas/exportar?desde=2026-12-20&hasta=2026-12-21')
            ->assertForbidden();
        $this->conToken($tokenA)
            ->getJson('/api/reportes/diferencias-cambio-operativas?empresa_id='.$empresaB->getKey().'&desde=2026-12-20&hasta=2026-12-21')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('empresa_id');
        $this->flushHeaders();
        Auth::forgetGuards();
        $this->getJson('/api/reportes/diferencias-cambio-operativas?desde=2026-12-20&hasta=2026-12-21')->assertUnauthorized();
        $this->conToken($tokenA)
            ->getJson('/api/reportes/diferencias-cambio-operativas?desde=2026-12-20&hasta=2027-12-22')
            ->assertUnprocessable();
    }

    public function test_aplicacion_y_reversion_de_cxc_son_eventos_separados_y_requieren_permiso_de_cartera(): void
    {
        [$empresa, , $token] = $this->crearEmpresa('FX-CXC');
        [$clienteId, $cuentaId, $cuotaId] = $this->crearCuentaPorCobrar($empresa, $token, 'FX-CXC');
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-FX-CXC', 'nombre' => 'Banco USD FX CxC', 'entidad_financiera' => 'Banco prueba', 'moneda' => 'USD', 'activo' => true,
        ]);
        $medio = $empresa->mediosPago()->create([
            'codigo' => 'TRF-FX-CXC', 'nombre' => 'Transferencia USD', 'tipo' => 'transferencia', 'activo' => true,
        ]);
        $this->conToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-20',
            'tipo_cambio' => '3.90', 'importe' => '100.00', 'clave_idempotencia' => 'fx-cxc-fondo',
            'descripcion' => 'Fondos ficticios de prueba del reporte.',
        ])->assertCreated();

        $cobro = $this->conToken($token)->postJson('/api/cobros', [
            'cliente_id' => $clienteId,
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'medio_pago_id' => $medio->getKey(),
            'fecha' => '2026-12-20',
            'moneda' => 'USD',
            'tipo_cambio' => '3.90',
            'importe_total' => '10.00',
            'clave_idempotencia' => 'fx-cxc-cobro',
            'aplicaciones' => [[
                'cuenta_id' => $cuentaId,
                'cuota_id' => $cuotaId,
                'importe_operacion' => '10.00',
                'importe_cuenta' => '38.00',
            ]],
        ])->assertCreated()->assertJsonPath('cobro.aplicaciones.0.diferencia_cambio', '1.00')->json('cobro');

        $this->conToken($token)->postJson('/api/cobros/'.$cobro['id'].'/reembolsos', [
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'fecha' => '2026-12-21',
            'tipo_cambio' => '4.00',
            'importe' => '10.00',
            'clave_idempotencia' => 'fx-cxc-reembolso',
            'motivo' => 'Reversión ficticia para probar el reporte operativo.',
        ])->assertCreated();
        $this->assertDatabaseCount('reversiones_aplicaciones_cobros', 1);
        $this->assertDatabaseHas('reversiones_aplicaciones_cobros', [
            'empresa_id' => $empresa->getKey(), 'cobro_aplicacion_id' => $cobro['aplicaciones'][0]['id'], 'diferencia_cambio' => '1.00',
        ]);

        $soloCxc = $this->tokenConPermisos($empresa, 'fx-cxc-lector', ['reportes.ver', 'reportes.exportar', 'cuentas_por_cobrar.ver']);
        $respuesta = $this->conToken($soloCxc)
            ->getJson('/api/reportes/diferencias-cambio-operativas?desde=2026-12-20&hasta=2026-12-21&por_pagina=100')
            ->assertOk()
            ->assertJsonPath('reporte.clasificacion', 'operativa_no_contable')
            ->assertJsonPath('reporte.eventos.total', 2);
        $eventos = $respuesta->json('reporte.eventos.data');
        $this->assertSame(['reversion_aplicacion_cobro', 'aplicacion_cobro'], array_column($eventos, 'fuente'));
        $this->assertSame($eventos[1]['id'], $eventos[0]['origen_id']);

        $soloCxp = $this->tokenConPermisos($empresa, 'fx-solo-cxp', ['reportes.ver', 'reportes.exportar', 'cuentas_por_pagar.ver']);
        $this->conToken($soloCxp)
            ->getJson('/api/reportes/diferencias-cambio-operativas?desde=2026-12-20&hasta=2026-12-21')
            ->assertOk()
            ->assertJsonPath('reporte.eventos.total', 0);
        $csv = $this->conToken($soloCxp)
            ->get('/api/reportes/diferencias-cambio-operativas/exportar?desde=2026-12-20&hasta=2026-12-21')
            ->assertOk()
            ->streamedContent();
        $this->assertStringNotContainsString((string) $cobro['aplicaciones'][0]['id'], $csv);
    }

    public function test_aplicacion_y_reversion_de_cxp_solo_se_muestran_con_permiso_de_cxp(): void
    {
        [$empresa, $usuario, $token] = $this->crearEmpresa('FX-CXP');
        [$proveedorId, $cuentaId, $cuotaId] = $this->crearCuentaPorPagar($empresa, $usuario, $token, 'FX-CXP');
        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-FX-CXP', 'nombre' => 'Banco USD FX CxP', 'entidad_financiera' => 'Banco prueba', 'moneda' => 'USD', 'activo' => true,
        ]);
        $medio = $empresa->mediosPago()->create([
            'codigo' => 'TRF-FX-CXP', 'nombre' => 'Transferencia USD', 'tipo' => 'transferencia', 'activo' => true,
        ]);
        $this->conToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(), 'fecha' => '2026-12-20',
            'tipo_cambio' => '3.90', 'importe' => '100.00', 'clave_idempotencia' => 'fx-cxp-fondo',
            'descripcion' => 'Fondos ficticios de prueba del reporte.',
        ])->assertCreated();

        $pago = $this->conToken($token)->postJson('/api/pagos', [
            'proveedor_id' => $proveedorId,
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'medio_pago_id' => $medio->getKey(),
            'fecha' => '2026-12-20',
            'moneda' => 'USD',
            'tipo_cambio' => '3.90',
            'importe_total' => '10.00',
            'clave_idempotencia' => 'fx-cxp-pago',
            'aplicaciones' => [[
                'cuenta_id' => $cuentaId,
                'cuota_id' => $cuotaId,
                'importe_operacion' => '10.00',
                'importe_cuenta' => '38.00',
            ]],
        ])->assertCreated()->assertJsonPath('pago.aplicaciones.0.diferencia_cambio', '1.00')->json('pago');

        $this->conToken($token)->postJson('/api/pagos/'.$pago['id'].'/reembolsos', [
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'fecha' => '2026-12-21',
            'tipo_cambio' => '4.00',
            'importe' => '10.00',
            'clave_idempotencia' => 'fx-cxp-reembolso',
            'motivo' => 'Reversión ficticia para probar el reporte operativo.',
        ])->assertCreated();

        $soloCxp = $this->tokenConPermisos($empresa, 'fx-cxp-lector-principal', ['reportes.ver', 'reportes.exportar', 'cuentas_por_pagar.ver']);
        $respuesta = $this->conToken($soloCxp)
            ->getJson('/api/reportes/diferencias-cambio-operativas?desde=2026-12-20&hasta=2026-12-21&por_pagina=100')
            ->assertOk()
            ->assertJsonPath('reporte.eventos.total', 2);
        $eventos = $respuesta->json('reporte.eventos.data');
        $this->assertSame(['reversion_aplicacion_pago', 'aplicacion_pago'], array_column($eventos, 'fuente'));
        $this->assertSame($eventos[1]['id'], $eventos[0]['origen_id']);

        $soloCxc = $this->tokenConPermisos($empresa, 'fx-solo-cxc-sin-cxp', ['reportes.ver', 'cuentas_por_cobrar.ver']);
        $this->conToken($soloCxc)
            ->getJson('/api/reportes/diferencias-cambio-operativas?desde=2026-12-20&hasta=2026-12-21')
            ->assertOk()
            ->assertJsonPath('reporte.eventos.total', 0);
    }

    /** @return array{int, int, int} */
    private function crearCuentaPorCobrar(Empresa $empresa, string $token, string $prefijo): array
    {
        $cliente = $empresa->terceros()->create([
            'tipo_documento' => 'RUC', 'numero_documento' => 'RUC-'.$prefijo,
            'razon_social' => 'Cliente '.$prefijo, 'es_cliente' => true, 'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-'.$prefijo, 'descripcion' => 'Unidad', 'simbolo' => 'und', 'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->getKey(), 'codigo' => 'PROD-'.$prefijo,
            'nombre' => 'Producto '.$prefijo, 'tipo' => 'producto', 'precio_venta' => '100.00',
            'controla_existencias' => true, 'activo' => true,
        ]);
        $almacen = $empresa->almacenes()->create([
            'codigo' => 'ALM-'.$prefijo, 'nombre' => 'Almacén '.$prefijo, 'activo' => true,
        ]);
        $this->conToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->getKey(), 'producto_id' => $producto->getKey(),
            'cantidad' => '2', 'costo_unitario' => '5.00', 'referencia' => 'Apertura ficticia '.$prefijo,
        ])->assertCreated();
        $pedido = $this->conToken($token)->postJson('/api/ventas', [
            'tercero_id' => $cliente->getKey(), 'fecha' => '2026-12-19',
            'detalles' => [['producto_id' => $producto->getKey(), 'cantidad' => '1']],
        ])->assertCreated()->json('pedido');
        $this->conToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();
        $detalle = $pedido['detalles'][0];
        $this->conToken($token)->postJson('/api/ventas/'.$pedido['id'].'/despachos', [
            'numero' => 'DES-'.$prefijo, 'almacen_id' => $almacen->getKey(), 'fecha' => '2026-12-19',
            'detalles' => [['detalle_id' => $detalle['id'], 'cantidad' => '1']],
        ])->assertCreated();
        $this->conToken($token)->postJson('/api/ventas/'.$pedido['id'].'/documentos-financieros/confirmar', [
            'idempotency_key' => 'doc-fx-'.$prefijo, 'fecha' => '2026-12-19', 'condicion_pago' => 'credito',
            'cuotas' => [['fecha_vencimiento' => '2027-01-19', 'porcentaje' => '100.0000']],
            'detalles' => [['pedido_venta_detalle_id' => $detalle['id'], 'cantidad' => '1']],
        ])->assertCreated();

        $cuenta = DB::table('cuentas_por_cobrar')->where('empresa_id', $empresa->getKey())->latest('id')->firstOrFail();
        $cuota = DB::table('cuentas_por_cobrar_cuotas')
            ->where('empresa_id', $empresa->getKey())->where('cuenta_por_cobrar_id', $cuenta->id)->firstOrFail();

        return [(int) $cliente->getKey(), (int) $cuenta->id, (int) $cuota->id];
    }

    /** @return array{int, int, int} */
    private function crearCuentaPorPagar(Empresa $empresa, User $usuario, string $token, string $prefijo): array
    {
        $proveedor = $empresa->terceros()->create([
            'tipo_documento' => 'RUC', 'numero_documento' => 'RUC-'.$prefijo,
            'razon_social' => 'Proveedor '.$prefijo, 'es_proveedor' => true, 'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-'.$prefijo, 'descripcion' => 'Unidad', 'simbolo' => 'und', 'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->getKey(), 'codigo' => 'PROD-'.$prefijo,
            'nombre' => 'Producto '.$prefijo, 'tipo' => 'producto', 'precio_venta' => '100.00',
            'controla_existencias' => true, 'activo' => true,
        ]);
        $almacen = $empresa->almacenes()->create([
            'codigo' => 'ALM-'.$prefijo, 'nombre' => 'Almacén '.$prefijo, 'activo' => true,
        ]);
        $compras = app(CompraService::class);
        $orden = $compras->crear($empresa, $usuario, [
            'tercero_id' => $proveedor->getKey(), 'numero' => 'OC-'.$prefijo, 'fecha' => '2026-12-19',
            'detalles' => [['producto_id' => $producto->getKey(), 'cantidad' => '1', 'precio_unitario' => '100.00']],
        ]);
        $compras->aprobar($empresa, $usuario, (int) $orden->getKey());
        $detalle = $orden->detalles()->firstOrFail();
        $recepcion = $compras->registrarRecepcion($empresa, $usuario, (int) $orden->getKey(), [
            'numero' => 'REC-'.$prefijo, 'almacen_id' => $almacen->getKey(), 'fecha' => '2026-12-19',
            'detalles' => [['detalle_id' => $detalle->getKey(), 'cantidad' => '1', 'costo_unitario' => '100.00']],
        ]);
        $detalleRecepcion = $recepcion->detalles()->firstOrFail();
        $factura = $this->conToken($token)->postJson('/api/facturas-proveedor', [
            'proveedor_id' => $proveedor->getKey(),
            'orden_compra_id' => $orden->getKey(),
            'documento_tipo' => '01',
            'documento_serie' => 'F001',
            'documento_numero' => 'F-'.$prefijo,
            'fecha_documento' => '2026-12-19',
            'moneda' => 'PEN',
            'condicion_pago' => 'credito',
            'total' => '100.00',
            'cuotas' => [['fecha_vencimiento' => '2027-01-19', 'porcentaje' => '100.0000']],
            'detalles' => [[
                'recepcion_compra_id' => $recepcion->getKey(),
                'compra_detalle_id' => $detalleRecepcion->compra_detalle_id,
                'cantidad' => '1',
                'importe' => '100.00',
            ]],
        ])->assertCreated();
        $this->conToken($token)->postJson('/api/facturas-proveedor/'.$factura->json('factura.id').'/confirmar')->assertCreated();

        $cuenta = DB::table('cuentas_por_pagar')->where('empresa_id', $empresa->getKey())->latest('id')->firstOrFail();
        $cuota = DB::table('cuenta_por_pagar_cuotas')
            ->where('empresa_id', $empresa->getKey())->where('cuenta_por_pagar_id', $cuenta->id)->firstOrFail();

        return [(int) $proveedor->getKey(), (int) $cuenta->id, (int) $cuota->id];
    }

    private function insertarTransferencia(Empresa $empresa, User $usuario, int $bancoId, string $clave, string $fecha, string $diferencia): int
    {
        return (int) DB::table('transferencias_tesoreria')->insertGetId([
            'empresa_id' => $empresa->getKey(),
            'caja_origen_id' => null,
            'sesion_caja_origen_id' => null,
            'cuenta_bancaria_origen_id' => $bancoId,
            'caja_destino_id' => null,
            'sesion_caja_destino_id' => null,
            'cuenta_bancaria_destino_id' => $bancoId,
            'usuario_registra_id' => $usuario->getKey(),
            'fecha' => $fecha,
            'moneda' => 'USD',
            'tipo_cambio' => '3.8000000000',
            'importe' => '10.00',
            'importe_moneda_base' => '38.00',
            'clave_idempotencia' => $clave,
            'solicitud_hash' => hash('sha256', $clave),
            'descripcion' => 'Evento ficticio del reporte operativo.',
            'created_at' => now(),
            'updated_at' => now(),
            'moneda_destino' => 'PEN',
            'importe_destino' => '39.25',
            'tipo_cambio_destino' => '1.0000000000',
            'importe_destino_moneda_base' => '39.25',
            'tipo_cambio_conversion' => '0.2631578947',
            'diferencia_cambio' => $diferencia,
        ]);
    }

    private function insertarReversionTransferencia(Empresa $empresa, User $usuario, int $bancoId, int $transferenciaId, string $clave, string $fecha, string $diferencia): int
    {
        return (int) DB::table('reversiones_transferencias_tesoreria')->insertGetId([
            'empresa_id' => $empresa->getKey(),
            'transferencia_id' => $transferenciaId,
            'caja_origen_id' => null,
            'sesion_caja_origen_id' => null,
            'cuenta_bancaria_origen_id' => $bancoId,
            'caja_destino_id' => null,
            'sesion_caja_destino_id' => null,
            'cuenta_bancaria_destino_id' => $bancoId,
            'usuario_registra_id' => $usuario->getKey(),
            'fecha' => $fecha,
            'tipo_cambio' => '3.8000000000',
            'importe' => '10.00',
            'importe_moneda_base' => '38.00',
            'clave_idempotencia' => $clave,
            'solicitud_hash' => hash('sha256', $clave),
            'revertido_at' => now(),
            'motivo' => 'Reversión ficticia para prueba del reporte.',
            'created_at' => now(),
            'updated_at' => now(),
            'moneda' => 'PEN',
            'moneda_destino' => 'USD',
            'importe_destino' => '10.00',
            'tipo_cambio_destino' => '3.8000000000',
            'importe_destino_moneda_base' => '38.00',
            'tipo_cambio_conversion' => '1.0000000000',
            'diferencia_cambio' => $diferencia,
        ]);
    }

    /** @return array{Empresa, User, string} */
    private function crearEmpresa(string $prefijo): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa '.$prefijo,
            'numero_documento' => (string) self::$documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $token = $usuario->createToken('reporte-'.$prefijo);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return [$empresa, $usuario, $token->plainTextToken];
    }

    /** @param list<string> $permisos */
    private function tokenConPermisos(Empresa $empresa, string $nombreRol, array $permisos): string
    {
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'usuario', 'activo' => true]);
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($empresa->getKey());
        $rol = Role::query()->create([
            'name' => $nombreRol.'-'.$empresa->getKey(),
            'guard_name' => 'web',
            'empresa_id' => $empresa->getKey(),
        ]);
        $rol->syncPermissions(array_map(
            static fn (string $permiso): Permission => Permission::findOrCreate($permiso, 'web'),
            $permisos,
        ));
        $usuario->assignRole($rol);
        $usuario->unsetRelation('roles')->unsetRelation('permissions');
        $token = $usuario->createToken($nombreRol);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();
        $registrar->setPermissionsTeamId(null);

        return $token->plainTextToken;
    }

    private function conToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
