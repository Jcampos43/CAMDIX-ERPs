<?php

namespace App\Services;

use App\Models\DespachoVenta;
use App\Models\DespachoVentaDetalle;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\EntregaServicioVenta;
use App\Models\EntregaServicioVentaDetalle;
use App\Models\ListaPrecio;
use App\Models\PedidoVenta;
use App\Models\PedidoVentaDetalle;
use App\Models\Tercero;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VentaService
{
    private const MAX_SUBTOTAL = '999999999999999999999999999999.9999999999';

    public function __construct(
        private readonly InventarioService $inventario,
        private readonly PoliticaPreciosVentaService $politicaPrecios,
        private readonly CalculoTotalesVentaService $calculoTotales,
        private readonly ProgramacionPagosVentaService $programacionPagos,
        private readonly NumeracionDocumentoVentaService $numeracionDocumentos,
        private readonly NotaVentaService $notasVenta,
        private readonly ReservaInventarioService $reservas,
    ) {}

    /** @param array<string, mixed> $datos */
    public function crear(Empresa $empresa, User $usuario, array $datos): PedidoVenta
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos): PedidoVenta {
            $this->clienteActivo($empresaBloqueada, (int) $datos['tercero_id']);
            $lista = $this->politicaPrecios->resolverLista($empresaBloqueada, $datos['lista_precio_id'] ?? null, $datos['fecha']);
            $moneda = $lista?->moneda ?? $empresaBloqueada->codigo_moneda;
            $tipoCambio = $this->politicaPrecios->resolverTipoCambio($empresaBloqueada, $moneda, $datos['tipo_cambio'] ?? null);
            $numeracion = $this->numeracionDocumentos->reservar($empresaBloqueada, 'pedido_venta');

            $pedido = $empresaBloqueada->pedidosVenta()->create([
                'tercero_id' => $datos['tercero_id'],
                'lista_precio_id' => $lista?->getKey(),
                'serie_documento_id' => $numeracion['serie_documento_id'],
                'correlativo' => $numeracion['correlativo'],
                'usuario_solicita_id' => $usuario->getKey(),
                'numero' => $numeracion['numero'],
                'fecha' => $datos['fecha'],
                'condicion_pago' => $datos['condicion_pago'] ?? 'contado',
                'moneda' => $moneda,
                'tipo_cambio' => $tipoCambio,
                'estado' => PedidoVenta::ESTADO_BORRADOR,
                'subtotal' => '0.0000000000',
                'descuento_documento_porcentaje' => $datos['descuento_documento_porcentaje'] ?? '0',
                'observacion' => $datos['observacion'] ?? null,
            ]);

            $totales = $this->guardarDetalles(
                $empresaBloqueada,
                $pedido,
                $datos['detalles'],
                $lista,
                $datos['descuento_documento_porcentaje'] ?? '0',
            );
            $pedido->forceFill($totales)->save();
            $this->programacionPagos->sincronizar(
                $empresaBloqueada,
                $pedido,
                $pedido->condicion_pago,
                $pedido->fecha->format('Y-m-d'),
                (string) $pedido->total,
                $datos['cuotas'] ?? null,
                true,
            );

            return $this->cargarPedido($empresaBloqueada, (int) $pedido->getKey());
        });
    }

    /** @param array<string, mixed> $datos */
    public function actualizar(Empresa $empresa, User $usuario, int $pedidoId, array $datos): PedidoVenta
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($pedidoId, $datos): PedidoVenta {
            $pedido = $empresaBloqueada->pedidosVenta()->whereKey($pedidoId)->lockForUpdate()->firstOrFail();

            if ($pedido->estado !== PedidoVenta::ESTADO_BORRADOR) {
                abort(409, 'Solo se puede modificar un pedido en borrador.');
            }

            $terceroId = (int) ($datos['tercero_id'] ?? $pedido->tercero_id);
            $this->clienteActivo($empresaBloqueada, $terceroId);

            $fecha = $datos['fecha'] ?? $pedido->fecha->format('Y-m-d');
            $listaId = array_key_exists('lista_precio_id', $datos) ? $datos['lista_precio_id'] : $pedido->lista_precio_id;
            $lista = $this->politicaPrecios->resolverLista($empresaBloqueada, $listaId, $fecha);
            $listaCambiada = (string) ($lista?->getKey() ?? '') !== (string) ($pedido->lista_precio_id ?? '');

            if ($listaCambiada && ! array_key_exists('detalles', $datos)) {
                throw ValidationException::withMessages([
                    'detalles' => 'Debe enviar los detalles al cambiar la lista de precios.',
                ]);
            }

            if (array_key_exists('descuento_documento_porcentaje', $datos) && ! array_key_exists('detalles', $datos)) {
                throw ValidationException::withMessages(['detalles' => 'Debe enviar las líneas al modificar el descuento del documento.']);
            }

            $moneda = $lista?->moneda ?? $empresaBloqueada->codigo_moneda;
            $tipoCambio = $this->politicaPrecios->resolverTipoCambio(
                $empresaBloqueada,
                $moneda,
                $datos['tipo_cambio'] ?? null,
                $listaCambiada ? null : $pedido->tipo_cambio
            );
            $condicionPago = $datos['condicion_pago'] ?? $pedido->condicion_pago;

            $pedido->forceFill([
                'tercero_id' => $terceroId,
                'lista_precio_id' => $lista?->getKey(),
                'fecha' => $fecha,
                'condicion_pago' => $condicionPago,
                'moneda' => $moneda,
                'tipo_cambio' => $tipoCambio,
                'descuento_documento_porcentaje' => $datos['descuento_documento_porcentaje'] ?? $pedido->descuento_documento_porcentaje,
                'observacion' => array_key_exists('observacion', $datos) ? $datos['observacion'] : $pedido->observacion,
            ])->save();

            if (array_key_exists('detalles', $datos)) {
                $pedido->detalles()->delete();
                $totales = $this->guardarDetalles(
                    $empresaBloqueada,
                    $pedido,
                    $datos['detalles'],
                    $lista,
                    (string) ($datos['descuento_documento_porcentaje'] ?? $pedido->descuento_documento_porcentaje),
                );
                $pedido->forceFill($totales)->save();
            }

            $this->programacionPagos->sincronizar(
                $empresaBloqueada,
                $pedido,
                $condicionPago,
                $fecha,
                (string) $pedido->total,
                $datos['cuotas'] ?? null,
            );

            return $this->cargarPedido($empresaBloqueada, (int) $pedido->getKey());
        });
    }

    public function aprobar(Empresa $empresa, User $usuario, int $pedidoId): PedidoVenta
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $pedidoId): PedidoVenta {
            $pedido = $empresaBloqueada->pedidosVenta()->whereKey($pedidoId)->lockForUpdate()->firstOrFail();

            if ($pedido->estado !== PedidoVenta::ESTADO_BORRADOR || ! $pedido->detalles()->exists()) {
                abort(409, 'El pedido debe estar en borrador y tener detalles para aprobarse.');
            }

            $pedido->forceFill([
                'estado' => PedidoVenta::ESTADO_APROBADO,
                'usuario_aprueba_id' => $usuario->getKey(),
                'aprobado_at' => now(),
            ])->save();

            return $this->cargarPedido($empresaBloqueada, (int) $pedido->getKey());
        });
    }

    /** @param array<string, mixed> $datos */
    public function despachar(Empresa $empresa, User $usuario, int $pedidoId, array $datos): DespachoVenta
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $pedidoId, $datos): DespachoVenta {
            $pedido = $empresaBloqueada->pedidosVenta()->whereKey($pedidoId)->lockForUpdate()->firstOrFail();

            if (! in_array($pedido->estado, [PedidoVenta::ESTADO_APROBADO, PedidoVenta::ESTADO_DESPACHO_PARCIAL], true)) {
                abort(409, 'Solo se despachan pedidos aprobados que aún tengan cantidades pendientes.');
            }

            $almacen = $empresaBloqueada->almacenes()
                ->whereKey($datos['almacen_id'])
                ->where('activo', true)
                ->lockForUpdate()
                ->firstOrFail();

            $lineas = [];

            foreach ($datos['detalles'] as $indice => $lineaSolicitada) {
                $detalle = $pedido->detalles()
                    ->whereKey($lineaSolicitada['detalle_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($detalle->tipo_producto !== 'producto') {
                    throw ValidationException::withMessages([
                        "detalles.{$indice}.detalle_id" => 'Los servicios se registran mediante su flujo de cumplimiento y no mediante un despacho de inventario.',
                    ]);
                }

                $cantidad = $this->cantidad($lineaSolicitada['cantidad']);
                $cantidadPedido = $this->cantidad((string) $detalle->cantidad);
                $cantidadDespachada = $this->cantidad((string) $detalle->cantidad_despachada);
                $pendiente = $cantidadPedido->minus($cantidadDespachada);
                $cantidadCobrablePendiente = $cantidadPedido
                    ->minus($this->cantidad((string) $detalle->cantidad_bonificada))
                    ->minus($this->cantidad((string) $detalle->cantidad_cobrable_despachada));

                if (! $cantidad->isGreaterThan('0')) {
                    throw ValidationException::withMessages([
                        "detalles.{$indice}.cantidad" => 'La cantidad despachada debe ser mayor que cero.',
                    ]);
                }

                if ($cantidad->isGreaterThan($pendiente)) {
                    throw ValidationException::withMessages([
                        "detalles.{$indice}.cantidad" => 'El despacho supera la cantidad pendiente del pedido.',
                    ]);
                }

                $cantidadCobrable = BigDecimal::min($cantidad, BigDecimal::max(BigDecimal::zero()->toScale(6), $cantidadCobrablePendiente));
                $cantidadBonificada = $cantidad->minus($cantidadCobrable)->toScale(6, RoundingMode::HalfUp);

                $lineas[] = [
                    'detalle' => $detalle,
                    'cantidad' => $cantidad,
                    'cantidad_cobrable' => $cantidadCobrable,
                    'cantidad_bonificada' => $cantidadBonificada,
                    'lotes' => $lineaSolicitada['lotes'] ?? [],
                    'motivo_seleccion_lote' => $lineaSolicitada['motivo_seleccion_lote'] ?? null,
                ];
            }

            $despacho = $empresaBloqueada->despachosVenta()->create([
                'pedido_venta_id' => $pedido->getKey(),
                'almacen_id' => $almacen->getKey(),
                'sucursal_id' => $almacen->sucursal_id,
                'usuario_id' => $usuario->getKey(),
                'numero' => $datos['numero'],
                'fecha' => $datos['fecha'],
                'observacion' => $datos['observacion'] ?? null,
            ]);

            foreach ($lineas as $linea) {
                /** @var PedidoVentaDetalle $detalle */
                $detalle = $linea['detalle'];
                /** @var BigDecimal $cantidad */
                $cantidad = $linea['cantidad'];

                $operacion = $this->inventario->registrarSalida($empresaBloqueada, $usuario, [
                    'almacen_id' => (int) $almacen->getKey(),
                    'producto_id' => (int) $detalle->producto_id,
                    'cantidad' => (string) $cantidad,
                    'referencia' => $datos['numero'],
                    'observacion' => 'Despacho de pedido de venta '.$pedido->numero,
                    'lotes' => $linea['lotes'],
                    'motivo_seleccion_lote' => $linea['motivo_seleccion_lote'],
                ], [
                    'pedido_venta_id' => (int) $pedido->getKey(),
                    'detalle_id' => (int) $detalle->getKey(),
                ]);

                $detalleDespacho = new DespachoVentaDetalle([
                    'pedido_venta_detalle_id' => $detalle->getKey(),
                    'operacion_inventario_id' => $operacion->getKey(),
                    'cantidad' => (string) $cantidad,
                    'cantidad_cobrable' => (string) $linea['cantidad_cobrable'],
                    'cantidad_bonificada' => (string) $linea['cantidad_bonificada'],
                ]);
                $detalleDespacho->forceFill(['empresa_id' => $empresaBloqueada->getKey()]);
                $despacho->detalles()->save($detalleDespacho);

                $detalle->forceFill([
                    'cantidad_despachada' => (string) $this->cantidad((string) $detalle->cantidad_despachada)->plus($cantidad),
                    'cantidad_cobrable_despachada' => (string) $this->cantidad((string) $detalle->cantidad_cobrable_despachada)->plus($linea['cantidad_cobrable']),
                    'cantidad_bonificada_despachada' => (string) $this->cantidad((string) $detalle->cantidad_bonificada_despachada)->plus($linea['cantidad_bonificada']),
                ])->save();

                $pendienteDetalle = $this->cantidad((string) $detalle->cantidad)
                    ->minus($this->cantidad((string) $detalle->cantidad_despachada));
                $this->reservas->ajustarTrasDespacho(
                    $empresaBloqueada,
                    $usuario,
                    (int) $pedido->getKey(),
                    (int) $detalle->getKey(),
                    (int) $operacion->getKey(),
                    (string) $pendienteDetalle,
                );
            }

            $pedido->forceFill([
                'estado' => $this->estaCompletamenteAtendido($pedido)
                    ? PedidoVenta::ESTADO_DESPACHADO
                    : PedidoVenta::ESTADO_DESPACHO_PARCIAL,
            ])->save();

            if ($pedido->estado === PedidoVenta::ESTADO_DESPACHADO) {
                $this->reservas->liberarPendientesPedido($empresaBloqueada, $usuario, (int) $pedido->getKey(), 'Pedido completado; se liberó el saldo no despachado.');
            }

            if ($pedido->estado === PedidoVenta::ESTADO_DESPACHADO) {
                $this->notasVenta->emitir($empresaBloqueada, $pedido, $usuario);
            }

            return $despacho->load([
                'pedido.cliente',
                'almacen',
                'usuario',
                'detalles.detallePedido',
                'detalles.operacionInventario.movimientos',
            ]);
        });
    }

    /** @param array<string, mixed> $datos */
    public function registrarEntregaServicio(Empresa $empresa, User $usuario, int $pedidoId, array $datos): EntregaServicioVenta
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $pedidoId, $datos): EntregaServicioVenta {
            $pedido = $bloqueada->pedidosVenta()->whereKey($pedidoId)->lockForUpdate()->firstOrFail();

            if (! in_array($pedido->estado, [PedidoVenta::ESTADO_APROBADO, PedidoVenta::ESTADO_DESPACHO_PARCIAL], true)) {
                abort(409, 'Solo se registran servicios de pedidos aprobados con cumplimiento pendiente.');
            }

            $lineas = [];
            foreach ($datos['detalles'] as $indice => $lineaSolicitada) {
                $detalle = $pedido->detalles()
                    ->whereKey($lineaSolicitada['detalle_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($detalle->tipo_producto !== 'servicio') {
                    throw ValidationException::withMessages([
                        "detalles.{$indice}.detalle_id" => 'La línea indicada no corresponde a un servicio.',
                    ]);
                }

                $cantidad = $this->cantidad($lineaSolicitada['cantidad']);
                $pendiente = $this->cantidad((string) $detalle->cantidad)
                    ->minus($this->cantidad((string) $detalle->cantidad_atendida));
                $cantidadCobrablePendiente = $this->cantidad((string) $detalle->cantidad)
                    ->minus($this->cantidad((string) $detalle->cantidad_bonificada))
                    ->minus($this->cantidad((string) $detalle->cantidad_cobrable_atendida));

                if (! $cantidad->isGreaterThan('0')) {
                    throw ValidationException::withMessages([
                        "detalles.{$indice}.cantidad" => 'La cantidad de servicio cumplida debe ser mayor que cero.',
                    ]);
                }

                if ($cantidad->isGreaterThan($pendiente)) {
                    throw ValidationException::withMessages([
                        "detalles.{$indice}.cantidad" => 'El cumplimiento supera la cantidad pendiente del servicio.',
                    ]);
                }

                $cantidadCobrable = BigDecimal::min($cantidad, BigDecimal::max(BigDecimal::zero()->toScale(6), $cantidadCobrablePendiente));
                $cantidadBonificada = $cantidad->minus($cantidadCobrable)->toScale(6, RoundingMode::HalfUp);
                $lineas[] = [
                    'detalle' => $detalle,
                    'cantidad' => $cantidad,
                    'cantidad_cobrable' => $cantidadCobrable,
                    'cantidad_bonificada' => $cantidadBonificada,
                ];
            }

            $entrega = $bloqueada->entregasServicioVenta()->create([
                'pedido_venta_id' => $pedido->getKey(),
                'usuario_id' => $usuario->getKey(),
                'numero' => $datos['numero'],
                'fecha' => $datos['fecha'],
                'observacion' => $datos['observacion'] ?? null,
            ]);

            foreach ($lineas as $linea) {
                /** @var PedidoVentaDetalle $detalle */
                $detalle = $linea['detalle'];
                /** @var BigDecimal $cantidad */
                $cantidad = $linea['cantidad'];

                $entregaDetalle = new EntregaServicioVentaDetalle([
                    'pedido_venta_detalle_id' => $detalle->getKey(),
                    'cantidad' => (string) $cantidad,
                    'cantidad_cobrable' => (string) $linea['cantidad_cobrable'],
                    'cantidad_bonificada' => (string) $linea['cantidad_bonificada'],
                ]);
                $entregaDetalle->forceFill(['empresa_id' => $bloqueada->getKey()]);
                $entrega->detalles()->save($entregaDetalle);

                $detalle->forceFill([
                    'cantidad_atendida' => (string) $this->cantidad((string) $detalle->cantidad_atendida)->plus($cantidad),
                    'cantidad_cobrable_atendida' => (string) $this->cantidad((string) $detalle->cantidad_cobrable_atendida)->plus($linea['cantidad_cobrable']),
                    'cantidad_bonificada_atendida' => (string) $this->cantidad((string) $detalle->cantidad_bonificada_atendida)->plus($linea['cantidad_bonificada']),
                ])->save();
            }

            $pedido->forceFill([
                'estado' => $this->estaCompletamenteAtendido($pedido)
                    ? PedidoVenta::ESTADO_DESPACHADO
                    : PedidoVenta::ESTADO_DESPACHO_PARCIAL,
            ])->save();

            if ($pedido->estado === PedidoVenta::ESTADO_DESPACHADO) {
                $this->reservas->liberarPendientesPedido($bloqueada, $usuario, (int) $pedido->getKey(), 'Pedido completado; se liberó el saldo no atendido.');
            }

            if ($pedido->estado === PedidoVenta::ESTADO_DESPACHADO) {
                $this->notasVenta->emitir($bloqueada, $pedido, $usuario);
            }

            return $entrega->load(['pedido.cliente', 'usuario', 'detalles.detallePedido']);
        });
    }

    public function anular(Empresa $empresa, User $usuario, int $pedidoId): PedidoVenta
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($pedidoId, $usuario): PedidoVenta {
            $pedido = $empresaBloqueada->pedidosVenta()->whereKey($pedidoId)->lockForUpdate()->firstOrFail();

            if (! in_array($pedido->estado, [PedidoVenta::ESTADO_BORRADOR, PedidoVenta::ESTADO_APROBADO], true)
                || $pedido->despachos()->exists()
                || $pedido->entregasServicio()->exists()) {
                abort(409, 'No se puede anular un pedido con entregas o movimientos ya registrados.');
            }

            $pedido->forceFill([
                'estado' => PedidoVenta::ESTADO_ANULADO,
                'anulado_at' => now(),
            ])->save();
            $this->reservas->liberarPendientesPedido($empresaBloqueada, $usuario, (int) $pedido->getKey(), 'Pedido anulado; se liberó la reserva pendiente.');

            return $this->cargarPedido($empresaBloqueada, (int) $pedido->getKey());
        });
    }

    /**
     * @param  array<string, mixed>  $lineas
     * @return array{subtotal: string, descuento_documento_porcentaje: string, total_descuento: string, base_imponible: string, total_impuesto: string, total: string}
     */
    private function guardarDetalles(Empresa $empresa, PedidoVenta $pedido, array $lineas, ?ListaPrecio $lista, string $descuentoDocumentoPorcentaje): array
    {
        $subtotal = BigDecimal::zero();
        $lineasCalculables = [];

        foreach ($lineas as $indice => $linea) {
            $producto = $empresa->productos()
                ->with('unidadMedida')
                ->whereKey($linea['producto_id'])
                ->where(function ($consulta): void {
                    $consulta->where(fn ($q) => $q->where('tipo', 'producto')->where('controla_existencias', true))
                        ->orWhere(fn ($q) => $q->where('tipo', 'servicio')->where('controla_existencias', false));
                })
                ->where('activo', true)
                ->lockForUpdate()
                ->first();

            abort_unless($producto !== null, 404, 'Producto inventariable no disponible en la empresa activa.');

            if ($producto->unidadMedida === null || ! $producto->unidadMedida->activo) {
                throw ValidationException::withMessages([
                    'detalles' => 'Cada producto debe tener una unidad de medida activa.',
                ]);
            }

            $cantidad = $this->cantidad($linea['cantidad']);
            $cantidadBonificada = $this->cantidad((string) ($linea['cantidad_bonificada'] ?? '0'));

            if (! $cantidad->isGreaterThan('0')) {
                throw ValidationException::withMessages(['detalles' => 'Las cantidades de venta deben ser mayores que cero.']);
            }
            if ($cantidadBonificada->isNegative() || $cantidadBonificada->isGreaterThan($cantidad)) {
                throw ValidationException::withMessages(["detalles.{$indice}.cantidad_bonificada" => 'La cantidad bonificada debe estar entre cero y la cantidad total de la línea.']);
            }

            $precio = $this->politicaPrecios->precioUnitario(
                $empresa,
                $producto,
                $lista,
                "detalles.{$indice}.producto_id",
            );
            $cantidadCobrable = $cantidad->minus($cantidadBonificada)->toScale(6, RoundingMode::HalfUp);
            $importe = $cantidadCobrable->multipliedBy($precio)->toScale(2, RoundingMode::HalfUp);
            $subtotal = $subtotal->plus($importe);

            if ($subtotal->isGreaterThan(self::MAX_SUBTOTAL)) {
                throw ValidationException::withMessages([
                    'detalles' => 'El subtotal excede la capacidad numérica permitida para un pedido.',
                ]);
            }

            $lineasCalculables[] = [
                'producto_id' => $producto->getKey(),
                'tipo_producto' => $producto->tipo,
                'tipo_afectacion_tributaria' => $producto->tipo_afectacion_tributaria,
                'codigo_producto' => $producto->codigo,
                'nombre_producto' => $producto->nombre,
                'simbolo_unidad' => $producto->unidadMedida->simbolo,
                'codigo_unidad_sunat' => $producto->unidadMedida->codigo_sunat,
                'cantidad' => (string) $cantidad,
                'cantidad_bonificada' => (string) $cantidadBonificada,
                'cantidad_despachada' => '0.000000',
                'cantidad_cobrable_despachada' => '0.000000',
                'cantidad_bonificada_despachada' => '0.000000',
                'cantidad_atendida' => '0.000000',
                'cantidad_cobrable_atendida' => '0.000000',
                'cantidad_bonificada_atendida' => '0.000000',
                'precio_unitario' => (string) $precio,
                'subtotal' => (string) $importe,
                'porcentaje_descuento' => $linea['porcentaje_descuento'] ?? '0',
            ];
        }

        $totales = $this->calculoTotales->calcular($empresa, $lineasCalculables, $descuentoDocumentoPorcentaje);
        foreach ($totales['detalles'] as $lineaCalculada) {
            $detalle = new PedidoVentaDetalle($lineaCalculada);
            $detalle->forceFill(['empresa_id' => $empresa->getKey()]);
            $pedido->detalles()->save($detalle);
        }

        unset($totales['detalles']);

        return $totales;
    }

    private function clienteActivo(Empresa $empresa, int $terceroId): Tercero
    {
        $cliente = $empresa->terceros()
            ->whereKey($terceroId)
            ->where('es_cliente', true)
            ->where('activo', true)
            ->lockForUpdate()
            ->first();

        abort_unless($cliente !== null, 404, 'Cliente no disponible en la empresa activa.');

        return $cliente;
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
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($empresaBloqueada->activo, 409, 'La empresa activa no admite cambios de ventas.');

            $membresia = EmpresaUsuario::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('user_id', $usuario->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');

            return $operacion($empresaBloqueada);
        });
    }

    private function cargarPedido(Empresa $empresa, int $pedidoId): PedidoVenta
    {
        return $empresa->pedidosVenta()
            ->with([
                'cliente',
                'listaPrecio',
                'solicitante',
                'aprobador',
                'detalles.producto',
                'notaVenta',
                'documentosFinancieros.cuentaPorCobrar',
                'despachos.almacen',
                'despachos.detalles.operacionInventario.movimientos',
                'entregasServicio.detalles.detallePedido',
                'cuotas',
            ])
            ->whereKey($pedidoId)
            ->firstOrFail();
    }

    private function cantidad(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(6, RoundingMode::HalfUp);
    }

    private function estaCompletamenteAtendido(PedidoVenta $pedido): bool
    {
        return $pedido->detalles()->get()->every(function (PedidoVentaDetalle $detalle): bool {
            $cantidadAtendida = $detalle->tipo_producto === 'servicio'
                ? $detalle->cantidad_atendida
                : $detalle->cantidad_despachada;

            return $this->cantidad((string) $cantidadAtendida)
                ->isGreaterThanOrEqualTo($this->cantidad((string) $detalle->cantidad));
        });
    }
}
