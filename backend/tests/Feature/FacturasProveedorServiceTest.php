<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\FacturaProveedor;
use App\Models\OrdenCompra;
use App\Models\RecepcionCompra;
use App\Models\RecepcionCompraDetalle;
use App\Models\Tercero;
use App\Models\User;
use App\Services\CompraService;
use App\Services\FacturaProveedorService;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class FacturasProveedorServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 97000000000;

    public function test_confirmar_factura_de_contado_reconoce_una_cuenta_y_un_vencimiento_una_sola_vez(): void
    {
        [$empresa, $usuario, $proveedor, $orden, $recepcion] = $this->prepararRecepcion('CONTADO', '10', '20');
        $detalle = $recepcion->detalles()->firstOrFail();
        $servicio = app(FacturaProveedorService::class);
        $factura = $servicio->crearBorrador($empresa, $usuario, $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '5', '100.00'));

        $this->assertSame(FacturaProveedor::ESTADO_BORRADOR, $factura->estado);
        $this->assertDatabaseCount('cuentas_por_pagar', 0);
        $this->assertDatabaseCount('cuenta_por_pagar_cuotas', 0);

        $cuenta = $servicio->confirmar($empresa, $usuario, (int) $factura->getKey());
        $otraRespuesta = $servicio->confirmar($empresa, $usuario, (int) $factura->getKey());

        $this->assertSame($cuenta->getKey(), $otraRespuesta->getKey());
        $this->assertSame('100.00', $cuenta->total);
        $this->assertSame('100.00', $cuenta->total_moneda_base);
        $this->assertDatabaseHas('facturas_proveedor', [
            'id' => $factura->getKey(),
            'estado' => FacturaProveedor::ESTADO_CONFIRMADA,
            'documento_tipo' => '01',
            'documento_serie' => 'F001',
            'documento_numero' => '00000001',
        ]);
        $this->assertDatabaseCount('cuentas_por_pagar', 1);
        $this->assertDatabaseCount('cuenta_por_pagar_cuotas', 1);
        $cuota = $cuenta->cuotas()->firstOrFail();
        $this->assertSame(1, $cuota->numero);
        $this->assertSame('2026-12-07', $cuota->fecha_vencimiento->format('Y-m-d'));
        $this->assertSame('100.0000', $cuota->porcentaje);
        $this->assertSame('100.00', $cuota->importe);
    }

    public function test_credito_copia_vencimientos_y_asigna_el_residuo_al_ultimo(): void
    {
        [$empresa, $usuario, $proveedor, $orden, $recepcion] = $this->prepararRecepcion('CREDITO', '10', '20');
        $detalle = $recepcion->detalles()->firstOrFail();
        $datos = $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '5', '100.00');
        $datos['total'] = '100.00';
        $datos['condicion_pago'] = 'credito';
        $datos['cuotas'] = [
            ['fecha_vencimiento' => '2027-01-07', 'porcentaje' => '33.3333'],
            ['fecha_vencimiento' => '2027-02-07', 'porcentaje' => '33.3333'],
            ['fecha_vencimiento' => '2027-03-07', 'porcentaje' => '33.3334'],
        ];

        $factura = app(FacturaProveedorService::class)->crearBorrador($empresa, $usuario, $datos);
        $cuenta = app(FacturaProveedorService::class)->confirmar($empresa, $usuario, (int) $factura->getKey());

        $cuotas = $cuenta->cuotas()->orderBy('numero')->get();
        $this->assertSame(['33.33', '33.33', '33.34'], $cuotas->pluck('importe')->all());
        $this->assertSame(['2027-01-07', '2027-02-07', '2027-03-07'], $cuotas->map(fn ($cuota) => $cuota->fecha_vencimiento->format('Y-m-d'))->all());
        $suma = $cuotas->reduce(fn (BigDecimal $total, $cuota): BigDecimal => $total->plus($cuota->importe), BigDecimal::zero());
        $this->assertSame('100.00', (string) $suma->toScale(2));
    }

    public function test_facturacion_parcial_no_duplica_cantidad_ni_importe_recibidos(): void
    {
        [$empresa, $usuario, $proveedor, $orden, $recepcion] = $this->prepararRecepcion('PARCIAL', '10', '10');
        $detalle = $recepcion->detalles()->firstOrFail();
        $servicio = app(FacturaProveedorService::class);
        $primera = $servicio->crearBorrador($empresa, $usuario, $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '4', '40.00'));
        $servicio->confirmar($empresa, $usuario, (int) $primera->getKey());

        $segunda = $servicio->crearBorrador($empresa, $usuario, $this->datosFactura(
            $proveedor,
            $orden,
            $recepcion,
            $detalle,
            '6',
            '60.00',
            'F001',
            '00000002'
        ));
        $servicio->confirmar($empresa, $usuario, (int) $segunda->getKey());

        $this->assertSame('10.000000', (string) $detalle->fresh()->cantidad);
        $this->assertSame('60', (string) $segunda->fresh()->detalles()->sum('importe'));
        $this->assertDatabaseCount('cuentas_por_pagar', 2);

        $exceso = $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '1', '10.00', 'F001', '00000003');
        try {
            $servicio->crearBorrador($empresa, $usuario, $exceso);
            $this->fail('No debe permitirse facturar cantidades ya facturadas.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('detalles.0.cantidad', $exception->errors());
        }

        $this->assertDatabaseCount('facturas_proveedor', 2);
    }

    public function test_factura_puede_enlazar_lineas_de_varias_recepciones_parciales_de_la_misma_orden(): void
    {
        [$empresa, $usuario, $proveedor, $orden, , $recepciones] = $this->prepararRecepcion('MULTI_REC', '10', '10', ['4', '6']);
        $lineas = [];
        foreach ($recepciones as $indice => $recepcion) {
            $origen = $recepcion->detalles()->firstOrFail();
            $lineas[] = [
                'recepcion_compra_id' => $recepcion->getKey(),
                'compra_detalle_id' => $origen->compra_detalle_id,
                'cantidad' => $indice === 0 ? '2' : '3',
                'importe' => $indice === 0 ? '20.00' : '30.00',
            ];
        }
        $datos = [
            'proveedor_id' => $proveedor->getKey(),
            'orden_compra_id' => $orden->getKey(),
            'documento_tipo' => '01',
            'documento_serie' => 'F001',
            'documento_numero' => 'MULTI-001',
            'fecha_documento' => '2026-12-07',
            'moneda' => 'PEN',
            'condicion_pago' => 'contado',
            'total' => '50.00',
            'detalles' => $lineas,
        ];

        $servicio = app(FacturaProveedorService::class);
        $factura = $servicio->crearBorrador($empresa, $usuario, $datos);
        $cuenta = $servicio->confirmar($empresa, $usuario, (int) $factura->getKey());

        $this->assertCount(2, $factura->detalles);
        $this->assertSame('50.00', $cuenta->total);
        $this->assertDatabaseCount('factura_proveedor_detalles', 2);
        $this->assertDatabaseCount('cuentas_por_pagar', 1);
    }

    public function test_rechaza_importe_acumulado_superior_al_valor_recibido_y_revierte_el_borrador(): void
    {
        [$empresa, $usuario, $proveedor, $orden, $recepcion] = $this->prepararRecepcion('IMPORTE', '10', '10');
        $detalle = $recepcion->detalles()->firstOrFail();
        $datos = $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '5', '51.00');

        try {
            app(FacturaProveedorService::class)->crearBorrador($empresa, $usuario, $datos);
            $this->fail('No debe permitirse facturar un importe superior al saldo recibido.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('detalles.0.importe', $exception->errors());
        }

        $this->assertDatabaseCount('facturas_proveedor', 0);
        $this->assertDatabaseCount('factura_proveedor_detalles', 0);
    }

    public function test_total_declarado_debe_coincidir_con_la_suma_de_lineas_y_revertir_encabezado(): void
    {
        [$empresa, $usuario, $proveedor, $orden, $recepcion] = $this->prepararRecepcion('TOTAL', '10', '10');
        $detalle = $recepcion->detalles()->firstOrFail();
        $datos = $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '5', '50.00');
        $datos['total'] = '49.99';

        try {
            app(FacturaProveedorService::class)->crearBorrador($empresa, $usuario, $datos);
            $this->fail('El total declarado debe ser idéntico a las líneas del documento.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('total', $exception->errors());
        }

        $this->assertDatabaseCount('facturas_proveedor', 0);
        $this->assertDatabaseCount('factura_proveedor_detalles', 0);
    }

    public function test_porcentajes_de_credito_deben_sumar_cien_y_revertir_factura(): void
    {
        [$empresa, $usuario, $proveedor, $orden, $recepcion] = $this->prepararRecepcion('CUOTAS', '10', '10');
        $detalle = $recepcion->detalles()->firstOrFail();
        $datos = $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '5', '50.00');
        $datos['condicion_pago'] = 'credito';
        $datos['cuotas'] = [
            ['fecha_vencimiento' => '2027-01-07', 'porcentaje' => '60'],
        ];

        try {
            app(FacturaProveedorService::class)->crearBorrador($empresa, $usuario, $datos);
            $this->fail('El cronograma de crédito debe sumar exactamente 100%.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cuotas', $exception->errors());
        }

        $this->assertDatabaseCount('facturas_proveedor', 0);
        $this->assertDatabaseCount('factura_proveedor_detalles', 0);
        $this->assertDatabaseCount('factura_proveedor_cuotas', 0);
    }

    public function test_no_crea_obligacion_desde_una_orden_sin_recepciones(): void
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa sin recepción '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        $proveedor = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => 'PROV-'.$this->documento,
            'razon_social' => 'Proveedor sin recepción',
            'es_proveedor' => true,
            'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-SIN-REC',
            'descripcion' => 'Unidad',
            'simbolo' => 'und',
            'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->getKey(),
            'codigo' => 'PROD-SIN-REC',
            'nombre' => 'Producto sin recepción',
            'tipo' => 'producto',
            'precio_venta' => '10.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);
        $orden = app(CompraService::class)->crear($empresa, $usuario, [
            'tercero_id' => $proveedor->getKey(),
            'numero' => 'OC-SIN-REC',
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $producto->getKey(),
                'cantidad' => '2',
                'precio_unitario' => '10',
            ]],
        ]);

        try {
            app(FacturaProveedorService::class)->crearBorrador($empresa, $usuario, [
                'proveedor_id' => $proveedor->getKey(),
                'orden_compra_id' => $orden->getKey(),
                'documento_tipo' => '01',
                'documento_serie' => 'F001',
                'documento_numero' => 'SIN-REC',
                'fecha_documento' => '2026-12-07',
                'moneda' => 'PEN',
                'condicion_pago' => 'contado',
                'total' => '10.00',
                'detalles' => [[
                    'recepcion_compra_id' => 999,
                    'compra_detalle_id' => 999,
                    'cantidad' => '1',
                    'importe' => '10.00',
                ]],
            ]);
            $this->fail('Una orden sin recepción no debe generar factura ni cuenta por pagar.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertDatabaseCount('facturas_proveedor', 0);
        $this->assertDatabaseCount('cuentas_por_pagar', 0);
    }

    public function test_normaliza_comprobante_y_rechaza_duplicado_por_proveedor(): void
    {
        [$empresa, $usuario, $proveedor, $orden, $recepcion] = $this->prepararRecepcion('DUPLICADO', '4', '10');
        $detalle = $recepcion->detalles()->firstOrFail();
        $servicio = app(FacturaProveedorService::class);
        $datos = $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '1', '10.00');
        $servicio->crearBorrador($empresa, $usuario, $datos);

        $duplicado = $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '1', '10.00', ' f 001 ', '0000 0001');
        try {
            $servicio->crearBorrador($empresa, $usuario, $duplicado);
            $this->fail('El mismo comprobante normalizado no debe duplicarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('documento_numero', $exception->errors());
        }

        $this->assertDatabaseHas('facturas_proveedor', [
            'documento_serie' => 'F001',
            'documento_numero' => '00000001',
        ]);
        $this->assertDatabaseCount('facturas_proveedor', 1);
    }

    public function test_comprobante_duplicado_en_otro_proveedor_o_empresa_es_independiente(): void
    {
        [$empresaA, $usuarioA, $proveedorA, $ordenA, $recepcionA] = $this->prepararRecepcion('TENANT_A', '4', '10');
        [$empresaB, $usuarioB, $proveedorB, $ordenB, $recepcionB] = $this->prepararRecepcion('TENANT_B', '4', '10');
        $detalleA = $recepcionA->detalles()->firstOrFail();
        $detalleB = $recepcionB->detalles()->firstOrFail();
        $servicio = app(FacturaProveedorService::class);

        $servicio->crearBorrador($empresaA, $usuarioA, $this->datosFactura($proveedorA, $ordenA, $recepcionA, $detalleA, '1', '10.00'));
        $facturaB = $servicio->crearBorrador($empresaB, $usuarioB, $this->datosFactura($proveedorB, $ordenB, $recepcionB, $detalleB, '1', '10.00'));

        $this->assertSame((int) $empresaB->getKey(), (int) $facturaB->empresa_id);
        $this->assertDatabaseCount('facturas_proveedor', 2);

        $datosAjeno = $this->datosFactura($proveedorB, $ordenB, $recepcionB, $detalleB, '1', '10.00', 'F002', '00000002');
        try {
            $servicio->crearBorrador($empresaA, $usuarioA, $datosAjeno);
            $this->fail('La empresa A no debe poder facturar una orden ni recepción de B.');
        } catch (ModelNotFoundException $exception) {
            $this->assertSame(OrdenCompra::class, $exception->getModel());
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }

        $this->assertDatabaseCount('facturas_proveedor', 2);
    }

    public function test_rechaza_usuario_sin_membresia_activa(): void
    {
        [$empresa, $usuario, $proveedor, $orden, $recepcion] = $this->prepararRecepcion('MEMBRESIA', '4', '10');
        $empresa->empresaUsuarios()->where('user_id', $usuario->getKey())->update(['activo' => false]);
        $detalle = $recepcion->detalles()->firstOrFail();

        try {
            app(FacturaProveedorService::class)->crearBorrador(
                $empresa,
                $usuario,
                $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '1', '10.00')
            );
            $this->fail('Debe requerirse una membresía activa.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertDatabaseCount('facturas_proveedor', 0);
    }

    public function test_no_permite_modificar_ni_eliminar_una_factura_confirmada(): void
    {
        [$empresa, $usuario, $proveedor, $orden, $recepcion] = $this->prepararRecepcion('INMUTABLE', '4', '10');
        $detalle = $recepcion->detalles()->firstOrFail();
        $servicio = app(FacturaProveedorService::class);
        $factura = $servicio->crearBorrador($empresa, $usuario, $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '1', '10.00'));
        $servicio->confirmar($empresa, $usuario, (int) $factura->getKey());
        $factura->refresh();

        try {
            $factura->forceFill(['documento_numero' => '999'])->save();
            $this->fail('La factura confirmada debe ser inmutable.');
        } catch (LogicException $exception) {
            $this->assertSame('Las facturas de proveedor confirmadas o anuladas son inmutables.', $exception->getMessage());
        }

        try {
            $factura->delete();
            $this->fail('La factura confirmada no debe eliminarse.');
        } catch (LogicException $exception) {
            $this->assertSame('Las facturas de proveedor no se eliminan físicamente.', $exception->getMessage());
        }
    }

    public function test_reconoce_moneda_usd_con_tipo_de_cambio_historico(): void
    {
        [$empresa, $usuario, $proveedor, $orden, $recepcion] = $this->prepararRecepcion('DOLAR', '10', '100');
        $detalle = $recepcion->detalles()->firstOrFail();
        $datos = $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '1', '10.00');
        $datos['moneda'] = 'USD';
        $datos['tipo_cambio'] = '3.75000000';

        $servicio = app(FacturaProveedorService::class);
        $factura = $servicio->crearBorrador($empresa, $usuario, $datos);
        $cuenta = $servicio->confirmar($empresa, $usuario, (int) $factura->getKey());

        $this->assertSame('USD', $cuenta->moneda);
        $this->assertSame('3.75000000', $cuenta->tipo_cambio);
        $this->assertSame('37.50', $cuenta->total_moneda_base);
        $this->assertSame('37.50', $cuenta->cuotas()->firstOrFail()->importe_moneda_base);
    }

    /** @return array{Empresa, User, Tercero, OrdenCompra, RecepcionCompra} */
    private function prepararRecepcion(string $prefijo, string $cantidad, string $costo, ?array $cantidadesRecepcion = null): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa facturas '.$prefijo.' '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);

        $proveedor = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => 'PROV-'.$this->documento,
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
            'unidad_medida_id' => $unidad->getKey(),
            'codigo' => 'PROD-'.$prefijo,
            'nombre' => 'Producto '.$prefijo,
            'tipo' => 'producto',
            'precio_venta' => '10.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);
        $almacen = $empresa->almacenes()->create([
            'codigo' => 'ALM-'.$prefijo,
            'nombre' => 'Almacén '.$prefijo,
            'activo' => true,
        ]);

        $compras = app(CompraService::class);
        $orden = $compras->crear($empresa, $usuario, [
            'tercero_id' => $proveedor->getKey(),
            'numero' => 'OC-'.$prefijo,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $producto->getKey(),
                'cantidad' => $cantidad,
                'precio_unitario' => $costo,
            ]],
        ]);
        $compras->aprobar($empresa, $usuario, (int) $orden->getKey());
        $orden->refresh();
        $detalleOrden = $orden->detalles()->firstOrFail();
        $recepciones = [];
        foreach ($cantidadesRecepcion ?? [$cantidad] as $indice => $cantidadRecepcion) {
            $recepciones[] = $compras->registrarRecepcion($empresa, $usuario, (int) $orden->getKey(), [
                'numero' => 'REC-'.$prefijo.'-'.$indice,
                'almacen_id' => $almacen->getKey(),
                'fecha' => '2026-12-07',
                'detalles' => [[
                    'detalle_id' => $detalleOrden->getKey(),
                    'cantidad' => $cantidadRecepcion,
                    'costo_unitario' => $costo,
                ]],
            ]);
        }

        return [$empresa, $usuario, $proveedor, $orden, $recepciones[0], $recepciones];
    }

    /** @return array<string, mixed> */
    private function datosFactura(
        Tercero $proveedor,
        OrdenCompra $orden,
        RecepcionCompra $recepcion,
        RecepcionCompraDetalle $detalle,
        string $cantidad,
        string $importe,
        string $serie = 'F001',
        string $numero = '00000001',
    ): array {
        return [
            'proveedor_id' => $proveedor->getKey(),
            'orden_compra_id' => $orden->getKey(),
            'documento_tipo' => '01',
            'documento_serie' => $serie,
            'documento_numero' => $numero,
            'fecha_documento' => '2026-12-07',
            'moneda' => 'PEN',
            'condicion_pago' => 'contado',
            'total' => $importe,
            'detalles' => [[
                'recepcion_compra_id' => $recepcion->getKey(),
                'compra_detalle_id' => $detalle->compra_detalle_id,
                'cantidad' => $cantidad,
                'importe' => $importe,
            ]],
        ];
    }
}
