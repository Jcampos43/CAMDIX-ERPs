<?php

namespace App\Services;

use App\Models\Almacen;
use App\Models\Cobro;
use App\Models\CuentaBancaria;
use App\Models\CuentaPorCobrar;
use App\Models\CuentaPorPagar;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\FacturaProveedor;
use App\Models\MedioPago;
use App\Models\MovimientoManualTesoreria;
use App\Models\OrdenCompra;
use App\Models\Pago;
use App\Models\PedidoVenta;
use App\Models\Producto;
use App\Models\RecepcionCompra;
use App\Models\Tercero;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

class EscenariosComercialesDemostrativosService
{
    private const ORDEN_COMPRA = 'DEMO-OC-001';

    private const RECEPCION_COMPRA = 'DEMO-REC-001';

    private const FACTURA_PROVEEDOR_SERIE = 'DEMO';

    private const FACTURA_PROVEEDOR_NUMERO = 'DEMO-000001';

    private const PEDIDO_OBSERVACION = 'CAMDIX-DEMO|VENTA|001';

    private const DESPACHO_VENTA = 'DEMO-DESP-001';

    private const ENTREGA_SERVICIO = 'DEMO-SERV-001';

    private const CLAVE_DOCUMENTO_VENTA = '00000000-0000-4000-8000-000000000001';

    private const CUENTA_BANCARIA_CODIGO = 'DEMO-BAN-001';

    private const MEDIO_PAGO_CODIGO = 'DEMO-TRF-001';

    private const CLAVE_FONDO_DEMO = 'DEMO-FONDO-001';

    private const CLAVE_COBRO_DEMO = 'DEMO-COBRO-001';

    private const CLAVE_PAGO_DEMO = 'DEMO-PAGO-001';

    private const IMPORTE_LIQUIDACION_DEMO = '20.00';

    public function __construct(
        private readonly CatalogoDemostrativoService $catalogo,
        private readonly CompraService $compras,
        private readonly FacturaProveedorService $facturasProveedor,
        private readonly VentaService $ventas,
        private readonly DocumentoFinancieroVentaService $documentosVenta,
        private readonly OperacionTesoreriaService $operacionesTesoreria,
        private readonly LiquidacionFinancieraService $liquidaciones,
    ) {}

