<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\User;
use App\Services\CatalogoDemostrativoService;
use App\Services\EscenariosComercialesDemostrativosService;
use App\Services\VentaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use LogicException;
use Tests\TestCase;

class EscenariosComercialesDemostrativosServiceTest extends TestCase
{
    use RefreshDatabase;

    private static int $empresaSecuencia = 1;

    public function test_crea_escenarios_de_compra_venta_y_obligaciones_de_forma_idempotente(): void
    {
        $empresa = $this->crearEmpresa();
        $usuario = User::factory()->create();
        $this->agregarMembresia($empresa, $usuario);
        $servicio = app(EscenariosComercialesDemostrativosService::class);

        $primera = $servicio->sembrar($empresa, $usuario);
        $segunda = $servicio->sembrar($empresa, $usuario);

        $this->assertSame($primera['orden_compra_id'], $segunda['orden_compra_id']);
        $this->assertSame($primera['recepcion_compra_id'], $segunda['recepcion_compra_id']);
        $this->assertSame($primera['factura_proveedor_id'], $segunda['factura_proveedor_id']);
        $this->assertSame($primera['cuenta_por_pagar_id'], $segunda['cuenta_por_pagar_id']);
        $this->assertSame($primera['pedido_venta_id'], $segunda['pedido_venta_id']);
        $this->assertSame($primera['nota_venta_id'], $segunda['nota_venta_id']);
        $this->assertSame($primera['documento_financiero_venta_id'], $segunda['documento_financiero_venta_id']);
        $this->assertSame($primera['cuenta_por_cobrar_id'], $segunda['cuenta_por_cobrar_id']);
        $this->assertSame($primera['movimiento_fondo_demo_id'], $segunda['movimiento_fondo_demo_id']);
        $this->assertSame($primera['cobro_id'], $segunda['cobro_id']);
        $this->assertSame($primera['pago_id'], $segunda['pago_id']);
        $this->assertSame(0, count($segunda['catalogo']['creados']));
        $this->assertSame(8, count($segunda['catalogo']['existentes']));
        $this->assertDatabaseCount('ordenes_compra', 1);
        $this->assertDatabaseCount('recepciones_compra', 1);
        $this->assertDatabaseCount('facturas_proveedor', 1);
        $this->assertDatabaseCount('cuentas_por_pagar', 1);
        $this->assertDatabaseCount('cuenta_por_pagar_cuotas', 2);
        $this->assertDatabaseCount('pedidos_venta', 1);
        $this->assertDatabaseCount('notas_venta', 1);
        $this->assertDatabaseCount('documentos_financieros_venta', 1);
        $this->assertDatabaseCount('cuentas_por_cobrar', 1);
        $this->assertDatabaseCount('cuentas_por_cobrar_cuotas', 2);
        $this->assertDatabaseCount('operaciones_inventario', 2);
        $this->assertDatabaseCount('cuentas_bancarias', 1);
        $this->assertDatabaseCount('medios_pago', 1);
        $this->assertDatabaseCount('movimientos_manuales_tesoreria', 1);
        $this->assertDatabaseCount('cobros', 1);
        $this->assertDatabaseCount('cobro_aplicaciones', 1);
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseCount('pago_aplicaciones', 1);
        $this->assertDatabaseCount('movimientos_tesoreria', 3);
        $this->assertDatabaseHas('cobros', [
            'id' => $primera['cobro_id'],
            'importe_total' => '20.00',
            'clave_idempotencia' => 'DEMO-COBRO-001',
        ]);
        $this->assertDatabaseHas('cobro_aplicaciones', [
            'cobro_id' => $primera['cobro_id'],
            'importe_operacion' => '20.00',
            'importe_cuenta' => '20.00',
        ]);
        $this->assertDatabaseHas('pagos', [
            'id' => $primera['pago_id'],
            'importe_total' => '20.00',
            'clave_idempotencia' => 'DEMO-PAGO-001',
        ]);
        $this->assertDatabaseHas('pago_aplicaciones', [
            'pago_id' => $primera['pago_id'],
            'importe_operacion' => '20.00',
            'importe_cuenta' => '20.00',
        ]);
        $this->assertDatabaseHas('facturas_proveedor', [
            'id' => $primera['factura_proveedor_id'],
            'documento_tipo' => '99',
            'documento_serie' => 'DEMO',
            'documento_numero' => 'DEMO-000001',
            'estado' => 'confirmada',
        ]);
        $this->assertDatabaseHas('pedidos_venta', [
            'id' => $primera['pedido_venta_id'],
            'estado' => 'despachado',
            'observacion' => 'CAMDIX-DEMO|VENTA|001',
        ]);
    }

