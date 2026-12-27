<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ReportesApiTest extends TestCase
{
    use RefreshDatabase;

    private static int $documento = 93800000000;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_resumen_ventas_inventario_y_exportacion_se_aislan_por_empresa(): void
    {
        [$empresaA, $tokenA] = $this->registrarVentaDespachada('REPORTE-A', '2', '3.00');
        [$empresaB, $tokenB] = $this->registrarVentaDespachada('REPORTE-B', '5', '2.00');

        $this->conToken($tokenA)->getJson('/api/reportes/resumen?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('reporte.moneda_base', 'PEN')
            ->assertJsonPath('reporte.ventas_despachadas.cantidad_despachos', 1)
            ->assertJsonPath('reporte.ventas_despachadas.ingresos_moneda_base', '20.0000000000')
            ->assertJsonPath('reporte.ventas_despachadas.costo_moneda_base', '6.0000000000')
            ->assertJsonPath('reporte.ventas_despachadas.utilidad_bruta_estimada_moneda_base', '14.0000000000');

        $this->conToken($tokenA)->getJson('/api/reportes/ventas?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('reporte.por_dia.0.importe', '20.0000000000')
            ->assertJsonPath('reporte.productos_mas_vendidos.0.codigo', 'SKU-REPORTE-A');

        $this->conToken($tokenA)->getJson('/api/reportes/inventario')
            ->assertOk()
            ->assertJsonPath('reporte.resumen.cantidad_unidades', '8.000000')
            ->assertJsonPath('reporte.resumen.valoracion_moneda_base', '24.0000000000')
            ->assertJsonPath('reporte.existencias.datos.0.producto', 'Producto REPORTE-A');

        DB::table('productos')->where('empresa_id', $empresaA->id)->where('codigo', 'SKU-REPORTE-A')->update([
            'codigo' => "\t＝HYPERLINK(\"https://example.invalid\")",
            'nombre' => "\u{00A0}=HYPERLINK(\"https://example.invalid\")",
        ]);
        $inventarioCsv = $this->conToken($tokenA)->get('/api/reportes/inventario/exportar')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringContainsString("'\t＝HYPERLINK", $inventarioCsv);
        $this->assertStringContainsString("'\u{00A0}=HYPERLINK", $inventarioCsv);
        $this->assertStringNotContainsString('SKU-REPORTE-B', $inventarioCsv);
        $this->conToken($tokenA)->getJson('/api/reportes/inventario?empresa_id='.$empresaA->id)->assertUnprocessable();
        $this->conToken($tokenA)->getJson('/api/reportes/inventario/exportar?empresa_id='.$empresaA->id)->assertUnprocessable();
        $this->conToken($tokenA)->getJson('/api/reportes/resumen?desde=2026-12-07&hasta=2026-12-07&empresa_id='.$empresaA->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->conToken($tokenA)->getJson('/api/reportes/ventas?desde=2026-12-07&hasta=2026-12-07&empresa_id='.$empresaA->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->conToken($tokenA)->getJson('/api/reportes/ventas/exportar?desde=2026-12-07&hasta=2026-12-07&empresa_id='.$empresaB->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $csv = $this->conToken($tokenA)->get('/api/reportes/ventas/exportar?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('SKU-REPORTE-A', $csv);
        $this->assertStringNotContainsString('SKU-REPORTE-B', $csv);

        DB::table('pedido_venta_detalles')->where('empresa_id', $empresaA->getKey())->update([
            'codigo_producto' => "\t＝HYPERLINK(\"https://example.invalid\")",
            'nombre_producto' => "\u{00A0}=HYPERLINK(\"https://example.invalid\")",
        ]);
        $csvSeguro = $this->conToken($tokenA)->get('/api/reportes/ventas/exportar?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()->streamedContent();
        $this->assertStringContainsString("'\t＝HYPERLINK", $csvSeguro);
        $this->assertStringContainsString("'\u{00A0}=HYPERLINK", $csvSeguro);

        $this->conToken($tokenB)->getJson('/api/reportes/resumen?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('reporte.ventas_despachadas.ingresos_moneda_base', '50.0000000000')
            ->assertJsonMissing(['empresa_id' => $empresaA->id]);
    }

    public function test_periodo_de_reportes_cuenta_extremos_y_no_depende_del_horario_de_verano(): void
    {
        $zonaOriginal = date_default_timezone_get();
        date_default_timezone_set('America/Los_Angeles');

        try {
            [, $token] = $this->prepararEmpresa('REPORTE-RANGO-INCLUSIVO');

            $this->conToken($token)
                ->getJson('/api/reportes/ventas?desde=2024-03-09&hasta=2025-03-09')
                ->assertOk();

            $this->conToken($token)
                ->getJson('/api/reportes/ventas?desde=2024-03-09&hasta=2025-03-10')
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['hasta']);
        } finally {
            date_default_timezone_set($zonaOriginal);
        }
    }

    public function test_reporte_de_servicios_atendidos_se_pagina_se_aisla_y_no_crea_deuda(): void
    {
        [$empresaA, $tokenA] = $this->registrarServicioAtendido('REPORTE-SERV-A', '2.5', ['1.5', '1']);
        [, $tokenB] = $this->registrarServicioAtendido('REPORTE-SERV-B', '4');

        $respuestaA = $this->conToken($tokenA)->getJson('/api/reportes/servicios?desde=2026-12-07&hasta=2026-12-07&pagina=1&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.resumen.cantidad_entregas', 2)
            ->assertJsonPath('reporte.resumen.cantidad_lineas', 2)
            ->assertJsonPath('reporte.detalle.total', 2)
            ->assertJsonPath('reporte.resumen.por_unidad.0.simbolo_unidad', 'h')
            ->assertJsonPath('reporte.resumen.por_unidad.0.cantidad', '2.500000')
            ->assertJsonPath('reporte.detalle.datos.0.codigo_servicio', 'SRV-REPORTE-SERV-A')
            ->assertJsonPath('reporte.detalle.datos.0.cantidad', '1.000000')
            ->assertJsonPath('reporte.detalle.datos.0.numero_entrega', 'ENT-REPORTE-SERV-A-2')
            ->assertJsonMissingPath('reporte.detalle.datos.0.empresa_id');
        $this->assertStringNotContainsString('SRV-REPORTE-SERV-B', $respuestaA->getContent());
        $this->conToken($tokenA)->getJson('/api/reportes/servicios?desde=2026-12-07&hasta=2026-12-07&pagina=2&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.detalle.pagina', 2)
            ->assertJsonPath('reporte.detalle.datos.0.cantidad', '1.500000')
            ->assertJsonPath('reporte.detalle.datos.0.numero_entrega', 'ENT-REPORTE-SERV-A-1');

        $this->conToken($tokenB)->getJson('/api/reportes/servicios?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('reporte.resumen.por_unidad.0.cantidad', '4.000000')
            ->assertJsonPath('reporte.detalle.datos.0.codigo_servicio', 'SRV-REPORTE-SERV-B');

        DB::table('pedido_venta_detalles')->where('empresa_id', $empresaA->getKey())->update([
            'codigo_producto' => '=HYPERLINK("https://example.invalid")',
            'nombre_producto' => '@SUM(1+1)',
        ]);

        $csv = $this->conToken($tokenA)->get('/api/reportes/servicios/exportar?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'@SUM", $csv);
        $this->assertStringNotContainsString('SRV-REPORTE-SERV-B', $csv);

        $this->conToken($tokenA)->getJson('/api/reportes/servicios?desde=2026-12-07&hasta=2026-12-07&empresa_id='.$empresaA->id)->assertUnprocessable();
        $this->conToken($tokenA)->getJson('/api/reportes/servicios/exportar?desde=2026-12-07&hasta=2026-12-07&empresa_id='.$empresaA->id)->assertUnprocessable();
        $this->assertDatabaseCount('documentos_financieros_venta', 0);
        $this->assertDatabaseCount('cuentas_por_cobrar', 0);
    }

    public function test_reporte_de_saldos_disponibles_separa_moneda_permisos_y_empresas(): void
    {
        [$empresaA, $tokenA] = $this->prepararEmpresa('SALDOS-A');
        [$empresaB, $tokenB] = $this->prepararEmpresa('SALDOS-B');
        $clienteA = $empresaA->terceros()->create([
            'tipo_documento' => 'RUC', 'numero_documento' => 'SALDOS-A-CLI',
            'razon_social' => 'Cliente saldos A', 'es_cliente' => true, 'activo' => true,
        ]);
        $proveedorA = $empresaA->terceros()->create([
            'tipo_documento' => 'RUC', 'numero_documento' => 'SALDOS-A-PRO',
            'razon_social' => 'Proveedor saldos A', 'es_proveedor' => true, 'activo' => true,
        ]);
        $clienteB = $empresaB->terceros()->create([
            'tipo_documento' => 'RUC', 'numero_documento' => 'SALDOS-B-CLI',
            'razon_social' => 'Cliente privado B', 'es_cliente' => true, 'activo' => true,
        ]);
        $bancoPen = $empresaA->cuentasBancarias()->create([
            'codigo' => 'BCO-SALDOS-PEN', 'nombre' => 'Banco saldos PEN',
            'entidad_financiera' => 'Banco de prueba', 'moneda' => 'PEN', 'activo' => true,
        ]);
        $bancoUsd = $empresaA->cuentasBancarias()->create([
            'codigo' => 'BCO-SALDOS-USD', 'nombre' => 'Banco saldos USD',
            'entidad_financiera' => 'Banco de prueba', 'moneda' => 'USD', 'activo' => true,
        ]);
        $medioPen = $empresaA->mediosPago()->create([
            'codigo' => 'TRF-SALDOS-PEN', 'nombre' => 'Transferencia PEN', 'tipo' => 'transferencia', 'activo' => true,
        ]);
        $medioUsd = $empresaA->mediosPago()->create([
            'codigo' => 'TRF-SALDOS-USD', 'nombre' => 'Transferencia USD', 'tipo' => 'transferencia', 'activo' => true,
        ]);

        foreach ([[$bancoPen, '100.00', '1', 'pen'], [$bancoUsd, '100.00', '3.75', 'usd']] as [$banco, $importe, $tipoCambio, $sufijo]) {
            $this->conToken($tokenA)->postJson('/api/tesoreria/movimientos/ingresos', [
                'origen_tipo' => 'banco', 'cuenta_bancaria_id' => $banco->getKey(),
                'fecha' => '2026-12-12', 'tipo_cambio' => $tipoCambio, 'importe' => $importe,
                'clave_idempotencia' => 'ingreso-saldos-'.$sufijo,
                'descripcion' => 'Fondo bancario para la operación de prueba.',
            ])->assertCreated();
        }

        $this->conToken($tokenA)->postJson('/api/cobros', [
            'cliente_id' => $clienteA->getKey(), 'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $bancoPen->getKey(), 'medio_pago_id' => $medioPen->getKey(),
            'fecha' => '2026-12-12', 'moneda' => 'PEN', 'tipo_cambio' => '1',
            'importe_total' => '40.00', 'clave_idempotencia' => 'cobro-anticipo-saldos-a',
        ])->assertCreated()->assertJsonPath('cobro.saldo_no_aplicado', '40.00');

        $this->conToken($tokenA)->postJson('/api/pagos', [
            'proveedor_id' => $proveedorA->getKey(), 'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $bancoUsd->getKey(), 'medio_pago_id' => $medioUsd->getKey(),
            'fecha' => '2026-12-12', 'moneda' => 'USD', 'tipo_cambio' => '3.75',
            'importe_total' => '25.00', 'clave_idempotencia' => 'pago-anticipo-saldos-a',
        ])->assertCreated()->assertJsonPath('pago.saldo_no_aplicado', '25.00');

        $bancoB = $empresaB->cuentasBancarias()->create([
            'codigo' => 'BCO-SALDOS-B', 'nombre' => 'Banco privado B',
            'entidad_financiera' => 'Banco de prueba', 'moneda' => 'PEN', 'activo' => true,
        ]);
        $medioB = $empresaB->mediosPago()->create([
            'codigo' => 'TRF-SALDOS-B', 'nombre' => 'Transferencia B', 'tipo' => 'transferencia', 'activo' => true,
        ]);
        $this->conToken($tokenB)->postJson('/api/cobros', [
            'cliente_id' => $clienteB->getKey(), 'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $bancoB->getKey(), 'medio_pago_id' => $medioB->getKey(),
            'fecha' => '2026-12-12', 'moneda' => 'PEN', 'tipo_cambio' => '1',
            'importe_total' => '90.00', 'clave_idempotencia' => 'cobro-anticipo-saldos-b',
        ])->assertCreated();

        $paginaUno = $this->conToken($tokenA)
            ->getJson('/api/reportes/saldos-favor?pagina=1&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.corte', 'actual')
            ->assertJsonPath('reporte.cantidad_operaciones', 2)
            ->assertJsonPath('reporte.por_tipo_y_moneda.0.tipo_saldo', 'anticipo_cliente')
            ->assertJsonPath('reporte.por_tipo_y_moneda.0.moneda', 'PEN')
            ->assertJsonPath('reporte.por_tipo_y_moneda.0.saldo_disponible', '40.00')
            ->assertJsonPath('reporte.por_tipo_y_moneda.1.tipo_saldo', 'anticipo_proveedor')
            ->assertJsonPath('reporte.por_tipo_y_moneda.1.moneda', 'USD')
            ->assertJsonPath('reporte.por_tipo_y_moneda.1.saldo_disponible', '25.00')
            ->assertJsonPath('reporte.detalle.total', 2)
            ->assertJsonPath('reporte.detalle.datos.0.tercero', 'Cliente saldos A')
            ->assertJsonMissingPath('reporte.detalle.datos.0.empresa_id');
        $this->assertStringNotContainsString('Cliente privado B', $paginaUno->getContent());
        $this->conToken($tokenA)->getJson('/api/reportes/saldos-favor?pagina=2&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.detalle.datos.0.tipo_saldo', 'anticipo_proveedor')
            ->assertJsonPath('reporte.detalle.datos.0.moneda', 'USD');

        $soloClientes = $this->tokenConPermisos($empresaA, 'reporte-saldos-clientes', [
            'reportes.ver', 'cuentas_por_cobrar.ver',
        ]);
        $this->conToken($soloClientes)->getJson('/api/reportes/saldos-favor')
            ->assertOk()
            ->assertJsonPath('reporte.cantidad_operaciones', 1)
            ->assertJsonPath('reporte.detalle.datos.0.tipo_saldo', 'anticipo_cliente');
        $soloProveedores = $this->tokenConPermisos($empresaA, 'reporte-saldos-proveedores', [
            'reportes.ver', 'cuentas_por_pagar.ver',
        ]);
        $this->conToken($soloProveedores)->getJson('/api/reportes/saldos-favor')
            ->assertOk()
            ->assertJsonPath('reporte.cantidad_operaciones', 1)
            ->assertJsonPath('reporte.detalle.datos.0.tipo_saldo', 'anticipo_proveedor');
        $sinCartera = $this->tokenConPermisos($empresaA, 'reporte-saldos-sin-cartera', ['reportes.ver']);
        $this->conToken($sinCartera)->getJson('/api/reportes/saldos-favor')->assertForbidden();
        $this->conToken($tokenA)->getJson('/api/reportes/saldos-favor?empresa_id='.$empresaB->getKey())
            ->assertUnprocessable()->assertJsonValidationErrors('empresa_id');
        $clienteA->update(['razon_social' => '=HYPERLINK("https://example.invalid")']);
        $csv = $this->conToken($tokenA)->get('/api/reportes/saldos-favor/exportar')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('Proveedor saldos A', $csv);
        $this->assertStringNotContainsString('Cliente privado B', $csv);
        $this->conToken($soloClientes)->get('/api/reportes/saldos-favor/exportar')
            ->assertForbidden();
    }

    public function test_periodo_de_reporte_se_valida_y_se_limita_a_un_ano(): void
    {
        [, $token] = $this->prepararEmpresa('REPORTE-FECHA');
        $this->conToken($token)->getJson('/api/reportes/ventas?desde=2027-01-01&hasta=2026-12-01')
            ->assertUnprocessable()->assertJsonValidationErrors('hasta');
        $this->conToken($token)->getJson('/api/reportes/ventas?desde=2025-01-01&hasta=2026-12-07')
            ->assertUnprocessable()->assertJsonValidationErrors('hasta');
    }

    public function test_exportacion_de_saldos_a_favor_separa_exportacion_de_lectura_de_reportes(): void
    {
        [$empresa] = $this->prepararEmpresa('REPORTE-SALDOS-EXPORTACION-PERMISOS');
        $soloExportar = $this->tokenConPermisos($empresa, 'saldos sin lectura de reportes', [
            'reportes.exportar', 'cuentas_por_cobrar.ver',
        ]);
        $sinCartera = $this->tokenConPermisos($empresa, 'saldos exportacion sin cartera', [
            'reportes.exportar',
        ]);
        $sinPermisoExportacion = $this->tokenConPermisos($empresa, 'saldos lectura sin exportacion', [
            'reportes.ver', 'cuentas_por_cobrar.ver',
        ]);

        $this->conToken($soloExportar)
            ->getJson('/api/reportes/saldos-favor')
            ->assertForbidden();

        $this->conToken($soloExportar)
            ->get('/api/reportes/saldos-favor/exportar')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->conToken($sinCartera)
            ->get('/api/reportes/saldos-favor/exportar')
            ->assertForbidden();
        $this->conToken($sinPermisoExportacion)
            ->get('/api/reportes/saldos-favor/exportar')
            ->assertForbidden();
    }

    public function test_un_usuario_sin_permiso_no_puede_consultar_ni_exportar_reportes(): void
    {
        [$empresa] = $this->prepararEmpresa('REPORTE-SIN-PERMISO');
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $token = $usuario->createToken('sin-permiso')->plainTextToken;
        $usuario->tokens()->latest('id')->firstOrFail()->forceFill(['empresa_id' => $empresa->id])->save();

        $this->conToken($token)->getJson('/api/reportes/resumen?desde=2026-12-01&hasta=2026-12-07')->assertForbidden();
        $this->conToken($token)->get('/api/reportes/ventas/exportar?desde=2026-12-01&hasta=2026-12-07')->assertForbidden();
    }

    public function test_permiso_general_de_reportes_no_expone_modulos_sin_lectura(): void
    {
        [$empresa] = $this->prepararEmpresa('REPORTE-GENERAL-SOLO');
        $token = $this->tokenConPermisos($empresa, 'solo-reportes', ['reportes.ver', 'reportes.exportar']);

        $this->conToken($token)->getJson('/api/reportes/resumen?desde=2026-12-01&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonMissingPath('reporte.ventas_despachadas')
            ->assertJsonMissingPath('reporte.compras_recibidas')
            ->assertJsonMissingPath('reporte.inventario_actual');

        $this->conToken($token)->getJson('/api/reportes/ventas?desde=2026-12-01&hasta=2026-12-07')->assertForbidden();
        $this->conToken($token)->getJson('/api/reportes/inventario')->assertForbidden();
        $this->conToken($token)->get('/api/reportes/inventario/exportar')->assertForbidden();
        $this->conToken($token)->getJson('/api/reportes/compras?desde=2026-12-01&hasta=2026-12-07')->assertForbidden();
        $this->conToken($token)->get('/api/reportes/compras/exportar?desde=2026-12-01&hasta=2026-12-07')->assertForbidden();
        $this->conToken($token)->get('/api/reportes/ventas/exportar?desde=2026-12-01&hasta=2026-12-07')->assertForbidden();

        $lector = $this->tokenConPermisos($empresa, 'solo-compras', ['reportes.ver', 'compras.ver']);
        $this->conToken($lector)->get('/api/reportes/compras/exportar?desde=2026-12-01&hasta=2026-12-07')->assertForbidden();
        $this->conToken($lector)->getJson('/api/reportes/servicios?desde=2026-12-01&hasta=2026-12-07')->assertForbidden();
        $this->conToken($lector)->getJson('/api/reportes/servicios/exportar?desde=2026-12-01&hasta=2026-12-07')->assertForbidden();
    }

    public function test_exportacion_api_exige_exportar_y_lectura_del_modulo(): void
    {
        [$empresa] = $this->prepararEmpresa('REPORTE-EXPORTACION-DIRECTA');
        $token = $this->tokenConPermisos($empresa, 'exportacion sin pagina general', [
            'reportes.exportar', 'ventas.ver',
        ]);

        $this->conToken($token)
            ->getJson('/api/reportes/ventas?desde=2026-12-01&hasta=2026-12-07')
            ->assertForbidden();

        $csv = $this->conToken($token)
            ->get('/api/reportes/ventas/exportar?desde=2026-12-01&hasta=2026-12-07')
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('fecha,despacho,pedido,moneda', $csv);
    }

    public function test_detalle_de_compras_muestra_recepciones_de_la_empresa_activa_y_pagina_lineas(): void
    {
        [, $tokenA] = $this->registrarRecepcionCompra('REPORTE-COMPRA-A', '3.25');
        [, $tokenB] = $this->registrarRecepcionCompra('REPORTE-COMPRA-B', '9.50');

        $respuesta = $this->conToken($tokenA)->getJson('/api/reportes/compras?desde=2026-12-07&hasta=2026-12-07&pagina=1&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.periodo.desde', '2026-12-07')
            ->assertJsonPath('reporte.por_moneda.0.moneda', 'PEN')
            ->assertJsonPath('reporte.por_moneda.0.cantidad_recepciones', 2)
            ->assertJsonPath('reporte.por_moneda.0.importe_recibido', '6.5000000000')
            ->assertJsonPath('reporte.detalle.pagina', 1)
            ->assertJsonPath('reporte.detalle.por_pagina', 1)
            ->assertJsonPath('reporte.detalle.total', 2)
            ->assertJsonPath('reporte.detalle.datos.0.proveedor', 'Proveedor REPORTE-COMPRA-A')
            ->assertJsonPath('reporte.detalle.datos.0.costo_unitario', '3.2500000000')
            ->assertJsonPath('reporte.detalle.datos.0.costo_total', '3.2500000000')
            ->assertJsonMissingPath('reporte.detalle.datos.0.empresa_id');

        $this->assertStringNotContainsString('Proveedor REPORTE-COMPRA-B', $respuesta->getContent());

        DB::table('terceros')
            ->where('numero_documento', 'REPORTE-COMPRA-A')
            ->update(['razon_social' => '  =HYPERLINK("https://example.invalid")']);

        $csv = $this->conToken($tokenA)->get('/api/reportes/compras/exportar?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString("'  =HYPERLINK", $csv);
        $this->assertStringNotContainsString('Proveedor REPORTE-COMPRA-B', $csv);
        $this->conToken($tokenA)->getJson('/api/reportes/compras/exportar?desde=2026-12-07&hasta=2026-12-07&empresa_id=999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('empresa_id');

        $this->conToken($tokenA)->getJson('/api/reportes/compras?desde=2026-12-07&hasta=2026-12-07&pagina=2&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.detalle.pagina', 2)
            ->assertJsonPath('reporte.detalle.total', 2);

        $this->conToken($tokenB)->getJson('/api/reportes/compras?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('reporte.detalle.datos.0.proveedor', 'Proveedor REPORTE-COMPRA-B')
            ->assertJsonPath('reporte.por_moneda.0.importe_recibido', '19.0000000000');

        $this->conToken($tokenA)->getJson('/api/reportes/compras?desde=2026-12-07&hasta=2026-12-07&empresa_id=999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('empresa_id');
    }

    public function test_permiso_de_ventas_no_expone_costos_de_inventario_sin_su_permiso(): void
    {
        [$empresa] = $this->registrarVentaDespachada('REPORTE-VENTAS-SIN-COSTOS', '2', '3.00');
        $token = $this->tokenConPermisos($empresa, 'ventas-sin-inventario', [
            'reportes.ver', 'reportes.exportar', 'ventas.ver', 'compras.ver',
        ]);

        $this->conToken($token)->getJson('/api/reportes/resumen?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('reporte.ventas_despachadas.cantidad_despachos', 1)
            ->assertJsonMissingPath('reporte.ventas_despachadas.costo_moneda_base')
            ->assertJsonMissingPath('reporte.ventas_despachadas.utilidad_bruta_estimada_moneda_base')
            ->assertJsonPath('reporte.compras_recibidas.cantidad_recepciones', 0)
            ->assertJsonMissingPath('reporte.inventario_actual');

        $this->conToken($token)->getJson('/api/reportes/ventas?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('reporte.por_dia.0.importe', '20.0000000000')
            ->assertJsonMissingPath('reporte.por_moneda.0.costo_moneda_base')
            ->assertJsonMissingPath('reporte.por_moneda.0.utilidad_bruta_estimada_moneda_base');

        $csv = $this->conToken($token)->get('/api/reportes/ventas/exportar?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('SKU-REPORTE-VENTAS-SIN-COSTOS', $csv);
        $this->assertStringNotContainsString('costo_unitario_base', $csv);
        $this->assertStringNotContainsString('utilidad_estimada_base', $csv);
    }

    public function test_reporte_de_documentos_financieros_usa_importes_confirmados_y_se_aisla_por_empresa(): void
    {
        [$empresaA, $tokenA] = $this->registrarVentaDespachada('REPORTE-FIN-A', '2', '3.00');
        [$empresaB, $tokenB] = $this->registrarVentaDespachada('REPORTE-FIN-B', '1', '2.00');

        $pedidoA = DB::table('pedidos_venta')->where('empresa_id', $empresaA->getKey())->first();
        $detalleA = DB::table('pedido_venta_detalles')
            ->where('empresa_id', $empresaA->getKey())
            ->where('pedido_venta_id', $pedidoA->id)
            ->first();
        DB::table('pedido_venta_detalles')->where('id', $detalleA->id)->update([
            'subtotal' => '20.00',
            'descuento' => '2.00',
            'descuento_documento' => '1.00',
            'base_imponible' => '17.00',
            'impuesto' => '3.06',
            'total' => '20.06',
        ]);
        $this->confirmarUltimoDocumentoVenta($empresaA, $tokenA, 'reporte-fin-a', '2');
        $this->confirmarUltimoDocumentoVenta(
            $empresaB,
            $tokenB,
            'reporte-fin-b',
            '1',
        );

        $respuesta = $this->conToken($tokenA)
            ->getJson('/api/reportes/documentos-financieros-venta?desde=2026-12-07&hasta=2026-12-07&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.cantidad_documentos', 1)
            ->assertJsonPath('reporte.por_moneda.0.subtotal', '20.00')
            ->assertJsonPath('reporte.por_moneda.0.total_descuento', '3.00')
            ->assertJsonPath('reporte.por_moneda.0.base_imponible', '17.00')
            ->assertJsonPath('reporte.por_moneda.0.total_impuesto', '3.06')
            ->assertJsonPath('reporte.por_moneda.0.total', '20.06')
            ->assertJsonPath('reporte.detalle.datos.0.cliente', 'Cliente REPORTE-FIN-A')
            ->assertJsonPath('reporte.detalle.datos.0.naturaleza', 'comercial_no_fiscal')
            ->assertJsonMissingPath('reporte.detalle.datos.0.empresa_id');

        $this->assertStringNotContainsString('Cliente REPORTE-FIN-B', $respuesta->getContent());
        $this->conToken($tokenA)
            ->getJson('/api/reportes/documentos-financieros-venta?desde=2026-12-07&hasta=2026-12-07&empresa_id='.$empresaA->getKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('empresa_id');

        DB::table('terceros')->where('empresa_id', $empresaA->getKey())->update([
            'razon_social' => '=HYPERLINK("https://example.invalid")',
        ]);
        $csv = $this->conToken($tokenA)
            ->get('/api/reportes/documentos-financieros-venta/exportar?desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Cliente REPORTE-FIN-B', $csv);
    }

    public function test_reporte_financiero_requiere_permiso_de_reportes_y_documentos_financieros(): void
    {
        [$empresa] = $this->prepararEmpresa('REPORTE-FIN-PERMISOS');
        $token = $this->tokenConPermisos($empresa, 'solo-reportes-financieros', ['reportes.ver', 'reportes.exportar']);

        $this->conToken($token)
            ->getJson('/api/reportes/documentos-financieros-venta?desde=2026-12-01&hasta=2026-12-07')
            ->assertForbidden();
        $this->conToken($token)
            ->get('/api/reportes/documentos-financieros-venta/exportar?desde=2026-12-01&hasta=2026-12-07')
            ->assertForbidden();
    }

    public function test_reporte_de_facturas_confirmadas_se_aisla_y_usa_fecha_de_reconocimiento_cxp(): void
    {
        [$empresaA, $tokenA] = $this->registrarRecepcionCompra('REPORTE-CXP-A', '3.25');
        [$empresaB, $tokenB] = $this->registrarRecepcionCompra('REPORTE-CXP-B', '9.50');
        $empresaA->refresh();
        $this->confirmarFacturaProveedor($empresaA, $tokenA, 'RPT-CXP-A');
        $this->confirmarFacturaProveedor($empresaB, $tokenB, 'RPT-CXP-B');
        $fechaReconocimiento = now()->setTimezone($empresaA->zona_horaria)->toDateString();

        $respuesta = $this->conToken($tokenA)
            ->getJson('/api/reportes/facturas-proveedor-confirmadas?desde='.$fechaReconocimiento.'&hasta='.$fechaReconocimiento.'&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.cantidad_facturas', 1)
            ->assertJsonPath('reporte.por_moneda.0.moneda', 'PEN')
            ->assertJsonPath('reporte.por_moneda.0.importe_total', '6.50')
            ->assertJsonPath('reporte.por_moneda.0.importe_total_moneda_base', '6.50')
            ->assertJsonPath('reporte.detalle.pagina', 1)
            ->assertJsonPath('reporte.detalle.total', 1)
            ->assertJsonPath('reporte.detalle.datos.0.proveedor', 'Proveedor REPORTE-CXP-A')
            ->assertJsonPath('reporte.detalle.datos.0.documento_numero', 'RPT-CXP-A')
            ->assertJsonPath('reporte.detalle.datos.0.fecha_reconocimiento', $fechaReconocimiento)
            ->assertJsonPath('reporte.detalle.datos.0.importe_total', '6.50')
            ->assertJsonMissingPath('reporte.detalle.datos.0.empresa_id');

        $this->assertStringNotContainsString('Proveedor REPORTE-CXP-B', $respuesta->getContent());
        $this->conToken($tokenA)
            ->getJson('/api/reportes/facturas-proveedor-confirmadas?desde='.$fechaReconocimiento.'&hasta='.$fechaReconocimiento.'&empresa_id='.$empresaA->getKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('empresa_id');

        DB::table('terceros')->where('empresa_id', $empresaA->getKey())->update([
            'razon_social' => '=HYPERLINK("https://example.invalid")',
        ]);
        $csv = $this->conToken($tokenA)
            ->get('/api/reportes/facturas-proveedor-confirmadas/exportar?desde='.$fechaReconocimiento.'&hasta='.$fechaReconocimiento)
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Proveedor REPORTE-CXP-B', $csv);

        $fechaAnterior = CarbonImmutable::parse($fechaReconocimiento, $empresaA->zona_horaria)->subDay()->toDateString();
        $this->conToken($tokenA)
            ->getJson('/api/reportes/facturas-proveedor-confirmadas?desde='.$fechaAnterior.'&hasta='.$fechaAnterior)
            ->assertOk()
            ->assertJsonPath('reporte.cantidad_facturas', 0);
    }

    public function test_reporte_de_facturas_exige_lectura_de_compras_y_cuentas_por_pagar(): void
    {
        [$empresa] = $this->prepararEmpresa('REPORTE-CXP-PERMISOS');
        $sinPermisoCompras = $this->tokenConPermisos($empresa, 'cxp-sin-compras', [
            'reportes.ver', 'reportes.exportar', 'cuentas_por_pagar.ver',
        ]);
        $sinPermisoCxp = $this->tokenConPermisos($empresa, 'compras-sin-cxp', [
            'reportes.ver', 'reportes.exportar', 'compras.facturas.ver',
        ]);
        $soloExportacionAutorizada = $this->tokenConPermisos($empresa, 'cxp-exportacion-sin-reportes', [
            'reportes.exportar', 'compras.facturas.ver', 'cuentas_por_pagar.ver',
        ]);

        $ruta = '/api/reportes/facturas-proveedor-confirmadas?desde=2026-12-01&hasta=2026-12-10';
        $rutaExportacion = '/api/reportes/facturas-proveedor-confirmadas/exportar?desde=2026-12-01&hasta=2026-12-10';
        $this->conToken($sinPermisoCompras)->getJson($ruta)->assertForbidden();
        $this->conToken($sinPermisoCompras)->get($rutaExportacion)->assertForbidden();
        $this->conToken($sinPermisoCxp)->getJson($ruta)->assertForbidden();
        $this->conToken($sinPermisoCxp)->get($rutaExportacion)->assertForbidden();
        $this->conToken($soloExportacionAutorizada)->getJson($ruta)->assertForbidden();
        $this->conToken($soloExportacionAutorizada)->get($rutaExportacion)
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_antiguedad_exige_permiso_de_reportes_y_lectura_de_la_cuenta(): void
    {
        [$empresa] = $this->prepararEmpresa('REPORTE-DEUDA-PERMISOS');
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($empresa->id);
        $permisoReportes = Permission::findOrCreate('reportes.ver', 'web');
        $rol = Role::query()->create([
            'name' => 'solo reportes '.$empresa->id,
            'guard_name' => 'web',
            'empresa_id' => $empresa->id,
        ]);
        $rol->givePermissionTo($permisoReportes);
        $usuario->assignRole($rol);
        $usuario->unsetRelation('roles')->unsetRelation('permissions');
        $token = $usuario->createToken('solo-reportes')->plainTextToken;
        $usuario->tokens()->latest('id')->firstOrFail()->forceFill(['empresa_id' => $empresa->id])->save();
        $registrar->setPermissionsTeamId(null);

        $this->conToken($token)->getJson('/api/reportes/antiguedad-saldos?tipo=cobrar')->assertForbidden();

        $registrar->setPermissionsTeamId($empresa->id);
        $permisoCobrar = Permission::findOrCreate('cuentas_por_cobrar.ver', 'web');
        $rol->givePermissionTo($permisoCobrar);
        $registrar->setPermissionsTeamId(null);
        $usuario->unsetRelation('roles')->unsetRelation('permissions');

        $this->conToken($token)->getJson('/api/reportes/antiguedad-saldos?tipo=cobrar')->assertOk();
        $this->conToken($token)->getJson('/api/reportes/antiguedad-saldos?tipo=pagar')->assertForbidden();
    }

    public function test_exportacion_de_antiguedad_exige_exportacion_y_permiso_de_cartera_sin_exigir_reportes_ver(): void
    {
        [$empresa] = $this->prepararEmpresa('REPORTE-ANTIGUEDAD-EXPORTACION-PERMISOS');
        $tokenCobrar = $this->tokenConPermisos($empresa, 'exportar cartera cobrar', [
            'reportes.exportar', 'cuentas_por_cobrar.ver',
        ]);
        $tokenSinCartera = $this->tokenConPermisos($empresa, 'exportar sin cartera', [
            'reportes.exportar',
        ]);

        $this->conToken($tokenCobrar)
            ->getJson('/api/reportes/antiguedad-saldos?tipo=cobrar&fecha_corte=2026-12-10')
            ->assertForbidden();

        $csv = $this->conToken($tokenCobrar)
            ->get('/api/reportes/antiguedad-saldos/exportar?tipo=cobrar&fecha_corte=2026-12-10')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();

        $this->assertStringContainsString('tipo_cartera,fecha_corte,tercero,cuenta_id', $csv);
        $this->conToken($tokenCobrar)
            ->get('/api/reportes/antiguedad-saldos/exportar?tipo=pagar&fecha_corte=2026-12-10')
            ->assertForbidden();
        $this->conToken($tokenSinCartera)
            ->get('/api/reportes/antiguedad-saldos/exportar?tipo=cobrar&fecha_corte=2026-12-10')
            ->assertForbidden();
    }

    public function test_reporte_de_vencimientos_se_aisla_pagina_y_exporta_la_cartera_completa(): void
    {
        [$empresaA, $tokenA] = $this->registrarVentaDespachada('REPORTE-VENC-A', '2', '3.00');
        [$empresaB, $tokenB] = $this->registrarVentaDespachada('REPORTE-VENC-B', '1', '2.00');
        $this->confirmarUltimoDocumentoVentaCredito($empresaA, $tokenA, 'reporte-vencimiento-a', '2', [
            ['fecha_vencimiento' => '2026-12-17', 'porcentaje' => '40'],
            ['fecha_vencimiento' => '2027-01-17', 'porcentaje' => '60'],
        ]);
        $this->confirmarUltimoDocumentoVentaCredito($empresaB, $tokenB, 'reporte-vencimiento-b', '1', [
            ['fecha_vencimiento' => '2026-12-20', 'porcentaje' => '100'],
        ]);

        $importeEsperado = DB::table('cuentas_por_cobrar_cuotas')
            ->where('empresa_id', $empresaA->getKey())
            ->get(['importe'])
            ->reduce(
                fn (BigDecimal $total, object $cuota): BigDecimal => $total->plus((string) $cuota->importe),
                BigDecimal::zero()->toScale(2),
            );

        $respuesta = $this->conToken($tokenA)
            ->getJson('/api/reportes/vencimientos?tipo=cobrar&desde=2026-12-15&hasta=2027-01-31&fecha_corte=2026-12-10&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.tipo', 'cobrar')
            ->assertJsonPath('reporte.fecha_corte', '2026-12-10')
            ->assertJsonPath('reporte.periodo.desde', '2026-12-15')
            ->assertJsonPath('reporte.periodo.hasta', '2027-01-31')
            ->assertJsonPath('reporte.paginacion.total', 2)
            ->assertJsonPath('reporte.paginacion.pagina', 1)
            ->assertJsonPath('reporte.filas.0.fecha_vencimiento', '2026-12-17')
            ->assertJsonMissingPath('reporte.filas.0.empresa_id');

        $this->assertSame((string) $importeEsperado->toScale(2), $respuesta->json('reporte.totales_por_moneda.PEN.saldo_pendiente'));
        $this->assertStringNotContainsString('REPORTE-VENC-B', $respuesta->getContent());

        $paginaSiguiente = $this->conToken($tokenA)
            ->getJson('/api/reportes/vencimientos?tipo=cobrar&desde=2026-12-15&hasta=2027-01-31&fecha_corte=2026-12-10&pagina=2&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('reporte.filas.0.fecha_vencimiento', '2027-01-17');
        $this->assertStringNotContainsString('REPORTE-VENC-B', $paginaSiguiente->getContent());

        DB::table('terceros')->where('empresa_id', $empresaA->getKey())->where('es_cliente', true)->update([
            'razon_social' => '=HYPERLINK("https://example.invalid")',
        ]);
        $csv = $this->conToken($tokenA)
            ->get('/api/reportes/vencimientos/exportar?tipo=cobrar&desde=2026-12-15&hasta=2027-01-31&fecha_corte=2026-12-10')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringContainsString('tipo_cartera,fecha_corte,tercero,cuenta_id,numero_cuota', $csv);
        $this->assertStringContainsString('2027-01-17', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('REPORTE-VENC-B', $csv);

        $this->conToken($tokenA)
            ->getJson('/api/reportes/vencimientos?tipo=cobrar&desde=2026-12-15&hasta=2027-01-31&fecha_corte=2026-12-10&empresa_id='.$empresaB->getKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);
    }

    public function test_reporte_de_vencimientos_respeta_permisos_y_rechaza_periodos_invalidos(): void
    {
        [$empresa] = $this->prepararEmpresa('REPORTE-VENC-PERMISOS');
        $soloReportes = $this->tokenConPermisos($empresa, 'solo reportes vencimientos', ['reportes.ver']);
        $sinReportes = $this->tokenConPermisos($empresa, 'solo cartera vencimientos', ['cuentas_por_cobrar.ver']);
        $lector = $this->tokenConPermisos($empresa, 'lector vencimientos', ['reportes.ver', 'cuentas_por_cobrar.ver']);
        $base = '/api/reportes/vencimientos?tipo=cobrar&desde=2026-12-10&hasta=2026-12-20';

        $this->getJson($base)->assertUnauthorized();
        $usuarioSinEmpresa = User::factory()->create();
        $tokenSinEmpresa = $usuarioSinEmpresa->createToken('sin-empresa-vencimientos')->plainTextToken;
        $this->conToken($tokenSinEmpresa)->getJson($base)->assertStatus(409);
        $this->conToken($soloReportes)->getJson($base)->assertForbidden();
        $this->conToken($sinReportes)->getJson($base)->assertForbidden();
        $this->conToken($lector)->getJson('/api/reportes/vencimientos?tipo=cobrar&desde=2025-01-01&hasta=2026-12-20')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hasta']);
        $this->conToken($lector)->getJson('/api/reportes/vencimientos/exportar?tipo=cobrar&desde=2026-12-10&hasta=2026-12-20&pagina=1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pagina']);
    }

    public function test_reporte_de_vencimientos_de_cuentas_por_pagar_usa_el_cronograma_confirmado(): void
    {
        CarbonImmutable::setTestNow('2026-12-11 12:00:00');
        [$empresa, $token] = $this->registrarRecepcionCompra('REPORTE-VENC-CXP', '10.00');
        $this->confirmarFacturaProveedor($empresa, $token, 'VENC-CXP-001', [
            ['fecha_vencimiento' => '2026-12-19', 'porcentaje' => '25'],
            ['fecha_vencimiento' => '2027-01-19', 'porcentaje' => '75'],
        ]);

        $respuesta = $this->conToken($token)
            ->getJson('/api/reportes/vencimientos?tipo=pagar&desde=2026-12-15&hasta=2027-01-31&fecha_corte=2026-12-11')
            ->assertOk()
            ->assertJsonPath('reporte.tipo', 'pagar')
            ->assertJsonPath('reporte.paginacion.total', 2)
            ->assertJsonPath('reporte.filas.0.fecha_vencimiento', '2026-12-19')
            ->assertJsonPath('reporte.filas.0.tercero', 'Proveedor REPORTE-VENC-CXP')
            ->assertJsonMissingPath('reporte.filas.0.empresa_id');

        $importeEsperado = DB::table('cuenta_por_pagar_cuotas')
            ->where('empresa_id', $empresa->getKey())
            ->get(['importe'])
            ->reduce(
                fn (BigDecimal $total, object $cuota): BigDecimal => $total->plus((string) $cuota->importe),
                BigDecimal::zero()->toScale(2),
            );
        $this->assertSame((string) $importeEsperado->toScale(2), $respuesta->json('reporte.totales_por_moneda.PEN.saldo_pendiente'));
    }

    public function test_vencimientos_respeta_el_dia_local_al_cruzar_medianoche_utc_en_cxp_y_aplicaciones(): void
    {
        config(['app.timezone' => 'UTC']);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 00:30:00', 'UTC'));
        [$empresa, $token] = $this->registrarRecepcionCompra('REPORTE-CXP-FECHA-LOCAL', '12.00');
        $empresa->update(['zona_horaria' => 'America/Bogota']);
        $this->confirmarFacturaProveedor($empresa, $token, 'CXP-FECHA-LOCAL-001', [
            ['fecha_vencimiento' => '2026-12-19', 'porcentaje' => '100'],
        ]);

        $cuentaPorPagar = DB::table('cuentas_por_pagar')
            ->where('empresa_id', $empresa->getKey())
            ->first();
        $this->assertNotNull($cuentaPorPagar);
        $cuota = DB::table('cuenta_por_pagar_cuotas')
            ->where('empresa_id', $empresa->getKey())
            ->where('cuenta_por_pagar_id', $cuentaPorPagar->id)
            ->first();
        $this->assertNotNull($cuota);
        $saldoEsperado = (string) BigDecimal::of((string) $cuota->importe)->minus('5.00')->toScale(2);

        $this->conToken($token)
            ->getJson('/api/reportes/facturas-proveedor-confirmadas?desde=2026-12-14&hasta=2026-12-14')
            ->assertOk()
            ->assertJsonPath('reporte.cantidad_facturas', 1)
            ->assertJsonPath('reporte.detalle.datos.0.fecha_reconocimiento', '2026-12-14');

        $banco = $empresa->cuentasBancarias()->create([
            'codigo' => 'BCO-CXP-FECHA-LOCAL',
            'nombre' => 'Banco reporte fecha local',
            'entidad_financiera' => 'Banco de prueba',
            'moneda' => 'PEN',
            'activo' => true,
        ]);
        $medio = $empresa->mediosPago()->create([
            'codigo' => 'TRF-CXP-FECHA-LOCAL',
            'nombre' => 'Transferencia fecha local',
            'tipo' => 'transferencia',
            'activo' => true,
        ]);
        $this->conToken($token)->postJson('/api/tesoreria/movimientos/ingresos', [
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'fecha' => '2026-12-14',
            'tipo_cambio' => '1',
            'importe' => '20.00',
            'clave_idempotencia' => 'ingreso-cxp-fecha-local',
            'descripcion' => 'Fondos para comprobar el corte local de CxP.',
        ])->assertCreated();
        $this->conToken($token)->postJson('/api/pagos', [
            'proveedor_id' => $cuentaPorPagar->proveedor_id,
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $banco->getKey(),
            'medio_pago_id' => $medio->getKey(),
            'fecha' => '2026-12-14',
            'moneda' => 'PEN',
            'tipo_cambio' => '1',
            'importe_total' => '5.00',
            'clave_idempotencia' => 'pago-cxp-fecha-local',
            'aplicaciones' => [[
                'cuenta_id' => $cuentaPorPagar->id,
                'cuota_id' => $cuota->id,
                'importe_operacion' => '5.00',
                'importe_cuenta' => '5.00',
            ]],
        ])->assertCreated();

        $respuesta = $this->conToken($token)
            ->getJson('/api/reportes/vencimientos?tipo=pagar&desde=2026-12-14&hasta=2026-12-31&fecha_corte=2026-12-14')
            ->assertOk()
            ->assertJsonPath('reporte.paginacion.total', 1)
            ->assertJsonPath('reporte.filas.0.fecha_vencimiento', '2026-12-19');
        $saldoReportado = (string) BigDecimal::of((string) $respuesta->json('reporte.filas.0.saldo_pendiente'))->toScale(2);

        $this->assertSame($saldoEsperado, $saldoReportado);
    }

    public function test_reporte_de_notas_de_credito_exige_reportes_devoluciones_y_cxc(): void
    {
        [$empresa] = $this->prepararEmpresa('REPORTE-NOTAS-PERMISOS');
        $periodo = 'desde=2026-12-01&hasta=2026-12-31';
        $sinDevoluciones = $this->tokenConPermisos($empresa, 'sin-devoluciones-notas', [
            'reportes.ver', 'cuentas_por_cobrar.ver', 'reportes.exportar',
        ]);
        $sinCxC = $this->tokenConPermisos($empresa, 'sin-cxc-notas', [
            'reportes.ver', 'ventas.devoluciones.ver', 'reportes.exportar',
        ]);
        $sinReportes = $this->tokenConPermisos($empresa, 'sin-reportes-notas', [
            'ventas.devoluciones.ver', 'cuentas_por_cobrar.ver', 'reportes.exportar',
        ]);

        $this->conToken($sinDevoluciones)->getJson('/api/reportes/notas-credito-venta?'.$periodo)->assertForbidden();
        $this->conToken($sinCxC)->getJson('/api/reportes/notas-credito-venta?'.$periodo)->assertForbidden();
        $this->conToken($sinReportes)->getJson('/api/reportes/notas-credito-venta?'.$periodo)->assertForbidden();
        $this->conToken($sinCxC)->get('/api/reportes/notas-credito-venta/exportar?'.$periodo)->assertForbidden();
        $this->conToken($sinReportes)->get('/api/reportes/notas-credito-venta/exportar?'.$periodo)
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_fecha_corte_predeterminada_usa_la_zona_horaria_de_la_empresa_en_json_y_csv(): void
    {
        config(['app.timezone' => 'UTC']);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 12:30:00', 'UTC'));
        [$empresa] = $this->prepararEmpresa('REPORTE-FECHA-EMPRESA');
        $empresa->update(['zona_horaria' => 'Pacific/Kiritimati']);
        $token = $this->tokenConPermisos($empresa, 'reporte-fecha-empresa', [
            'reportes.ver', 'reportes.exportar', 'cuentas_por_cobrar.ver',
        ]);

        $this->conToken($token)
            ->getJson('/api/reportes/antiguedad-saldos?tipo=cobrar')
            ->assertOk()
            ->assertJsonPath('reporte.fecha_corte', '2026-12-11');

        $this->conToken($token)
            ->getJson('/api/reportes/vencimientos?tipo=cobrar&desde=2026-12-10&hasta=2026-12-12')
            ->assertOk()
            ->assertJsonPath('reporte.fecha_corte', '2026-12-11');

        $antiguedadCsv = $this->conToken($token)
            ->get('/api/reportes/antiguedad-saldos/exportar?tipo=cobrar')
            ->assertOk()
            ->headers->get('content-disposition');
        $this->assertStringContainsString('antiguedad-cobrar_2026-12-11.csv', $antiguedadCsv);

        $vencimientosCsv = $this->conToken($token)
            ->get('/api/reportes/vencimientos/exportar?tipo=cobrar&desde=2026-12-10&hasta=2026-12-12')
            ->assertOk()
            ->headers->get('content-disposition');
        $this->assertStringContainsString('corte-2026-12-11.csv', $vencimientosCsv);
    }

    /** @return array{Empresa, string} */
    private function registrarServicioAtendido(string $prefijo, string $cantidad, ?array $cantidadesEntrega = null): array
    {
        [$empresa, $token] = $this->prepararEmpresa($prefijo);
        $cliente = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => $prefijo,
            'razon_social' => 'Cliente '.$prefijo,
            'es_cliente' => true,
            'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'HORA-'.$prefijo,
            'descripcion' => 'Hora de servicio',
            'simbolo' => 'h',
            'activo' => true,
        ]);
        $servicio = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'SRV-'.$prefijo,
            'nombre' => 'Servicio '.$prefijo,
            'tipo' => 'servicio',
            'precio_venta' => '25.00',
            'controla_existencias' => false,
            'activo' => true,
        ]);

        $pedido = $this->conToken($token)->postJson('/api/ventas', [
            'numero' => 'PED-'.$prefijo,
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $servicio->id, 'cantidad' => $cantidad]],
        ])->assertCreated()->json('pedido');

        $this->conToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();
        foreach ($cantidadesEntrega ?? [$cantidad] as $indice => $cantidadEntrega) {
            $this->conToken($token)->postJson('/api/ventas/'.$pedido['id'].'/servicios', [
                'numero' => 'ENT-'.$prefijo.'-'.($indice + 1),
                'fecha' => '2026-12-07',
                'detalles' => [['detalle_id' => $pedido['detalles'][0]['id'], 'cantidad' => $cantidadEntrega]],
            ])->assertCreated();
        }

        return [$empresa, $token];
    }

    public function test_reportes_dimensionales_separan_moneda_devoluciones_operativas_y_aislan_empresas(): void
    {
        [$empresaA, $tokenA, $sucursalA] = $this->registrarVentaDespachada('REPORTE-DIM-A', '2', '3.00', true);
        [$empresaB, $tokenB] = $this->registrarVentaDespachada('REPORTE-DIM-B', '5', '2.00');
        $this->confirmarUltimoDocumentoVenta($empresaA, $tokenA, 'reporte-dim-a', '2');
        $this->confirmarUltimoDocumentoVenta($empresaB, $tokenB, 'reporte-dim-b', '5');
        $documentoA = DB::table('documentos_financieros_venta')->where('empresa_id', $empresaA->id)->first();
        $this->conToken($tokenA)->postJson('/api/notas-debito-venta', [
            'documento_financiero_venta_id' => $documentoA->id,
            'fecha' => '2026-12-07',
            'motivo' => 'Ajuste comercial probado',
            'importe' => '5.00',
            'clave_idempotencia' => 'reporte-dim-debito-01',
        ])->assertCreated();

        $cliente = $this->conToken($tokenA)
            ->getJson('/api/reportes/ventas/dimensiones?dimension=cliente&desde=2026-12-07&hasta=2026-12-07&moneda=PEN')
            ->assertOk()
            ->assertJsonPath('reporte.datos.0.dimension', 'Cliente REPORTE-DIM-A')
            ->assertJsonPath('reporte.datos.0.importe_total_confirmado', '20.00')
            ->assertJsonPath('reporte.datos.0.importe_notas_debito_no_revertidas', '5.00')
            ->assertJsonPath('reporte.datos.0.venta_neta_operativa', '25.00');
        $this->assertStringNotContainsString('REPORTE-DIM-B', $cliente->getContent());

        $this->conToken($tokenA)
            ->getJson('/api/reportes/ventas/dimensiones?dimension=vendedor&desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('reporte.atribucion_vendedor', 'Se agrupa por pedidos_venta.usuario_solicita_id (solicitante operativo). No representa comisión, vendedor fiscal ni atribución legal de venta.')
            ->assertJsonPath('reporte.datos.0.importe_notas_debito_no_revertidas', '5.00')
            ->assertJsonPath('reporte.datos.0.venta_neta_operativa', '25.00');

        $this->conToken($tokenA)
            ->getJson('/api/reportes/ventas/dimensiones?dimension=producto&desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('reporte.datos.0.dimension', 'SKU-REPORTE-DIM-A')
            ->assertJsonPath('reporte.datos.0.subtotal', '20.00')
            ->assertJsonPath('reporte.datos.0.venta_neta_operativa', null)
            ->assertJsonPath('reporte.notas_debito_sin_desglose_por_moneda.0.importe_debito_no_asignado', '5.00');

        $this->conToken($tokenA)
            ->getJson('/api/reportes/ventas/dimensiones?dimension=sucursal&desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('reporte.datos.0.sucursal_id', $sucursalA->id)
            ->assertJsonPath('reporte.datos.0.sucursal', 'Sucursal REPORTE-DIM-A')
            ->assertJsonPath('reporte.datos.0.importe_referencial_sin_impuestos', '20.00')
            ->assertJsonPath('reporte.notas_debito_sin_desglose_por_moneda.0.importe_debito_no_asignado', '5.00');

        $this->conToken($tokenA)
            ->getJson('/api/reportes/ventas/dimensiones?dimension=cliente&desde=2026-12-07&hasta=2026-12-07&empresa_id='.$empresaB->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        DB::table('terceros')->where('empresa_id', $empresaA->id)->where('es_cliente', true)
            ->update(['razon_social' => '=HYPERLINK("https://example.invalid")']);
        $csv = $this->conToken($tokenA)
            ->get('/api/reportes/ventas/dimensiones/exportar?dimension=cliente&desde=2026-12-07&hasta=2026-12-07&moneda=PEN')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringContainsString('importe_total_confirmado,notas_credito,notas_debito,venta_neta_operativa', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('REPORTE-DIM-B', $csv);

        $productoCsv = $this->conToken($tokenA)
            ->get('/api/reportes/ventas/dimensiones/exportar?dimension=producto&desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('nota_debito_sin_desglose', $productoCsv);
        $this->assertStringContainsString('5.00', $productoCsv);
    }

    public function test_pendientes_operativos_exponen_solo_lineas_abiertas_de_la_empresa_activa(): void
    {
        [$empresaA, $tokenA] = $this->registrarVentaDespachada('REPORTE-PEND-A', '2', '3.00');
        [$empresaB, $tokenB] = $this->registrarVentaDespachada('REPORTE-PEND-B', '5', '2.00');
        $producto = DB::table('productos')->where('empresa_id', $empresaA->id)->first();
        $cliente = DB::table('terceros')->where('empresa_id', $empresaA->id)->where('es_cliente', true)->first();
        $pedido = $this->conToken($tokenA)->postJson('/api/ventas', [
            'numero' => 'PED-PEND-A', 'tercero_id' => $cliente->id, 'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '4']],
        ])->assertCreated()->json('pedido');
        $this->conToken($tokenA)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();

        $proveedor = $empresaA->terceros()->create([
            'tipo_documento' => 'RUC', 'numero_documento' => 'REPORTE-PEND-PRO',
            'razon_social' => 'Proveedor pendiente A', 'es_proveedor' => true, 'activo' => true,
        ]);
        $ordenCompra = $this->conToken($tokenA)->postJson('/api/compras', [
            'numero' => 'OC-PEND-A', 'tercero_id' => $proveedor->id, 'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '3', 'precio_unitario' => '7.00']],
        ])->assertCreated()->json('compra');
        $this->conToken($tokenA)->postJson('/api/compras/'.$ordenCompra['id'].'/aprobar')->assertOk();

        $respuesta = $this->conToken($tokenA)
            ->getJson('/api/reportes/pendientes-operativos?desde=2026-12-07&hasta=2026-12-07&moneda=PEN')
            ->assertOk()
            ->assertJsonPath('reporte.despachos_pendientes.paginacion.total', 1)
            ->assertJsonPath('reporte.despachos_pendientes.datos.0.cantidad_pendiente', '4.000000')
            ->assertJsonPath('reporte.recepciones_pendientes.paginacion.total', 1)
            ->assertJsonPath('reporte.recepciones_pendientes.datos.0.cantidad_pendiente', '3.000000');
        $this->assertStringNotContainsString('REPORTE-PEND-B', $respuesta->getContent());
        $this->conToken($tokenB)
            ->getJson('/api/reportes/pendientes-operativos?desde=2026-12-07&hasta=2026-12-07&empresa_id='.$empresaA->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $csv = $this->conToken($tokenA)
            ->get('/api/reportes/pendientes-operativos/exportar?desde=2026-12-07&hasta=2026-12-07&moneda=PEN')
            ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();
        $this->assertStringContainsString('tipo_registro,documento,fecha_orden', $csv);
        $this->assertStringContainsString('despacho,', $csv);
        $this->assertStringContainsString('SKU-REPORTE-PEND-A', $csv);
        $this->assertStringContainsString('recepcion,OC-PEND-A', $csv);
        $this->assertStringNotContainsString('REPORTE-PEND-B', $csv);
    }

    public function test_reportes_empresariales_exigen_permisos_de_fuente_y_autenticacion(): void
    {
        [$empresa] = $this->prepararEmpresa('REPORTE-DIM-PERMISOS');
        $soloVentas = $this->tokenConPermisos($empresa, 'ventas operativas dimension', ['reportes.ver', 'ventas.ver']);

        $this->getJson('/api/reportes/ventas/dimensiones?dimension=sucursal&desde=2026-12-01&hasta=2026-12-02')->assertUnauthorized();
        $this->conToken($soloVentas)
            ->getJson('/api/reportes/ventas/dimensiones?dimension=cliente&desde=2026-12-01&hasta=2026-12-02')
            ->assertForbidden();
        $this->conToken($soloVentas)
            ->getJson('/api/reportes/ventas/dimensiones?dimension=sucursal&desde=2026-12-01&hasta=2026-12-02')
            ->assertOk();
        $this->conToken($soloVentas)
            ->getJson('/api/reportes/pendientes-operativos?desde=2026-12-01&hasta=2026-12-02')
            ->assertOk()
            ->assertJsonStructure(['reporte' => ['despachos_pendientes']]);
    }

    public function test_flujo_tesoreria_exige_permiso_de_caja_o_bancos_y_rechaza_empresa_enviada(): void
    {
        [$empresa] = $this->prepararEmpresa('REPORTE-FLUJO-PERMISOS');
        $lectorCaja = $this->tokenConPermisos($empresa, 'lector caja reporte flujo', ['reportes.ver', 'caja.ver']);
        $exportadorCaja = $this->tokenConPermisos($empresa, 'exportador caja reporte flujo', ['reportes.exportar', 'caja.ver']);
        $sinTesoreria = $this->tokenConPermisos($empresa, 'lector reporte sin tesoreria', ['reportes.ver']);

        $this->getJson('/api/reportes/tesoreria/flujo?desde=2026-12-01&hasta=2026-12-02')->assertUnauthorized();
        $this->conToken($sinTesoreria)
            ->getJson('/api/reportes/tesoreria/flujo?desde=2026-12-01&hasta=2026-12-02')
            ->assertForbidden();
        $this->conToken($lectorCaja)
            ->getJson('/api/reportes/tesoreria/flujo?desde=2026-12-01&hasta=2026-12-02&empresa_id='.$empresa->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->conToken($lectorCaja)
            ->getJson('/api/reportes/tesoreria/flujo?desde=2026-12-01&hasta=2026-12-02&moneda=USD')
            ->assertOk()
            ->assertJsonPath('reporte.por_moneda', [])
            ->assertJsonPath('reporte.moneda_filtro', 'USD');
        $this->conToken($lectorCaja)
            ->get('/api/reportes/tesoreria/flujo/exportar?desde=2026-12-01&hasta=2026-12-02')
            ->assertForbidden();
        $csv = $this->conToken($exportadorCaja)
            ->get('/api/reportes/tesoreria/flujo/exportar?desde=2026-12-01&hasta=2026-12-02&moneda=PEN')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();
        $this->assertStringContainsString('tipo_registro,moneda,tipo,sentido', $csv);
    }

    public function test_compras_por_proveedor_y_producto_separan_moneda_y_aislan_la_empresa_activa(): void
    {
        [$empresaA, $tokenA] = $this->registrarRecepcionCompra('REPORTE-COMPRA-DIM-A', '4.00');
        [$empresaB, $tokenB] = $this->registrarRecepcionCompra('REPORTE-COMPRA-DIM-B', '9.00');
        $proveedorA = DB::table('terceros')->where('empresa_id', $empresaA->id)->where('es_proveedor', true)->first();
        $productoA = DB::table('productos')->where('empresa_id', $empresaA->id)->first();
        $almacenA = DB::table('almacenes')->where('empresa_id', $empresaA->id)->first();
        $ordenUsd = $this->conToken($tokenA)->postJson('/api/compras', [
            'numero' => 'OC-REPORTE-DIM-USD', 'tercero_id' => $proveedorA->id, 'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $productoA->id, 'cantidad' => '1', 'precio_unitario' => '4.00']],
        ])->assertCreated()->json('compra');
        DB::table('ordenes_compra')->where('empresa_id', $empresaA->id)->where('id', $ordenUsd['id'])->update(['moneda' => 'USD']);
        $this->conToken($tokenA)->postJson('/api/compras/'.$ordenUsd['id'].'/aprobar')->assertOk();
        $detalleUsd = DB::table('compra_detalles')->where('empresa_id', $empresaA->id)->where('orden_compra_id', $ordenUsd['id'])->first();
        $this->conToken($tokenA)->postJson('/api/compras/'.$ordenUsd['id'].'/recepciones', [
            'numero' => 'REC-REPORTE-DIM-USD', 'almacen_id' => $almacenA->id, 'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalleUsd->id, 'cantidad' => '1', 'costo_unitario' => '4.00']],
        ])->assertCreated();

        $proveedor = $this->conToken($tokenA)
            ->getJson('/api/reportes/compras/dimensiones?dimension=proveedor&desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('reporte.dimension', 'proveedor')
            ->assertJsonPath('reporte.datos.0.dimension', 'Proveedor REPORTE-COMPRA-DIM-A')
            ->assertJsonPath('reporte.datos.0.cantidad_recepciones', 2)
            ->assertJsonPath('reporte.datos.0.importe_recibido_operativo', '8.00');
        $this->assertSame(['PEN', 'USD'], array_column($proveedor->json('reporte.datos'), 'moneda'));
        $this->assertSame(['8.00', '4.00'], array_column($proveedor->json('reporte.datos'), 'importe_recibido_operativo'));
        $this->assertStringNotContainsString('REPORTE-COMPRA-DIM-B', $proveedor->getContent());

        $producto = $this->conToken($tokenA)
            ->getJson('/api/reportes/compras/dimensiones?dimension=producto&desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()
            ->assertJsonPath('reporte.datos.0.codigo_producto', 'SKU-REPORTE-COMPRA-DIM-A')
            ->assertJsonPath('reporte.datos.0.cantidad_recibida', '2.000000')
            ->assertJsonPath('reporte.datos.0.importe_recibido_operativo', '8.00');
        $this->assertSame(['PEN', 'USD'], array_column($producto->json('reporte.datos'), 'moneda'));
        $this->assertStringNotContainsString('REPORTE-COMPRA-DIM-B', $producto->getContent());

        $this->conToken($tokenB)
            ->getJson('/api/reportes/compras/dimensiones?dimension=proveedor&desde=2026-12-07&hasta=2026-12-07&empresa_id='.$empresaA->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $soloReportes = $this->tokenConPermisos($empresaA, 'solo reportes compra dim', ['reportes.ver']);
        $this->conToken($soloReportes)
            ->getJson('/api/reportes/compras/dimensiones?dimension=proveedor&desde=2026-12-07&hasta=2026-12-07')
            ->assertForbidden();

        DB::table('terceros')->where('empresa_id', $empresaA->id)->where('es_proveedor', true)
            ->update(['razon_social' => '=HYPERLINK("https://example.invalid")']);
        $csv = $this->conToken($tokenA)
            ->get('/api/reportes/compras/dimensiones/exportar?dimension=proveedor&desde=2026-12-07&hasta=2026-12-07')
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('dimension,dimension_id,dimension_nombre', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('REPORTE-COMPRA-DIM-B', $csv);
        $this->assertNotNull($empresaB);
    }

    public function test_rotacion_y_reposicion_usa_kardex_efectivo_y_existencia_disponible_menos_reservas(): void
    {
        [$empresa, $token] = $this->registrarVentaDespachada('REPORTE-ROTACION', '2', '3.00');
        $producto = DB::table('productos')->where('empresa_id', $empresa->id)->first();
        $almacen = DB::table('almacenes')->where('empresa_id', $empresa->id)->first();
        $usuarioId = DB::table('empresa_usuario')->where('empresa_id', $empresa->id)->value('user_id');
        $empresa->refresh();
        $fechaCorte = now($empresa->zona_horaria ?: 'UTC')->toDateString();
        $pedido = DB::table('pedidos_venta')->where('empresa_id', $empresa->id)->first();
        $detalle = DB::table('pedido_venta_detalles')->where('empresa_id', $empresa->id)->where('pedido_venta_id', $pedido->id)->first();

        DB::table('operaciones_inventario')->where('empresa_id', $empresa->id)->where('tipo', 'saldo_inicial')
            ->update(['fecha_efectiva' => '2026-12-01 12:00:00']);
        DB::table('operaciones_inventario')->where('empresa_id', $empresa->id)->where('tipo', 'salida')
            ->update(['fecha_efectiva' => '2026-12-07 12:00:00']);
        DB::table('inventario_niveles_stock')->insert([
            'empresa_id' => $empresa->id, 'almacen_id' => $almacen->id, 'producto_id' => $producto->id,
            'cantidad_minima' => '6.000000', 'cantidad_maxima' => '10.000000', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('inventario_reservas')->insert([
            'empresa_id' => $empresa->id, 'pedido_venta_id' => $pedido->id, 'pedido_venta_detalle_id' => $detalle->id,
            'almacen_id' => $almacen->id, 'producto_id' => $producto->id, 'usuario_id' => $usuarioId,
            'cantidad_reservada' => '4.000000', 'cantidad_consumida' => '0.000000', 'cantidad_liberada' => '0.000000',
            'estado' => 'activa', 'clave_idempotencia' => 'reporte-rotacion-reserva', 'hash_solicitud' => str_repeat('a', 64),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $unidad = DB::table('unidades_medida')->where('empresa_id', $empresa->id)->first();
        $productoFinal = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id, 'codigo' => 'SKU-FINAL-REPORTE-ROTACION', 'nombre' => 'Producto final de prueba',
            'tipo' => 'producto', 'precio_venta' => '10.00', 'controla_existencias' => true, 'activo' => true,
        ]);
        $formula = $this->conToken($token)->postJson('/api/fabricacion/formulas', [
            'codigo' => 'FORM-REPORTE-ROTACION', 'nombre' => 'Formula de prueba para reserva', 'producto_id' => $productoFinal->id,
            'version' => [
                'rendimiento' => '1.000000', 'unidad_medida_id' => $unidad->id,
                'componentes' => [['producto_id' => $producto->id, 'cantidad' => '1.000000', 'merma_porcentaje' => '0.0000']],
            ],
        ])->assertCreated();
        $formulaId = (int) $formula->json('formula.id');
        $versionId = (int) DB::table('formulas_produccion_versiones')->where('empresa_id', $empresa->id)->where('formula_id', $formulaId)->value('id');
        $this->conToken($token)->postJson("/api/fabricacion/formulas/{$formulaId}/versiones/{$versionId}/publicar")->assertOk();
        $ordenProduccion = $this->conToken($token)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-REPORTE-ROTACION', 'formula_produccion_id' => $formulaId, 'version_id' => $versionId,
            'cantidad_objetivo' => '2.000000',
        ])->assertCreated();
        $ordenProduccionId = (int) $ordenProduccion->json('orden.id');
        $componenteId = (int) DB::table('orden_produccion_componentes')->where('empresa_id', $empresa->id)
            ->where('orden_produccion_id', $ordenProduccionId)->value('id');
        $this->conToken($token)->postJson("/api/fabricacion/ordenes/{$ordenProduccionId}/reservas", [
            'componente_id' => $componenteId, 'almacen_id' => $almacen->id, 'cantidad' => '2.000000',
            'clave_idempotencia' => 'reporte-rotacion-reserva-produccion',
        ])->assertCreated();
        $productoNuevo = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id, 'codigo' => 'SKU-ROT-ENTRADA-PERIODO', 'nombre' => 'Producto con entrada en periodo',
            'tipo' => 'producto', 'precio_venta' => '10.00', 'controla_existencias' => true, 'activo' => true,
        ]);
        $this->conToken($token)->postJson('/api/inventario/entradas', [
            'almacen_id' => $almacen->id, 'producto_id' => $productoNuevo->id, 'cantidad' => '5.000000',
            'costo_unitario' => '2.000000', 'referencia' => 'REPORTE-ENTRADA-PERIODO',
        ])->assertCreated();
        DB::table('operaciones_inventario')->where('empresa_id', $empresa->id)->where('referencia', 'REPORTE-ENTRADA-PERIODO')
            ->update(['fecha_efectiva' => '2026-12-05 12:00:00']);

        $respuesta = $this->conToken($token)
            ->getJson('/api/reportes/inventario/rotacion-reposicion?desde=2026-12-02&hasta=2026-12-07&fecha_corte='.$fechaCorte)
            ->assertOk()
            ->assertJsonPath('reporte.fecha_corte_reposicion', $fechaCorte)
            ->assertJsonPath('reporte.datos.0.salidas_rotacion_operativa', '2.000000')
            ->assertJsonPath('reporte.datos.0.cantidad_inicial_periodo', '10.000000')
            ->assertJsonPath('reporte.datos.0.cantidad_final_periodo', '8.000000')
            ->assertJsonPath('reporte.datos.0.cantidad_promedio_periodo', '9.000000')
            ->assertJsonPath('reporte.datos.0.cantidad_fisica_corte', '8.000000')
            ->assertJsonPath('reporte.datos.0.cantidad_reservada_corte', '6.000000')
            ->assertJsonPath('reporte.datos.0.cantidad_disponible_corte', '2.000000')
            ->assertJsonPath('reporte.datos.0.estado_reposicion', 'bajo')
            ->assertJsonPath('reporte.datos.0.cantidad_reposicion_sugerida', '8.000000');
        $this->assertStringContainsString('promedio simple', $respuesta->json('reporte.naturaleza'));
        $filaEntrada = collect($respuesta->json('reporte.datos'))->firstWhere('producto_codigo', 'SKU-ROT-ENTRADA-PERIODO');
        $this->assertSame('0.000000', $filaEntrada['cantidad_inicial_periodo']);
        $this->assertSame('5.000000', $filaEntrada['cantidad_final_periodo']);

        $this->conToken($token)
            ->getJson('/api/reportes/inventario/rotacion-reposicion?desde=2026-12-02&hasta=2026-12-07&empresa_id='.$empresa->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $sinInventario = $this->tokenConPermisos($empresa, 'solo reportes rotacion', ['reportes.ver']);
        $this->conToken($sinInventario)
            ->getJson('/api/reportes/inventario/rotacion-reposicion?desde=2026-12-02&hasta=2026-12-07')
            ->assertForbidden();

        $csv = $this->conToken($token)
            ->get('/api/reportes/inventario/rotacion-reposicion/exportar?desde=2026-12-02&hasta=2026-12-07&fecha_corte='.$fechaCorte)
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('cantidad_fisica_corte,cantidad_reservada_corte,cantidad_disponible_corte', $csv);
        $this->assertStringContainsString('6.000000', $csv);
    }

    private function registrarVentaDespachada(string $prefijo, string $cantidad, string $costo, bool $conSucursal = false): array
    {
        [$empresa, $token] = $this->prepararEmpresa($prefijo);
        $cliente = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => $prefijo,
            'razon_social' => 'Cliente '.$prefijo,
            'es_cliente' => true,
            'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-'.$prefijo,
            'descripcion' => 'Unidad',
            'simbolo' => 'und',
            'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'SKU-'.$prefijo,
            'nombre' => 'Producto '.$prefijo,
            'tipo' => 'producto',
            'precio_venta' => '10.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);
        $sucursal = $conSucursal ? $empresa->sucursales()->create([
            'codigo' => 'SUC-'.$prefijo,
            'nombre' => 'Sucursal '.$prefijo,
            'activo' => true,
        ]) : null;
        $almacen = $empresa->almacenes()->create([
            'codigo' => 'ALM-'.$prefijo,
            'nombre' => 'Almacen '.$prefijo,
            'sucursal_id' => $sucursal?->getKey(),
            'activo' => true,
        ]);

        $this->conToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10',
            'costo_unitario' => $costo,
            'referencia' => 'Apertura '.$prefijo,
        ])->assertCreated();

        $pedido = $this->conToken($token)->postJson('/api/ventas', [
            'numero' => 'PED-'.$prefijo,
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => $cantidad]],
        ])->assertCreated()->json('pedido');

        $this->conToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();
        $this->conToken($token)->postJson('/api/ventas/'.$pedido['id'].'/despachos', [
            'numero' => 'DES-'.$prefijo,
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $pedido['detalles'][0]['id'], 'cantidad' => $cantidad]],
        ])->assertCreated();

        return [$empresa, $token, $sucursal];
    }

    private function confirmarUltimoDocumentoVenta(Empresa $empresa, string $token, string $clave, string $cantidad): void
    {
        $pedido = DB::table('pedidos_venta')
            ->where('empresa_id', $empresa->getKey())
            ->orderByDesc('id')
            ->first();
        $detalle = DB::table('pedido_venta_detalles')
            ->where('empresa_id', $empresa->getKey())
            ->where('pedido_venta_id', $pedido->id)
            ->first();

        $this->conToken($token)
            ->postJson('/api/ventas/'.$pedido->id.'/documentos-financieros/confirmar', [
                'idempotency_key' => $clave,
                'fecha' => '2026-12-07',
                'condicion_pago' => 'contado',
                'detalles' => [[
                    'pedido_venta_detalle_id' => $detalle->id,
                    'cantidad' => $cantidad,
                ]],
            ])
            ->assertCreated();
    }

    /** @param list<array{fecha_vencimiento: string, porcentaje: string}> $cuotas */
    private function confirmarUltimoDocumentoVentaCredito(Empresa $empresa, string $token, string $clave, string $cantidad, array $cuotas): void
    {
        $pedido = DB::table('pedidos_venta')
            ->where('empresa_id', $empresa->getKey())
            ->orderByDesc('id')
            ->first();
        $detalle = DB::table('pedido_venta_detalles')
            ->where('empresa_id', $empresa->getKey())
            ->where('pedido_venta_id', $pedido->id)
            ->first();

        $this->conToken($token)
            ->postJson('/api/ventas/'.$pedido->id.'/documentos-financieros/confirmar', [
                'idempotency_key' => $clave,
                'fecha' => '2026-12-07',
                'condicion_pago' => 'credito',
                'cuotas' => $cuotas,
                'detalles' => [[
                    'pedido_venta_detalle_id' => $detalle->id,
                    'cantidad' => $cantidad,
                ]],
            ])
            ->assertCreated();
    }

    private function confirmarFacturaProveedor(Empresa $empresa, string $token, string $numero, ?array $cuotas = null): void
    {
        $proveedor = DB::table('terceros')
            ->where('empresa_id', $empresa->getKey())
            ->where('es_proveedor', true)
            ->first();
        $recepciones = DB::table('recepcion_compra_detalles as rcd')
            ->join('recepciones_compra as rc', function ($join): void {
                $join->on('rc.empresa_id', '=', 'rcd.empresa_id')
                    ->on('rc.id', '=', 'rcd.recepcion_compra_id');
            })
            ->where('rc.empresa_id', $empresa->getKey())
            ->orderBy('rc.id')
            ->orderBy('rcd.id')
            ->select([
                'rc.orden_compra_id', 'rcd.recepcion_compra_id', 'rcd.compra_detalle_id',
                'rcd.cantidad', 'rcd.costo_total',
            ])
            ->get();
        $total = $recepciones->reduce(
            fn (BigDecimal $acumulado, object $linea): BigDecimal => $acumulado->plus((string) $linea->costo_total)->toScale(2),
            BigDecimal::zero()->toScale(2),
        );

        $datosFactura = [
            'proveedor_id' => $proveedor->id,
            'orden_compra_id' => $recepciones->first()->orden_compra_id,
            'documento_tipo' => '01',
            'documento_serie' => 'RPT',
            'documento_numero' => $numero,
            'fecha_documento' => '2026-12-07',
            'moneda' => 'PEN',
            'condicion_pago' => $cuotas === null ? 'contado' : 'credito',
            'total' => (string) $total,
            'detalles' => $recepciones->map(fn (object $linea): array => [
                'recepcion_compra_id' => $linea->recepcion_compra_id,
                'compra_detalle_id' => $linea->compra_detalle_id,
                'cantidad' => (string) $linea->cantidad,
                'importe' => (string) $linea->costo_total,
            ])->all(),
        ];
        if ($cuotas !== null) {
            $datosFactura['cuotas'] = $cuotas;
        }

        $factura = $this->conToken($token)->postJson('/api/facturas-proveedor', $datosFactura)->assertCreated();

        $this->conToken($token)
            ->postJson('/api/facturas-proveedor/'.$factura->json('factura.id').'/confirmar')
            ->assertCreated();
    }

    /** @return array{Empresa, string} */
    private function registrarRecepcionCompra(string $prefijo, string $costo): array
    {
        [$empresa, $token] = $this->prepararEmpresa($prefijo);
        $proveedor = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => $prefijo,
            'razon_social' => 'Proveedor '.$prefijo,
            'es_proveedor' => true,
            'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-'.$prefijo,
            'descripcion' => 'Unidad',
            'simbolo' => 'und',
            'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'SKU-'.$prefijo,
            'nombre' => 'Producto '.$prefijo,
            'tipo' => 'producto',
            'precio_venta' => '10.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);
        $almacen = $empresa->almacenes()->create([
            'codigo' => 'ALM-'.$prefijo,
            'nombre' => 'Almacen '.$prefijo,
            'activo' => true,
        ]);

        $orden = $this->conToken($token)->postJson('/api/compras', [
            'numero' => 'OC-'.$prefijo,
            'tercero_id' => $proveedor->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $producto->id,
                'cantidad' => '2',
                'precio_unitario' => $costo,
            ]],
        ])->assertCreated()->json('compra');

        $detalleId = (int) DB::table('compra_detalles')
            ->where('empresa_id', $empresa->id)
            ->where('orden_compra_id', $orden['id'])
            ->value('id');

        $this->conToken($token)->postJson('/api/compras/'.$orden['id'].'/aprobar')->assertOk();
        foreach (['REC-1-', 'REC-2-'] as $serie) {
            $this->conToken($token)->postJson('/api/compras/'.$orden['id'].'/recepciones', [
                'numero' => $serie.$prefijo,
                'almacen_id' => $almacen->id,
                'fecha' => '2026-12-07',
                'detalles' => [[
                    'detalle_id' => $detalleId,
                    'cantidad' => '1',
                    'costo_unitario' => $costo,
                ]],
            ])->assertCreated();
        }

        return [$empresa, $token];
    }

    /** @return array{Empresa, string} */
    private function prepararEmpresa(string $prefijo): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa '.$prefijo,
            'numero_documento' => (string) self::$documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $token = $usuario->createToken('reportes')->plainTextToken;
        $usuario->tokens()->latest('id')->firstOrFail()->forceFill(['empresa_id' => $empresa->id])->save();

        return [$empresa, $token];
    }

    /** @param list<string> $nombresPermisos */
    private function tokenConPermisos(Empresa $empresa, string $nombreRol, array $nombresPermisos): string
    {
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($empresa->id);
        $rol = Role::query()->create([
            'name' => $nombreRol.'-'.$empresa->id,
            'guard_name' => 'web',
            'empresa_id' => $empresa->id,
        ]);
        $rol->syncPermissions(array_map(fn (string $permiso): Permission => Permission::findOrCreate($permiso, 'web'), $nombresPermisos));
        $usuario->assignRole($rol);
        $usuario->unsetRelation('roles')->unsetRelation('permissions');
        $token = $usuario->createToken($nombreRol)->plainTextToken;
        $usuario->tokens()->latest('id')->firstOrFail()->forceFill(['empresa_id' => $empresa->id])->save();
        $registrar->setPermissionsTeamId(null);

        return $token;
    }

    private function conToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