    /**
     * Registra compra/crédito CxP, venta/crédito CxC, cobranza y pago parciales.
     * Todos los servicios de dominio participan en una transacción exterior común.
     * No crea usuarios, credenciales ni comprobantes fiscales.
     *
     * @return array{catalogo: array{creados: list<string>, existentes: list<string>}, orden_compra_id: int, recepcion_compra_id: int, factura_proveedor_id: int, cuenta_por_pagar_id: int, pedido_venta_id: int, nota_venta_id: int, documento_financiero_venta_id: int, cuenta_por_cobrar_id: int, movimiento_fondo_demo_id: int, cobro_id: int, pago_id: int}
     */
    public function sembrar(Empresa $empresa, User $usuario): array
    {
        $this->catalogo->validarEntornoAislado();

        return DB::transaction(function () use ($empresa, $usuario): array {
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $empresaBloqueada->activo) {
                throw new LogicException('No se generan escenarios demostrativos para una empresa inactiva.');
            }

            $this->validarMembresia($empresaBloqueada, $usuario);
            $resultadoCatalogo = $this->catalogo->sembrar($empresaBloqueada);
            $maestros = $this->resolverMaestros($empresaBloqueada);
            $fecha = now()->toDateString();

            $orden = $this->asegurarOrdenCompra($empresaBloqueada, $usuario, $maestros, $fecha);
            $recepcion = $this->asegurarRecepcionCompra($empresaBloqueada, $usuario, $orden, $maestros, $fecha);
            $factura = $this->asegurarFacturaProveedor($empresaBloqueada, $usuario, $orden, $recepcion, $maestros);
            $cuentaPagar = $this->facturasProveedor->confirmar($empresaBloqueada, $usuario, (int) $factura->getKey());

            $pedido = $this->asegurarPedidoVenta($empresaBloqueada, $usuario, $maestros, $fecha);
            $this->asegurarCumplimientoVenta($empresaBloqueada, $usuario, $pedido, $maestros, $fecha);
            $documentoVenta = $this->documentosVenta->emitir(
                $empresaBloqueada,
                $usuario,
                (int) $pedido->getKey(),
                $this->datosDocumentoVenta($pedido, $fecha),
            );
            $notaVenta = $pedido->notaVenta()->firstOrFail();
            $cuentaCobrar = $documentoVenta->cuentaPorCobrar()->firstOrFail();
            $tesoreriaDemo = $this->asegurarLiquidacionesDemostrativas(
                $empresaBloqueada,
                $usuario,
                $maestros['cliente'],
                $maestros['proveedor'],
                $cuentaCobrar,
                $cuentaPagar,
                $cuentaCobrar->fecha_emision->format('Y-m-d'),
            );

            return [
                'catalogo' => $resultadoCatalogo,
                'orden_compra_id' => (int) $orden->getKey(),
                'recepcion_compra_id' => (int) $recepcion->getKey(),
                'factura_proveedor_id' => (int) $factura->getKey(),
                'cuenta_por_pagar_id' => (int) $cuentaPagar->getKey(),
                'pedido_venta_id' => (int) $pedido->getKey(),
                'nota_venta_id' => (int) $notaVenta->getKey(),
                'documento_financiero_venta_id' => (int) $documentoVenta->getKey(),
                'cuenta_por_cobrar_id' => (int) $cuentaCobrar->getKey(),
                'movimiento_fondo_demo_id' => (int) $tesoreriaDemo['movimientoFondo']->getKey(),
                'cobro_id' => (int) $tesoreriaDemo['cobro']->getKey(),
                'pago_id' => (int) $tesoreriaDemo['pago']->getKey(),
            ];
        }, 3);
    }

    private function validarMembresia(Empresa $empresa, User $usuario): void
    {
        if (! $usuario->exists) {
            throw new LogicException('Los escenarios demostrativos requieren un usuario existente con membresía activa.');
        }

        $membresia = EmpresaUsuario::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('user_id', $usuario->getKey())
            ->lockForUpdate()
            ->first();

        if (! $membresia?->activo) {
            throw new LogicException('El usuario indicado no tiene una membresía activa en la empresa demostrativa.');
        }
    }

    /** @return array{cliente: Tercero, proveedor: Tercero, producto: Producto, servicio: Producto, almacen: Almacen} */
    private function resolverMaestros(Empresa $empresa): array
    {
        $cliente = $empresa->terceros()->where('razon_social', 'Cliente demostrativo CAMDIX')->where('es_cliente', true)->where('activo', true)->first();
        $proveedor = $empresa->terceros()->where('razon_social', 'Proveedor demostrativo CAMDIX')->where('es_proveedor', true)->where('activo', true)->first();
        $producto = $empresa->productos()->where('codigo', 'DEMO-PROD-001')->where('activo', true)->first();
        $servicio = $empresa->productos()->where('codigo', 'DEMO-SERV-001')->where('activo', true)->first();
        $almacen = $empresa->almacenes()->where('codigo', 'DEMO-ALM-001')->where('activo', true)->first();

        if ($cliente === null || $proveedor === null || $producto === null || $servicio === null || $almacen === null
            || $producto->tipo !== 'producto' || ! $producto->controla_existencias
            || $producto->nombre !== 'Producto de demostración'
            || ! $this->decimalIgual((string) $producto->precio_venta, '25.00')
            || ! $this->decimalIgual((string) $producto->precio_compra_referencial, '15.00')
            || $servicio->tipo !== 'servicio' || $servicio->controla_existencias
            || $servicio->nombre !== 'Servicio de demostración'
            || ! $this->decimalIgual((string) $servicio->precio_venta, '80.00')
            || $almacen->nombre !== 'Almacén demostrativo') {
            throw new LogicException('El catálogo demostrativo no tiene sus registros activos y compatibles; no se modificó ningún dato.');
        }

        return compact('cliente', 'proveedor', 'producto', 'servicio', 'almacen');
    }

    /** @param array<string, mixed> $maestros */
    private function asegurarOrdenCompra(Empresa $empresa, User $usuario, array $maestros, string $fecha): OrdenCompra
    {
        $ordenes = $empresa->ordenesCompra()->where('numero', self::ORDEN_COMPRA)->lockForUpdate()->get();
        if ($ordenes->count() > 1) {
            throw new LogicException('El número reservado para la orden demo está duplicado; no se modificó ningún dato.');
        }

        $orden = $ordenes->first();
        if ($orden === null) {
            $orden = $this->compras->crear($empresa, $usuario, [
                'tercero_id' => $maestros['proveedor']->getKey(),
                'numero' => self::ORDEN_COMPRA,
                'fecha' => $fecha,
                'observacion' => 'Escenario demostrativo CAMDIX: compra recibida y obligación de proveedor.',
                'detalles' => [[
                    'producto_id' => $maestros['producto']->getKey(),
                    'cantidad' => '10',
                    'precio_unitario' => '15.00',
                ]],
            ]);
        } else {
            $detalle = $orden->detalles()->first();
            if ($orden->tercero_id !== $maestros['proveedor']->getKey()
                || $orden->observacion !== 'Escenario demostrativo CAMDIX: compra recibida y obligación de proveedor.'
                || $orden->detalles()->count() !== 1
                || $detalle?->producto_id !== $maestros['producto']->getKey()
                || ! $this->decimalIgual((string) ($detalle?->cantidad ?? '0'), '10')
                || ! $this->decimalIgual((string) ($detalle?->precio_unitario ?? '0'), '15.00')) {
                throw new LogicException('El número reservado para la orden demo ya pertenece a otro documento; no se modificó ningún dato.');
            }
        }

        if ($orden->estado === OrdenCompra::ESTADO_BORRADOR) {
            $orden = $this->compras->aprobar($empresa, $usuario, (int) $orden->getKey());
        }

        if (! in_array($orden->estado, [OrdenCompra::ESTADO_APROBADA, OrdenCompra::ESTADO_RECEPCION_PARCIAL, OrdenCompra::ESTADO_RECIBIDA], true)) {
            throw new LogicException('La orden demo no está en un estado seguro para continuar.');
        }

        return $orden;
    }

    /** @param array<string, mixed> $maestros */
    private function asegurarRecepcionCompra(Empresa $empresa, User $usuario, OrdenCompra $orden, array $maestros, string $fecha): RecepcionCompra
    {
        $recepciones = $empresa->recepcionesCompra()->where('numero', self::RECEPCION_COMPRA)->lockForUpdate()->get();
        if ($recepciones->count() > 1) {
            throw new LogicException('El número reservado para la recepción demo está duplicado; no se modificó ningún dato.');
        }

        $recepcion = $recepciones->first();
        if ($recepcion === null) {
            if ($orden->recepciones()->exists()) {
                throw new LogicException('La orden demo tiene recepciones ajenas al escenario; no se modificó ningún dato.');
            }

            return $this->compras->registrarRecepcion($empresa, $usuario, (int) $orden->getKey(), [
                'numero' => self::RECEPCION_COMPRA,
                'almacen_id' => $maestros['almacen']->getKey(),
                'fecha' => $fecha,
                'observacion' => 'Escenario demostrativo CAMDIX: recepción para factura de proveedor.',
                'detalles' => [[
                    'detalle_id' => $orden->detalles()->firstOrFail()->getKey(),
                    'cantidad' => '10',
                    'costo_unitario' => '15.00',
                ]],
            ]);
        }

        $detalle = $recepcion->detalles()->first();
        $detalleOrden = $orden->detalles()->first();
        if ($recepcion->orden_compra_id !== $orden->getKey()
            || $recepcion->almacen_id !== $maestros['almacen']->getKey()
            || $recepcion->observacion !== 'Escenario demostrativo CAMDIX: recepción para factura de proveedor.'
            || $recepcion->detalles()->count() !== 1
            || $detalle?->compra_detalle_id !== $detalleOrden?->getKey()
            || ! $this->decimalIgual((string) ($detalle?->cantidad ?? '0'), '10')
            || ! $this->decimalIgual((string) ($detalle?->costo_unitario ?? '0'), '15.00')) {
            throw new LogicException('El número reservado para la recepción demo ya pertenece a otro documento; no se modificó ningún dato.');
        }

        return $recepcion;
    }

    /** @param array<string, mixed> $maestros */
    private function asegurarFacturaProveedor(Empresa $empresa, User $usuario, OrdenCompra $orden, RecepcionCompra $recepcion, array $maestros): FacturaProveedor
    {
        $facturas = FacturaProveedor::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('proveedor_id', $maestros['proveedor']->getKey())
            ->where('documento_tipo', '99')
            ->where('documento_serie', self::FACTURA_PROVEEDOR_SERIE)
            ->where('documento_numero', self::FACTURA_PROVEEDOR_NUMERO)
            ->lockForUpdate()
            ->get();

        if ($facturas->count() > 1) {
            throw new LogicException('El comprobante reservado para la factura demo está duplicado; no se modificó ningún dato.');
        }

        $factura = $facturas->first();
        if ($factura === null) {
            $detalleRecepcion = $recepcion->detalles()->firstOrFail();
            $fecha = $orden->fecha->format('Y-m-d');
            $factura = $this->facturasProveedor->crearBorrador($empresa, $usuario, [
                'proveedor_id' => $maestros['proveedor']->getKey(),
                'orden_compra_id' => $orden->getKey(),
                'documento_tipo' => '99',
                'documento_serie' => self::FACTURA_PROVEEDOR_SERIE,
                'documento_numero' => self::FACTURA_PROVEEDOR_NUMERO,
                'fecha_documento' => $fecha,
                'moneda' => $empresa->codigo_moneda,
                'condicion_pago' => 'credito',
                'total' => '150.00',
                'detalles' => [[
                    'recepcion_compra_id' => $recepcion->getKey(),
                    'compra_detalle_id' => $detalleRecepcion->compra_detalle_id,
                    'cantidad' => '10',
                    'importe' => '150.00',
                ]],
                'cuotas' => $this->cuotas($fecha),
            ]);
        }

        $detalle = $factura->detalles()->first();
        $fechaDocumento = $orden->fecha->format('Y-m-d');
        $cuotas = $factura->cuotas()->orderBy('numero')->get();
        $cuotasEsperadas = $this->cuotas($fechaDocumento);
        if ($factura->orden_compra_id !== $orden->getKey()
            || $factura->proveedor_id !== $maestros['proveedor']->getKey()
            || $factura->documento_tipo !== '99'
            || $factura->documento_serie !== self::FACTURA_PROVEEDOR_SERIE
            || $factura->documento_numero !== self::FACTURA_PROVEEDOR_NUMERO
            || $factura->fecha_documento->format('Y-m-d') !== $fechaDocumento
            || $factura->moneda !== $empresa->codigo_moneda
            || $factura->condicion_pago !== 'credito'
            || ! $this->decimalIgual((string) $factura->total, '150.00')
            || $factura->detalles()->count() !== 1
            || $detalle?->recepcion_compra_id !== $recepcion->getKey()
            || ! $this->decimalIgual((string) ($detalle?->cantidad ?? '0'), '10')
            || ! $this->decimalIgual((string) ($detalle?->importe ?? '0'), '150.00')
            || $cuotas->count() !== 2
            || $cuotas->contains(fn ($cuota, int $indice): bool => $cuota->fecha_vencimiento->format('Y-m-d') !== $cuotasEsperadas[$indice]['fecha_vencimiento']
                || ! $this->decimalIgual((string) $cuota->porcentaje, '50.0000'))) {
            throw new LogicException('El comprobante reservado para la factura demo ya pertenece a otro documento; no se modificó ningún dato.');
        }

        return $factura;
    }

    /** @param array<string, mixed> $maestros */
    private function asegurarPedidoVenta(Empresa $empresa, User $usuario, array $maestros, string $fecha): PedidoVenta
    {
        $pedidos = $empresa->pedidosVenta()->where('observacion', self::PEDIDO_OBSERVACION)->lockForUpdate()->get();
        if ($pedidos->count() > 1) {
            throw new LogicException('La marca reservada para el pedido demo está duplicada; no se modificó ningún dato.');
        }

        $pedido = $pedidos->first();
        if ($pedido === null) {
            return $this->ventas->crear($empresa, $usuario, [
                'tercero_id' => $maestros['cliente']->getKey(),
                'fecha' => $fecha,
                'condicion_pago' => 'credito',
                'cuotas' => $this->cuotas($fecha),
                'observacion' => self::PEDIDO_OBSERVACION,
                'detalles' => [
                    ['producto_id' => $maestros['producto']->getKey(), 'cantidad' => '2'],
                    ['producto_id' => $maestros['servicio']->getKey(), 'cantidad' => '1'],
                ],
            ]);
        }

        $lineas = $pedido->detalles()->orderBy('id')->get();
        $producto = $lineas->firstWhere('producto_id', $maestros['producto']->getKey());
        $servicio = $lineas->firstWhere('producto_id', $maestros['servicio']->getKey());
        if ($pedido->tercero_id !== $maestros['cliente']->getKey()
            || $pedido->condicion_pago !== 'credito'
            || $lineas->count() !== 2
            || $producto === null || $producto->tipo_producto !== 'producto'
            || ! $this->decimalIgual((string) $producto->cantidad, '2')
            || ! $this->decimalIgual((string) $producto->precio_unitario, '25')
            || $servicio === null || $servicio->tipo_producto !== 'servicio'
            || ! $this->decimalIgual((string) $servicio->cantidad, '1')
            || ! $this->decimalIgual((string) $servicio->precio_unitario, '80')
            || ! $this->decimalIgual((string) $pedido->total, '130')) {
            throw new LogicException('El pedido con la marca demo no coincide con el escenario esperado; no se modificó ningún dato.');
        }

        if (! in_array($pedido->estado, [PedidoVenta::ESTADO_BORRADOR, PedidoVenta::ESTADO_APROBADO, PedidoVenta::ESTADO_DESPACHO_PARCIAL, PedidoVenta::ESTADO_DESPACHADO], true)) {
            throw new LogicException('El pedido demo no está en un estado seguro para continuar.');
        }

        return $pedido;
    }

    /** @param array<string, mixed> $maestros */
    private function asegurarCumplimientoVenta(Empresa $empresa, User $usuario, PedidoVenta $pedido, array $maestros, string $fecha): void
    {
        if ($pedido->estado === PedidoVenta::ESTADO_BORRADOR) {
            $pedido = $this->ventas->aprobar($empresa, $usuario, (int) $pedido->getKey());
        }

        $detalleProducto = $pedido->detalles()->where('producto_id', $maestros['producto']->getKey())->firstOrFail();
        $detalleServicio = $pedido->detalles()->where('producto_id', $maestros['servicio']->getKey())->firstOrFail();
        $despachos = $empresa->despachosVenta()->where('numero', self::DESPACHO_VENTA)->lockForUpdate()->get();
        if ($despachos->count() > 1) {
            throw new LogicException('El número reservado para el despacho demo está duplicado; no se modificó ningún dato.');
        }

        $despacho = $despachos->first();
        if ($despacho === null) {
            if ($pedido->despachos()->exists()) {
                throw new LogicException('El pedido demo tiene despachos ajenos al escenario; no se modificó ningún dato.');
            }

            $this->ventas->despachar($empresa, $usuario, (int) $pedido->getKey(), [
                'numero' => self::DESPACHO_VENTA,
                'almacen_id' => $maestros['almacen']->getKey(),
                'fecha' => $fecha,
                'observacion' => 'Escenario demostrativo CAMDIX: despacho completo del producto.',
                'detalles' => [['detalle_id' => $detalleProducto->getKey(), 'cantidad' => '2']],
            ]);
        } else {
            $detalleDespacho = $despacho->detalles()->first();
            if ($despacho->pedido_venta_id !== $pedido->getKey()
                || $despacho->almacen_id !== $maestros['almacen']->getKey()
                || $despacho->observacion !== 'Escenario demostrativo CAMDIX: despacho completo del producto.'
                || $pedido->despachos()->count() !== 1
                || $despacho->detalles()->count() !== 1
                || $detalleDespacho?->pedido_venta_detalle_id !== $detalleProducto->getKey()
                || ! $this->decimalIgual((string) ($detalleDespacho?->cantidad ?? '0'), '2')) {
                throw new LogicException('El número reservado para el despacho demo ya pertenece a otro documento.');
            }
        }

        $entregas = $empresa->entregasServicioVenta()->where('numero', self::ENTREGA_SERVICIO)->lockForUpdate()->get();
        if ($entregas->count() > 1) {
            throw new LogicException('El número reservado para la entrega demo está duplicado; no se modificó ningún dato.');
        }

        $entrega = $entregas->first();
        if ($entrega === null) {
            if ($pedido->entregasServicio()->exists()) {
                throw new LogicException('El pedido demo tiene entregas de servicio ajenas al escenario; no se modificó ningún dato.');
            }

            $this->ventas->registrarEntregaServicio($empresa, $usuario, (int) $pedido->getKey(), [
                'numero' => self::ENTREGA_SERVICIO,
                'fecha' => $fecha,
                'observacion' => 'Escenario demostrativo CAMDIX: servicio completado.',
                'detalles' => [['detalle_id' => $detalleServicio->getKey(), 'cantidad' => '1']],
            ]);
        } else {
            $detalleEntrega = $entrega->detalles()->first();
            if ($entrega->pedido_venta_id !== $pedido->getKey()
                || $entrega->observacion !== 'Escenario demostrativo CAMDIX: servicio completado.'
                || $pedido->entregasServicio()->count() !== 1
                || $entrega->detalles()->count() !== 1
                || $detalleEntrega?->pedido_venta_detalle_id !== $detalleServicio->getKey()
                || ! $this->decimalIgual((string) ($detalleEntrega?->cantidad ?? '0'), '1')) {
                throw new LogicException('El número reservado para la entrega demo ya pertenece a otro documento.');
            }
        }

        $nota = $pedido->notaVenta()->first();
        if ($pedido->fresh()->estado !== PedidoVenta::ESTADO_DESPACHADO || $nota === null || (int) $nota->empresa_id !== (int) $empresa->getKey()) {
            throw new LogicException('El pedido demostrativo debe estar completamente atendido y tener su nota interna.');
        }
    }

    /** @return array<string, mixed> */
    private function datosDocumentoVenta(PedidoVenta $pedido, string $fecha): array
    {
        $fechaDocumento = $pedido->fecha->format('Y-m-d');
        $lineas = $pedido->detalles()->orderBy('id')->get();

        return [
            'idempotency_key' => self::CLAVE_DOCUMENTO_VENTA,
            'fecha' => $fechaDocumento ?: $fecha,
            'condicion_pago' => 'credito',
            'detalles' => $lineas->map(fn ($linea): array => [
                'pedido_venta_detalle_id' => (int) $linea->getKey(),
                'cantidad' => (string) $linea->cantidad,
            ])->all(),
            'cuotas' => $this->cuotas($fechaDocumento ?: $fecha),
        ];
    }

    /** @return list<array{fecha_vencimiento: string, porcentaje: string}> */
    private function cuotas(string $fecha): array
    {
        $base = Carbon::createFromFormat('Y-m-d', $fecha);

        return [
            ['fecha_vencimiento' => $base->copy()->addDays(30)->toDateString(), 'porcentaje' => '50.0000'],
            ['fecha_vencimiento' => $base->copy()->addDays(60)->toDateString(), 'porcentaje' => '50.0000'],
        ];
    }

    /**
     * Registra un fondo bancario reservado, una cobranza parcial y un pago parcial.
     * Las claves de idempotencia son fijas y el día se toma de la venta para que una
     * repetición posterior conserve exactamente el hash de las operaciones.
     *
     * @return array{movimientoFondo: MovimientoManualTesoreria, cobro: Cobro, pago: Pago}
     */
    private function asegurarLiquidacionesDemostrativas(
        Empresa $empresa,
        User $usuario,
        Tercero $cliente,
        Tercero $proveedor,
        CuentaPorCobrar $cuentaCobrar,
        CuentaPorPagar $cuentaPagar,
        string $fecha,
    ): array {
        $moneda = (string) $empresa->codigo_moneda;
        if (! in_array($moneda, ['PEN', 'USD'], true)) {
            throw new LogicException('El escenario de cobranzas requiere una moneda base PEN o USD.');
        }

        $cuentaBancaria = $this->asegurarCuentaBancariaDemostrativa($empresa, $moneda);
        $medioPago = $this->asegurarMedioPagoDemostrativo($empresa);
        $cuotaCobrar = $cuentaCobrar->cuotas()->orderBy('numero')->first();
        $cuotaPagar = $cuentaPagar->cuotas()->orderBy('numero')->first();
        if ($cuotaCobrar === null || $cuotaPagar === null
            || BigDecimal::of((string) $cuotaCobrar->importe)->isLessThan(self::IMPORTE_LIQUIDACION_DEMO)
            || BigDecimal::of((string) $cuotaPagar->importe)->isLessThan(self::IMPORTE_LIQUIDACION_DEMO)) {
            throw new LogicException('Las obligaciones demostrativas no admiten la aplicación parcial reservada; no se modificó ningún dato.');
        }

        $movimientoFondo = $this->operacionesTesoreria->registrarMovimientoManual($empresa, $usuario, 'ingreso', [
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $cuentaBancaria->getKey(),
            'fecha' => $fecha,
            'tipo_cambio' => '1',
            'importe' => '100.00',
            'clave_idempotencia' => self::CLAVE_FONDO_DEMO,
            'descripcion' => 'Fondo de prueba reservado para el pago parcial demostrativo.',
        ]);

        $datosOperacion = [
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => $cuentaBancaria->getKey(),
            'medio_pago_id' => $medioPago->getKey(),
            'fecha' => $fecha,
            'moneda' => $moneda,
            'tipo_cambio' => '1',
            'importe_total' => self::IMPORTE_LIQUIDACION_DEMO,
        ];
        $cobro = $this->liquidaciones->registrarCobro($empresa, $usuario, $datosOperacion + [
            'cliente_id' => $cliente->getKey(),
            'clave_idempotencia' => self::CLAVE_COBRO_DEMO,
            'descripcion' => 'Cobranza parcial demostrativa aplicada a la primera cuota.',
            'aplicaciones' => [[
                'cuenta_id' => $cuentaCobrar->getKey(),
                'cuota_id' => $cuotaCobrar->getKey(),
                'importe_operacion' => self::IMPORTE_LIQUIDACION_DEMO,
                'importe_cuenta' => self::IMPORTE_LIQUIDACION_DEMO,
            ]],
        ]);
        $pago = $this->liquidaciones->registrarPago($empresa, $usuario, $datosOperacion + [
            'proveedor_id' => $proveedor->getKey(),
            'clave_idempotencia' => self::CLAVE_PAGO_DEMO,
            'descripcion' => 'Pago parcial demostrativo aplicado a la primera cuota.',
            'aplicaciones' => [[
                'cuenta_id' => $cuentaPagar->getKey(),
                'cuota_id' => $cuotaPagar->getKey(),
                'importe_operacion' => self::IMPORTE_LIQUIDACION_DEMO,
                'importe_cuenta' => self::IMPORTE_LIQUIDACION_DEMO,
            ]],
        ]);

        return compact('movimientoFondo', 'cobro', 'pago');
    }

    private function asegurarCuentaBancariaDemostrativa(Empresa $empresa, string $moneda): CuentaBancaria
    {
        $cuentas = $empresa->cuentasBancarias()
            ->where('codigo', self::CUENTA_BANCARIA_CODIGO)
            ->lockForUpdate()
            ->get();
        if ($cuentas->count() > 1) {
            throw new LogicException('La cuenta bancaria reservada para demo está duplicada; no se modificó ningún dato.');
        }

        $cuenta = $cuentas->first();
        if ($cuenta === null) {
            return $empresa->cuentasBancarias()->create([
                'codigo' => self::CUENTA_BANCARIA_CODIGO,
                'nombre' => 'Cuenta bancaria demostrativa',
                'entidad_financiera' => 'Banco demostrativo',
                'moneda' => $moneda,
                'ultimos_cuatro' => null,
                'activo' => true,
            ]);
        }

        if ($cuenta->nombre !== 'Cuenta bancaria demostrativa'
            || $cuenta->entidad_financiera !== 'Banco demostrativo'
            || $cuenta->moneda !== $moneda
            || $cuenta->ultimos_cuatro !== null
            || ! $cuenta->activo) {
            throw new LogicException('El código de cuenta bancaria demostrativa ya está ocupado por datos distintos; no se modificó ningún dato.');
        }

        return $cuenta;
    }

    private function asegurarMedioPagoDemostrativo(Empresa $empresa): MedioPago
    {
        $medios = $empresa->mediosPago()
            ->where('codigo', self::MEDIO_PAGO_CODIGO)
            ->lockForUpdate()
            ->get();
        if ($medios->count() > 1) {
            throw new LogicException('El medio de pago reservado para demo está duplicado; no se modificó ningún dato.');
        }

        $medio = $medios->first();
        if ($medio === null) {
            return $empresa->mediosPago()->create([
                'codigo' => self::MEDIO_PAGO_CODIGO,
                'nombre' => 'Transferencia demostrativa',
                'tipo' => 'transferencia',
                'descripcion' => 'Medio reservado para operaciones de prueba CAMDIX.',
                'activo' => true,
            ]);
        }

        if ($medio->nombre !== 'Transferencia demostrativa'
            || $medio->tipo !== 'transferencia'
            || $medio->descripcion !== 'Medio reservado para operaciones de prueba CAMDIX.'
            || ! $medio->activo) {
            throw new LogicException('El código de medio de pago demostrativo ya está ocupado por datos distintos; no se modificó ningún dato.');
        }

        return $medio;
    }

    private function decimalIgual(string $izquierdo, string $derecho): bool
    {
        return BigDecimal::of($izquierdo)->isEqualTo($derecho);
    }
}