    public function test_escenarios_demo_se_aislan_por_empresa(): void
    {
        $empresaA = $this->crearEmpresa();
        $empresaB = $this->crearEmpresa();
        $usuario = User::factory()->create();
        $this->agregarMembresia($empresaA, $usuario);
        $this->agregarMembresia($empresaB, $usuario);
        $servicio = app(EscenariosComercialesDemostrativosService::class);

        $resultadoA = $servicio->sembrar($empresaA, $usuario);
        $resultadoB = $servicio->sembrar($empresaB, $usuario);

        $this->assertNotSame($resultadoA['orden_compra_id'], $resultadoB['orden_compra_id']);
        $this->assertSame(1, $empresaA->fresh()->ordenesCompra()->count());
        $this->assertSame(1, $empresaB->fresh()->ordenesCompra()->count());
        $this->assertDatabaseCount('cuentas_por_cobrar', 2);
        $this->assertDatabaseCount('cuentas_por_pagar', 2);
        $this->assertDatabaseCount('cobros', 2);
        $this->assertDatabaseCount('pagos', 2);
        $this->assertDatabaseCount('movimientos_manuales_tesoreria', 2);
        $this->assertDatabaseHas('cuentas_por_cobrar', ['id' => $resultadoA['cuenta_por_cobrar_id'], 'empresa_id' => $empresaA->getKey()]);
        $this->assertDatabaseHas('cuentas_por_cobrar', ['id' => $resultadoB['cuenta_por_cobrar_id'], 'empresa_id' => $empresaB->getKey()]);
    }

