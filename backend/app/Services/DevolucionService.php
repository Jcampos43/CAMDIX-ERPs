<?php

namespace App\Services;

use App\Models\DespachoVentaDetalle;
use App\Models\DevolucionCompra;
use App\Models\DevolucionCompraDetalle;
use App\Models\DevolucionVenta;
use App\Models\DevolucionVentaDetalle;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\PedidoVentaDetalle;
use App\Models\RecepcionCompraDetalle;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DevolucionService
{
    public function __construct(
        private readonly InventarioService $inventario,
        private readonly NumeracionDevolucionService $numeracion,
    ) {}

    /**
     * @param  array{clave_idempotencia: string, fecha: string, observacion?: ?string, detalles: list<array{detalle_origen_id: int, cantidad: string}>}  $datos
     * @return array{devolucion: DevolucionCompra, repetida: bool}
     */
    public function registrarCompra(Empresa $empresa, User $usuario, int $ordenId, int $recepcionId, array $datos): array
    {
        $lineas = $this->normalizarLineas($datos['detalles']);

        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $ordenId, $recepcionId, $datos, $lineas): array {
            $orden = $bloqueada->ordenesCompra()->whereKey($ordenId)->lockForUpdate()->firstOrFail();
            $recepcion = $orden->recepciones()->whereKey($recepcionId)->lockForUpdate()->firstOrFail();
            $hash = $this->hashSolicitud('compra', $ordenId, $recepcionId, $datos, $lineas);
            $existente = $bloqueada->devolucionesCompra()
                ->where('clave_idempotencia', $datos['clave_idempotencia'])
                ->lockForUpdate()
                ->first();

            if ($existente !== null) {
                abort_unless(
                    (int) $existente->orden_compra_id === $ordenId
                    && (int) $existente->recepcion_compra_id === $recepcionId
                    && hash_equals($existente->hash_solicitud, $hash),
                    409,
                    'La clave de idempotencia ya se utilizó con otra solicitud.'
                );

                return ['devolucion' => $this->cargarDevolucionCompra($existente), 'repetida' => true];
            }

            $reserva = $this->numeracion->reservar($bloqueada, 'devolucion_compra');
            $devolucion = $bloqueada->devolucionesCompra()->create([
                'orden_compra_id' => $orden->getKey(),
                'recepcion_compra_id' => $recepcion->getKey(),
                'serie_documento_id' => $reserva['serie_documento_id'],
                'correlativo' => $reserva['correlativo'],
                'usuario_id' => $usuario->getKey(),
                'numero' => $reserva['numero'],
                'clave_idempotencia' => $datos['clave_idempotencia'],
                'hash_solicitud' => $hash,
                'fecha' => $datos['fecha'],
                'observacion' => $datos['observacion'] ?? null,
            ]);

            foreach ($lineas as $linea) {
                $detalleRecepcion = $recepcion->detalles()
                    ->whereKey($linea['detalle_origen_id'])
                    ->lockForUpdate()
                    ->firstOrFail();
                $detalleCompra = $detalleRecepcion->detalleCompra()->lockForUpdate()->firstOrFail();
                $cantidadDisponible = $this->cantidad((string) $detalleRecepcion->cantidad)
                    ->minus($this->cantidad($this->cantidadDevueltaCompra($bloqueada, $detalleRecepcion)));

                $this->validarCantidadDisponible($linea['cantidad'], $cantidadDisponible);

                $movimientoOrigen = $detalleRecepcion->operacionInventario
                    ->movimientos()
                    ->where('almacen_id', $recepcion->almacen_id)
                    ->where('producto_id', $detalleCompra->producto_id)
                    ->firstOrFail();
                $producto = $detalleCompra->producto()->firstOrFail();
                $asignaciones = $this->inventario->prepararAsignacionesDevolucion(
                    $bloqueada,
                    $producto,
                    $movimientoOrigen,
                    $linea['cantidad'],
                    $linea['lotes'],
                    $linea['series'],
                    $linea['motivo_seleccion_lote'],
                    $usuario,
                    false,
                );

                $operacion = $this->inventario->registrarSalidaDevolucionCompra($bloqueada, $usuario, [
                    'almacen_id' => (int) $recepcion->almacen_id,
                    'producto_id' => (int) $detalleCompra->producto_id,
                    'cantidad' => $linea['cantidad'],
                    'referencia' => $reserva['numero'],
                    'asignaciones_lotes' => $asignaciones['asignaciones_lotes'],
                    'asignaciones_series' => $asignaciones['asignaciones_series'],
                    'observacion' => 'Devolución al proveedor de recepción '.$recepcion->numero,
                ]);

                $detalleDevolucion = new DevolucionCompraDetalle([
                    'recepcion_compra_id' => $recepcion->getKey(),
                    'recepcion_compra_detalle_id' => $detalleRecepcion->getKey(),
                    'operacion_inventario_id' => $operacion->getKey(),
                    'cantidad' => $linea['cantidad'],
                    'costo_unitario' => $detalleRecepcion->costo_unitario,
                ]);
                $detalleDevolucion->forceFill(['empresa_id' => $bloqueada->getKey()]);
                $devolucion->detalles()->save($detalleDevolucion);
            }

            return ['devolucion' => $this->cargarDevolucionCompra($devolucion), 'repetida' => false];
        });
    }

    /**
     * @param  array{clave_idempotencia: string, fecha: string, observacion?: ?string, detalles: list<array{detalle_origen_id: int, cantidad: string}>}  $datos
     * @return array{devolucion: DevolucionVenta, repetida: bool}
     */
    public function registrarVenta(Empresa $empresa, User $usuario, int $pedidoId, int $despachoId, array $datos): array
    {
        $lineas = $this->normalizarLineas($datos['detalles']);

        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $pedidoId, $despachoId, $datos, $lineas): array {
            $pedido = $bloqueada->pedidosVenta()->whereKey($pedidoId)->lockForUpdate()->firstOrFail();
            $despacho = $pedido->despachos()->whereKey($despachoId)->lockForUpdate()->firstOrFail();
            $hash = $this->hashSolicitud('venta', $pedidoId, $despachoId, $datos, $lineas);
            $existente = $bloqueada->devolucionesVenta()
                ->where('clave_idempotencia', $datos['clave_idempotencia'])
                ->lockForUpdate()
                ->first();

            if ($existente !== null) {
                abort_unless(
                    (int) $existente->pedido_venta_id === $pedidoId
                    && (int) $existente->despacho_venta_id === $despachoId
                    && hash_equals($existente->hash_solicitud, $hash),
                    409,
                    'La clave de idempotencia ya se utilizó con otra solicitud.'
                );

                return ['devolucion' => $this->cargarDevolucionVenta($existente), 'repetida' => true];
            }

            $reserva = $this->numeracion->reservar($bloqueada, 'devolucion_venta');
            $devolucion = $bloqueada->devolucionesVenta()->create([
                'pedido_venta_id' => $pedido->getKey(),
                'despacho_venta_id' => $despacho->getKey(),
                'serie_documento_id' => $reserva['serie_documento_id'],
                'correlativo' => $reserva['correlativo'],
                'usuario_id' => $usuario->getKey(),
                'numero' => $reserva['numero'],
                'clave_idempotencia' => $datos['clave_idempotencia'],
                'hash_solicitud' => $hash,
                'fecha' => $datos['fecha'],
                'observacion' => $datos['observacion'] ?? null,
            ]);

            foreach ($lineas as $linea) {
                $detalleDespacho = $despacho->detalles()
                    ->whereKey($linea['detalle_origen_id'])
                    ->lockForUpdate()
                    ->firstOrFail();
                $detallePedido = $detalleDespacho->detallePedido()->lockForUpdate()->firstOrFail();

                if ($detallePedido->tipo_producto !== 'producto') {
                    throw ValidationException::withMessages([
                        'detalles' => 'Solo se pueden devolver productos despachados. Los servicios requieren su propio flujo de nota de crédito.',
                    ]);
                }

                if ($detalleDespacho->cantidad_bonificada > 0 && ! $linea['cantidad_bonificada_informada']) {
                    throw ValidationException::withMessages([
                        'detalles' => 'Indique explícitamente cuántas unidades bonificadas se devuelven para una línea que contiene bonificaciones.',
                    ]);
                }

                $movimientoOriginal = $detalleDespacho->operacionInventario
                    ->movimientos()
                    ->where('almacen_id', $despacho->almacen_id)
                    ->where('producto_id', $detallePedido->producto_id)
                    ->firstOrFail();
                $cantidadDisponible = $this->cantidad((string) $detalleDespacho->cantidad)
                    ->minus($this->cantidad($this->cantidadDevueltaVenta($bloqueada, $detalleDespacho)));

                $this->validarCantidadDisponible($linea['cantidad'], $cantidadDisponible);
                $cantidadBonificada = $this->cantidad($linea['cantidad_bonificada']);
                $cantidadCobrableDevuelta = $this->cantidad($linea['cantidad'])->minus($cantidadBonificada)->toScale(6);
                if ($cantidadBonificada->isGreaterThan($this->cantidad((string) $detalleDespacho->cantidad_bonificada)
                    ->minus($this->cantidad($this->cantidadBonificadaDevuelta($bloqueada, $detalleDespacho))))
                    || $cantidadCobrableDevuelta->isGreaterThan($this->cantidad((string) $detalleDespacho->cantidad_cobrable)
                        ->minus($this->cantidad($this->cantidadCobrableDevuelta($bloqueada, $detalleDespacho))))) {
                    abort(409, 'La clasificación de la devolución supera las cantidades cobrables o bonificadas del despacho aún disponibles.');
                }
                $costoOriginal = (string) $movimientoOriginal->costo_unitario;
                $producto = $detallePedido->producto()->firstOrFail();
                $asignaciones = $this->inventario->prepararAsignacionesDevolucion(
                    $bloqueada,
                    $producto,
                    $movimientoOriginal,
                    $linea['cantidad'],
                    $linea['lotes'],
                    $linea['series'],
                    $linea['motivo_seleccion_lote'],
                    $usuario,
                    true,
                );

                $operacion = $this->inventario->registrarEntradaDevolucionVenta($bloqueada, $usuario, [
                    'almacen_id' => (int) $despacho->almacen_id,
                    'producto_id' => (int) $detallePedido->producto_id,
                    'cantidad' => $linea['cantidad'],
                    'costo_unitario' => $costoOriginal,
                    'referencia' => $reserva['numero'],
                    'asignaciones_lotes' => $asignaciones['asignaciones_lotes'],
                    'series' => $asignaciones['asignaciones_series'],
                    'observacion' => 'Devolución de cliente del despacho '.$despacho->numero,
                ]);

                $detalleDevolucion = new DevolucionVentaDetalle([
                    'despacho_venta_id' => $despacho->getKey(),
                    'despacho_venta_detalle_id' => $detalleDespacho->getKey(),
                    'operacion_inventario_id' => $operacion->getKey(),
                    'cantidad' => $linea['cantidad'],
                    'cantidad_bonificada' => (string) $cantidadBonificada,
                    'cantidad_facturada_disponible' => (string) $this->cantidadFacturableAlDevolver($bloqueada, $detallePedido, (string) $cantidadCobrableDevuelta),
                    'costo_unitario' => $costoOriginal,
                ]);
                $detalleDevolucion->forceFill(['empresa_id' => $bloqueada->getKey()]);
                $devolucion->detalles()->save($detalleDevolucion);
            }

            return ['devolucion' => $this->cargarDevolucionVenta($devolucion), 'repetida' => false];
        });
    }

    private function cantidadDevueltaCompra(Empresa $empresa, RecepcionCompraDetalle $detalle): string
    {
        return (string) DevolucionCompraDetalle::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('recepcion_compra_detalle_id', $detalle->getKey())
            ->whereHas('devolucion', fn ($consulta) => $consulta->whereDoesntHave('reversion'))
            ->sum('cantidad');
    }

    private function cantidadDevueltaVenta(Empresa $empresa, DespachoVentaDetalle $detalle): string
    {
        return (string) DevolucionVentaDetalle::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('despacho_venta_detalle_id', $detalle->getKey())
            ->whereHas('devolucion', fn ($consulta) => $consulta->whereDoesntHave('reversion'))
            ->sum('cantidad');
    }

    private function cantidadBonificadaDevuelta(Empresa $empresa, DespachoVentaDetalle $detalle): string
    {
        return (string) DevolucionVentaDetalle::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('despacho_venta_detalle_id', $detalle->getKey())
            ->whereHas('devolucion', fn ($consulta) => $consulta->whereDoesntHave('reversion'))
            ->sum('cantidad_bonificada');
    }

    private function cantidadCobrableDevuelta(Empresa $empresa, DespachoVentaDetalle $detalle): string
    {
        return (string) DevolucionVentaDetalle::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('despacho_venta_detalle_id', $detalle->getKey())
            ->whereHas('devolucion', fn ($consulta) => $consulta->whereDoesntHave('reversion'))
            ->selectRaw('COALESCE(SUM(cantidad - cantidad_bonificada), 0) as total')
            ->value('total');
    }

    private function cantidadFacturableAlDevolver(Empresa $empresa, PedidoVentaDetalle $detallePedido, string $cantidadDevolucion): BigDecimal
    {
        $facturado = BigDecimal::of((string) DB::table('documento_financiero_venta_detalles as detalle')
            ->join('documentos_financieros_venta as documento', function ($join): void {
                $join->on('documento.id', '=', 'detalle.documento_financiero_venta_id')
                    ->on('documento.empresa_id', '=', 'detalle.empresa_id');
            })
            ->where('detalle.empresa_id', $empresa->getKey())
            ->where('detalle.pedido_venta_detalle_id', $detallePedido->getKey())
            ->sum('detalle.cantidad'))
            ->toScale(6, RoundingMode::HalfUp);

        $devueltoAntes = BigDecimal::of((string) DB::table('devolucion_venta_detalles as detalle')
            ->join('devoluciones_venta as devolucion', function ($join): void {
                $join->on('devolucion.id', '=', 'detalle.devolucion_venta_id')
                    ->on('devolucion.empresa_id', '=', 'detalle.empresa_id');
            })
            ->join('despacho_venta_detalles as despacho_detalle', function ($join): void {
                $join->on('despacho_detalle.id', '=', 'detalle.despacho_venta_detalle_id')
                    ->on('despacho_detalle.empresa_id', '=', 'detalle.empresa_id');
            })
            ->where('detalle.empresa_id', $empresa->getKey())
            ->where('despacho_detalle.pedido_venta_detalle_id', $detallePedido->getKey())
            ->whereNotExists(fn ($consulta) => $consulta->selectRaw('1')
                ->from('reversiones_devolucion_venta as reversion')
                ->whereColumn('reversion.empresa_id', 'devolucion.empresa_id')
                ->whereColumn('reversion.devolucion_venta_id', 'devolucion.id'))
            ->sum(DB::raw('detalle.cantidad - detalle.cantidad_bonificada')))
            ->toScale(6, RoundingMode::HalfUp);
        $disponible = $facturado->minus($devueltoAntes)->toScale(6);
        if (! $disponible->isGreaterThan('0')) {
            return BigDecimal::zero()->toScale(6);
        }

        $cantidad = BigDecimal::of($cantidadDevolucion)->toScale(6, RoundingMode::Unnecessary);

        return $cantidad->isLessThan($disponible) ? $cantidad : $disponible;
    }

    /** @param list<array{detalle_origen_id: int, cantidad: string, cantidad_bonificada: string}> $lineas */
    private function hashSolicitud(string $tipo, int $documentoId, int $origenId, array $datos, array $lineas): string
    {
        return hash('sha256', json_encode([
            'tipo' => $tipo,
            'documento_id' => $documentoId,
            'origen_id' => $origenId,
            'fecha' => $datos['fecha'],
            'observacion' => $datos['observacion'] ?? null,
            'detalles' => $lineas,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @param list<array{detalle_origen_id: int, cantidad: string, cantidad_bonificada?: string}> $lineas */
    private function normalizarLineas(array $lineas): array
    {
        $resultado = [];
        foreach ($lineas as $linea) {
            $cantidad = $this->cantidad((string) $linea['cantidad']);
            $cantidadBonificadaInformada = array_key_exists('cantidad_bonificada', $linea);
            $cantidadBonificada = $this->cantidad((string) ($linea['cantidad_bonificada'] ?? '0'));
            if (! $cantidad->isGreaterThan('0')) {
                throw ValidationException::withMessages(['detalles' => 'Las cantidades de devolución deben ser mayores que cero.']);
            }

            if ($cantidadBonificada->isNegative() || $cantidadBonificada->isGreaterThan($cantidad)) {
                throw ValidationException::withMessages(['detalles' => 'La cantidad bonificada devuelta debe estar entre cero y la cantidad total devuelta.']);
            }

            $resultado[] = [
                'detalle_origen_id' => (int) $linea['detalle_origen_id'],
                'cantidad' => (string) $cantidad,
                'cantidad_bonificada' => (string) $cantidadBonificada,
                'cantidad_bonificada_informada' => $cantidadBonificadaInformada,
                'lotes' => collect($linea['lotes'] ?? [])->map(fn (array $fila): array => [
                    'lote_id' => (int) $fila['lote_id'],
                    'cantidad' => (string) $this->cantidad((string) $fila['cantidad']),
                ])->sortBy('lote_id')->values()->all(),
                'series' => collect($linea['series'] ?? [])->map(fn ($id): int => (int) $id)->sort()->values()->all(),
                'motivo_seleccion_lote' => $linea['motivo_seleccion_lote'] ?? null,
            ];
        }

        usort($resultado, fn (array $a, array $b): int => $a['detalle_origen_id'] <=> $b['detalle_origen_id']);
        if (count(array_unique(array_column($resultado, 'detalle_origen_id'))) !== count($resultado)) {
            throw ValidationException::withMessages(['detalles' => 'Una línea de origen solo puede aparecer una vez por devolución.']);
        }

        return $resultado;
    }

    private function validarCantidadDisponible(string $cantidad, BigDecimal $disponible): void
    {
        if (! $disponible->isGreaterThan('0') || BigDecimal::of($cantidad)->isGreaterThan($disponible)) {
            abort(409, 'La devolución supera la cantidad recibida o despachada que aún está disponible.');
        }
    }

    private function cantidad(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(6, RoundingMode::HalfUp);
    }

    private function cargarDevolucionCompra(DevolucionCompra $devolucion): DevolucionCompra
    {
        return $devolucion->load([
            'ordenCompra.proveedor',
            'recepcion.almacen',
            'serie',
            'usuario',
            'detalles.detalleRecepcion.detalleCompra.producto',
            'detalles.operacionInventario.movimientos',
        ]);
    }

    private function cargarDevolucionVenta(DevolucionVenta $devolucion): DevolucionVenta
    {
        return $devolucion->load([
            'pedido.cliente',
            'despacho.almacen',
            'serie',
            'usuario',
            'detalles.detalleDespacho.detallePedido.producto',
            'detalles.operacionInventario.movimientos',
        ]);
    }

    /**
     * @template T
     *
     * @param  Closure(Empresa): T  $operacion
     * @return T
     */
    private function transaccionDeEmpresa(Empresa $empresa, User $usuario, Closure $operacion): mixed
    {
        return DB::transaction(function () use ($empresa, $usuario, $operacion): mixed {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite devoluciones.');

            $membresia = EmpresaUsuario::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('user_id', $usuario->getKey())
                ->lockForUpdate()
                ->first();
            abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');

            return $operacion($bloqueada);
        });
    }
}