    public function test_rechaza_usuario_sin_membresia_activa_sin_crear_datos(): void
    {
        $empresa = $this->crearEmpresa();
        $usuario = User::factory()->create();
        $this->agregarMembresia($empresa, $usuario, false);

        try {
            app(EscenariosComercialesDemostrativosService::class)->sembrar($empresa, $usuario);
            $this->fail('Un usuario sin membresía activa no debe registrar escenarios.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('membresía activa', $exception->getMessage());
        }

        $this->assertDatabaseCount('productos', 0);
        $this->assertDatabaseCount('ordenes_compra', 0);
        $this->assertDatabaseCount('pedidos_venta', 0);
    }

    public function test_no_utiliza_un_articulo_demo_personalizado_como_si_fuera_una_fixture_original(): void
    {
        $empresa = $this->crearEmpresa();
        $usuario = User::factory()->create();
        $this->agregarMembresia($empresa, $usuario);
        app(CatalogoDemostrativoService::class)->sembrar($empresa);
        $empresa->productos()->where('codigo', 'DEMO-PROD-001')->update(['nombre' => 'Artículo personalizado']);

        try {
            app(EscenariosComercialesDemostrativosService::class)->sembrar($empresa, $usuario);
            $this->fail('El escenario no debe usar una fixture modificada como producto demostrativo original.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('no tiene sus registros activos y compatibles', $exception->getMessage());
        }

        $this->assertDatabaseCount('ordenes_compra', 0);
        $this->assertDatabaseCount('pedidos_venta', 0);
        $this->assertDatabaseHas('productos', [
            'empresa_id' => $empresa->getKey(),
            'codigo' => 'DEMO-PROD-001',
            'nombre' => 'Artículo personalizado',
        ]);
    }

    public function test_no_sobrescribe_una_cuenta_bancaria_con_codigo_reservado_y_revierte_el_escenario(): void
    {
        $empresa = $this->crearEmpresa();
        $usuario = User::factory()->create();
        $this->agregarMembresia($empresa, $usuario);
        $cuentaExistente = $empresa->cuentasBancarias()->create([
            'codigo' => 'DEMO-BAN-001',
            'nombre' => 'Cuenta bancaria de la empresa',
            'entidad_financiera' => 'Banco real',
            'moneda' => 'PEN',
            'ultimos_cuatro' => '4321',
            'activo' => true,
        ]);

        try {
            app(EscenariosComercialesDemostrativosService::class)->sembrar($empresa, $usuario);
            $this->fail('El escenario no debe reutilizar una cuenta con datos empresariales distintos.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('datos distintos', $exception->getMessage());
        }

        $this->assertDatabaseHas('cuentas_bancarias', [
            'id' => $cuentaExistente->getKey(),
            'nombre' => 'Cuenta bancaria de la empresa',
            'ultimos_cuatro' => '4321',
        ]);
        $this->assertDatabaseCount('productos', 0);
        $this->assertDatabaseCount('ordenes_compra', 0);
        $this->assertDatabaseCount('pedidos_venta', 0);
        $this->assertDatabaseCount('cuentas_por_cobrar', 0);
        $this->assertDatabaseCount('cuentas_por_pagar', 0);
        $this->assertDatabaseCount('medios_pago', 0);
        $this->assertDatabaseCount('movimientos_manuales_tesoreria', 0);
        $this->assertDatabaseCount('cobros', 0);
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_conflicto_de_marca_retrotrae_compra_recepcion_inventario_y_cxp(): void
    {
        $empresa = $this->crearEmpresa();
        $usuario = User::factory()->create();
        $this->agregarMembresia($empresa, $usuario);
        app(CatalogoDemostrativoService::class)->sembrar($empresa);
        $cliente = $empresa->terceros()->where('razon_social', 'Cliente demostrativo CAMDIX')->firstOrFail();
        $producto = $empresa->productos()->where('codigo', 'DEMO-PROD-001')->firstOrFail();

        $pedidoExistente = app(VentaService::class)->crear($empresa, $usuario, [
            'tercero_id' => $cliente->getKey(),
            'fecha' => now()->toDateString(),
            'observacion' => 'CAMDIX-DEMO|VENTA|001',
            'detalles' => [['producto_id' => $producto->getKey(), 'cantidad' => '1']],
        ]);

        try {
            app(EscenariosComercialesDemostrativosService::class)->sembrar($empresa, $usuario);
            $this->fail('Una marca de pedido ocupada por un documento distinto debe abortar el escenario.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('no coincide', $exception->getMessage());
        }

        $this->assertDatabaseCount('ordenes_compra', 0);
        $this->assertDatabaseCount('recepciones_compra', 0);
        $this->assertDatabaseCount('facturas_proveedor', 0);
        $this->assertDatabaseCount('cuentas_por_pagar', 0);
        $this->assertDatabaseCount('operaciones_inventario', 0);
        $this->assertDatabaseCount('movimientos_manuales_tesoreria', 0);
        $this->assertDatabaseCount('cobros', 0);
        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('pedidos_venta', 1);
        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedidoExistente->getKey()]);
    }

    public function test_modo_operaciones_exige_un_usuario_explicito(): void
    {
        $empresa = $this->crearEmpresa();

        $codigo = Artisan::call('camdix:datos-demo', [
            'empresa_id' => $empresa->getKey(),
            '--operaciones' => true,
        ]);

        $this->assertSame(1, $codigo);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('productos', 0);
    }

    public function test_comando_genera_el_escenario_solo_para_el_usuario_existente_indicado(): void
    {
        $empresa = $this->crearEmpresa();
        $usuario = User::factory()->create();
        $this->agregarMembresia($empresa, $usuario);

        $codigo = Artisan::call('camdix:datos-demo', [
            'empresa_id' => $empresa->getKey(),
            '--operaciones' => true,
            '--usuario-id' => $usuario->getKey(),
        ]);

        $this->assertSame(0, $codigo);
        $this->assertStringContainsString('Cobros y pagos son registros locales de demostración; no se ejecutan pagos bancarios reales ni se emiten documentos fiscales.', Artisan::output());
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('ordenes_compra', 1);
        $this->assertDatabaseCount('cuentas_por_cobrar', 1);
        $this->assertDatabaseCount('cuentas_por_pagar', 1);
    }

    private function crearEmpresa(): Empresa
    {
        $numero = sprintf('20%09d', self::$empresaSecuencia++);

        return Empresa::query()->create([
            'razon_social' => 'Empresa escenario demo '.$numero,
            'numero_documento' => $numero,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
    }

    private function agregarMembresia(Empresa $empresa, User $usuario, bool $activa = true): void
    {
        EmpresaUsuario::query()->create([
            'empresa_id' => $empresa->getKey(),
            'user_id' => $usuario->getKey(),
            'rol' => 'demo',
            'activo' => $activa,
        ]);
    }
}
