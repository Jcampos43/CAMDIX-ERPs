<?php

namespace App\Services;

use App\Models\DevolucionCompra;
use App\Models\DevolucionCompraDetalle;
use App\Models\DevolucionVenta;
use App\Models\DevolucionVentaDetalle;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\ReversionDevolucionCompra;
use App\Models\ReversionDevolucionCompraDetalle;
use App\Models\ReversionDevolucionVenta;
use App\Models\ReversionDevolucionVentaDetalle;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReversionDevolucionService
{
    public function __construct(
        private readonly InventarioService $inventario,
        private readonly NumeracionDevolucionService $numeracion,
    ) {}

    /**
     * Revierte íntegramente una devolución de compra mediante entradas compensatorias y conserva su historial.
     *
     * @param  array{clave_idempotencia: string, observacion?: ?string}  $datos
     * @return array{devolucion: DevolucionCompra, reversion: ReversionDevolucionCompra, repetida: bool}
     */
    public function revertirCompra(Empresa $empresa, User $usuario, int $ordenId, int $recepcionId, int $devolucionId, array $datos): array
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $ordenId, $recepcionId, $devolucionId, $datos): array {
            $devolucion = $bloqueada->devolucionesCompra()
                ->whereKey($devolucionId)
                ->where('orden_compra_id', $ordenId)
                ->where('recepcion_compra_id', $recepcionId)
                ->lockForUpdate()
                ->firstOrFail();
            $hash = $this->hashSolicitud('compra', $devolucionId, $datos);
            $existente = $bloqueada->reversionesDevolucionCompra()
                ->where('clave_idempotencia', $datos['clave_idempotencia'])
                ->lockForUpdate()
                ->first();

            if ($existente !== null) {
                abort_unless(
                    (int) $existente->devolucion_compra_id === $devolucionId
                    && hash_equals($existente->hash_solicitud, $hash),
                    409,
                    'La clave de idempotencia ya se utilizó con otra reversión.'
                );

                return [
                    'devolucion' => $this->cargarDevolucionCompra($devolucion),
                    'reversion' => $this->cargarReversionCompra($existente),
                    'repetida' => true,
                ];
            }

            abort_if($devolucion->reversion()->exists(), 409, 'La devolución ya fue revertida.');
            $devolucion->loadMissing('recepcion');
            $detalles = $devolucion->detalles()
                ->with(['detalleRecepcion.detalleCompra', 'operacionInventario.movimientos'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            abort_if($detalles->isEmpty(), 409, 'La devolución no contiene líneas para revertir.');

            $reserva = $this->numeracion->reservar($bloqueada, 'reversion_devolucion_compra');
            $reversion = $devolucion->reversion()->create([
                'empresa_id' => $bloqueada->getKey(),
                'serie_documento_id' => $reserva['serie_documento_id'],
                'correlativo' => $reserva['correlativo'],
                'usuario_id' => $usuario->getKey(),
                'numero' => $reserva['numero'],
                'clave_idempotencia' => $datos['clave_idempotencia'],
                'hash_solicitud' => $hash,
                'fecha' => now()->toDateString(),
                'observacion' => $datos['observacion'] ?? 'Reversión íntegra de '.$devolucion->numero,
            ]);

            foreach ($detalles as $detalle) {
                /** @var DevolucionCompraDetalle $detalle */
                $recepcion = $detalle->detalleRecepcion;
                $lineaCompra = $recepcion?->detalleCompra;
                abort_unless($recepcion !== null && $lineaCompra !== null, 409, 'No se encontró la línea original de la devolución.');
                $recepcionCompra = $devolucion->recepcion;
                abort_unless($recepcionCompra !== null, 409, 'No se encontró la recepción original de la devolución.');
                $movimientoOriginal = $detalle->operacionInventario?->movimientos
                    ->first(fn ($movimiento): bool => $movimiento->tipo === 'devolucion_compra_salida');
                abort_unless($movimientoOriginal !== null, 409, 'No se encontró el movimiento original de la devolución.');

                $asignaciones = $this->inventario->asignacionesParaReversion($movimientoOriginal);
                $operacion = $this->inventario->registrarEntradaReversionDevolucionCompra($bloqueada, $usuario, [
                    'almacen_id' => (int) $recepcionCompra->almacen_id,
                    'producto_id' => (int) $lineaCompra->producto_id,
                    'cantidad' => (string) $detalle->cantidad,
                    'costo_unitario' => (string) $movimientoOriginal->costo_unitario,
                    'referencia' => $reserva['numero'],
                    'asignaciones_lotes' => $asignaciones['asignaciones_lotes'],
                    'series' => $asignaciones['series'],
                    'observacion' => 'Reversión de devolución de compra '.$devolucion->numero,
                ]);

                $lineaReversion = new ReversionDevolucionCompraDetalle([
                    'devolucion_compra_id' => $devolucion->getKey(),
                    'devolucion_compra_detalle_id' => $detalle->getKey(),
                    'operacion_inventario_id' => $operacion->getKey(),
                    'cantidad' => $detalle->cantidad,
                    'costo_unitario' => $movimientoOriginal->costo_unitario,
                ]);
                $lineaReversion->forceFill(['empresa_id' => $bloqueada->getKey()]);
                $reversion->detalles()->save($lineaReversion);
            }

            return [
                'devolucion' => $this->cargarDevolucionCompra($devolucion),
                'reversion' => $this->cargarReversionCompra($reversion),
                'repetida' => false,
            ];
        });
    }

    /**
     * Revierte íntegramente una devolución de venta mediante salidas compensatorias sin generar stock negativo.
     *
     * @param  array{clave_idempotencia: string, observacion?: ?string}  $datos
     * @return array{devolucion: DevolucionVenta, reversion: ReversionDevolucionVenta, repetida: bool}
     */
    public function revertirVenta(Empresa $empresa, User $usuario, int $pedidoId, int $despachoId, int $devolucionId, array $datos): array
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $pedidoId, $despachoId, $devolucionId, $datos): array {
            $devolucion = $bloqueada->devolucionesVenta()
                ->whereKey($devolucionId)
                ->where('pedido_venta_id', $pedidoId)
                ->where('despacho_venta_id', $despachoId)
                ->lockForUpdate()
                ->firstOrFail();
            $hash = $this->hashSolicitud('venta', $devolucionId, $datos);
            $existente = $bloqueada->reversionesDevolucionVenta()
                ->where('clave_idempotencia', $datos['clave_idempotencia'])
                ->lockForUpdate()
                ->first();

            if ($existente !== null) {
                abort_unless(
                    (int) $existente->devolucion_venta_id === $devolucionId
                    && hash_equals($existente->hash_solicitud, $hash),
                    409,
                    'La clave de idempotencia ya se utilizó con otra reversión.'
                );

                return [
                    'devolucion' => $this->cargarDevolucionVenta($devolucion),
                    'reversion' => $this->cargarReversionVenta($existente),
                    'repetida' => true,
                ];
            }

            abort_if($devolucion->reversion()->exists(), 409, 'La devolución ya fue revertida.');
            abort_if(
                $devolucion->notaCreditoVenta()->whereDoesntHave('reversion')->exists(),
                409,
                'Revierte primero la nota de crédito financiera para poder revertir esta devolución.'
            );

            $detalles = $devolucion->detalles()
                ->with(['detalleDespacho.detallePedido', 'detalleDespacho.despacho', 'operacionInventario.movimientos'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            abort_if($detalles->isEmpty(), 409, 'La devolución no contiene líneas para revertir.');

            $reserva = $this->numeracion->reservar($bloqueada, 'reversion_devolucion_venta');
            $reversion = $devolucion->reversion()->create([
                'empresa_id' => $bloqueada->getKey(),
                'serie_documento_id' => $reserva['serie_documento_id'],
                'correlativo' => $reserva['correlativo'],
                'usuario_id' => $usuario->getKey(),
                'numero' => $reserva['numero'],
                'clave_idempotencia' => $datos['clave_idempotencia'],
                'hash_solicitud' => $hash,
                'fecha' => now()->toDateString(),
                'observacion' => $datos['observacion'] ?? 'Reversión íntegra de '.$devolucion->numero,
            ]);

            foreach ($detalles as $detalle) {
                /** @var DevolucionVentaDetalle $detalle */
                $detalleDespacho = $detalle->detalleDespacho;
                $lineaPedido = $detalleDespacho?->detallePedido;
                abort_unless($detalleDespacho !== null && $lineaPedido !== null, 409, 'No se encontró la línea original de la devolución.');
                $despacho = $detalleDespacho->despacho;
                abort_unless($despacho !== null, 409, 'No se encontró el despacho original de la devolución.');

                $movimientoDevolucion = $detalle->operacionInventario?->movimientos
                    ->first(fn ($movimiento): bool => $movimiento->tipo === 'devolucion_venta_entrada');
                abort_unless($movimientoDevolucion !== null, 409, 'No se encontro el movimiento de entrada de la devolucion.');
                $asignaciones = $this->inventario->asignacionesParaReversion($movimientoDevolucion, true);
                $operacion = $this->inventario->registrarSalidaReversionDevolucionVenta($bloqueada, $usuario, [
                    'almacen_id' => (int) $despacho->almacen_id,
                    'producto_id' => (int) $lineaPedido->producto_id,
                    'cantidad' => (string) $detalle->cantidad,
                    'referencia' => $reserva['numero'],
                    'asignaciones_lotes' => $asignaciones['asignaciones_lotes'],
                    'asignaciones_series' => $asignaciones['asignaciones_series'],
                    'observacion' => 'Reversión de devolución de venta '.$devolucion->numero,
                ]);
                $costoSalida = $operacion->movimientos->first(fn ($movimiento): bool => $movimiento->tipo === 'reversion_devolucion_venta_salida')?->costo_unitario;
                abort_unless($costoSalida !== null, 409, 'No se registró la salida compensatoria del inventario.');

                $lineaReversion = new ReversionDevolucionVentaDetalle([
                    'devolucion_venta_id' => $devolucion->getKey(),
                    'devolucion_venta_detalle_id' => $detalle->getKey(),
                    'operacion_inventario_id' => $operacion->getKey(),
                    'cantidad' => $detalle->cantidad,
                    'cantidad_bonificada' => $detalle->cantidad_bonificada,
                    'costo_unitario' => $costoSalida,
                ]);
                $lineaReversion->forceFill(['empresa_id' => $bloqueada->getKey()]);
                $reversion->detalles()->save($lineaReversion);
            }

            return [
                'devolucion' => $this->cargarDevolucionVenta($devolucion),
                'reversion' => $this->cargarReversionVenta($reversion),
                'repetida' => false,
            ];
        });
    }

    private function cargarDevolucionCompra(DevolucionCompra $devolucion): DevolucionCompra
    {
        return $devolucion->load(['recepcion.almacen', 'reversion.serie', 'reversion.usuario', 'reversion.detalles.operacionInventario.movimientos']);
    }

    private function cargarDevolucionVenta(DevolucionVenta $devolucion): DevolucionVenta
    {
        return $devolucion->load(['reversion.serie', 'reversion.usuario', 'reversion.detalles.operacionInventario.movimientos', 'notaCreditoVenta.serie', 'notaCreditoVenta.reversion', 'notaCreditoVenta.detalles', 'notaCreditoVenta.aplicaciones']);
    }

    private function cargarReversionCompra(ReversionDevolucionCompra $reversion): ReversionDevolucionCompra
    {
        return $reversion->load(['serie', 'usuario', 'detalles.detalleDevolucion', 'detalles.operacionInventario.movimientos']);
    }

    private function cargarReversionVenta(ReversionDevolucionVenta $reversion): ReversionDevolucionVenta
    {
        return $reversion->load(['serie', 'usuario', 'detalles.detalleDevolucion', 'detalles.operacionInventario.movimientos']);
    }

    /** @param array{clave_idempotencia: string, observacion?: ?string} $datos */
    private function hashSolicitud(string $tipo, int $devolucionId, array $datos): string
    {
        return hash('sha256', json_encode([
            'tipo' => $tipo,
            'devolucion_id' => $devolucionId,
            'observacion' => $datos['observacion'] ?? null,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @template T
     *
     * @param  callable(Empresa): T  $operacion
     * @return T
     */
    private function transaccionDeEmpresa(Empresa $empresa, User $usuario, callable $operacion): mixed
    {
        return DB::transaction(function () use ($empresa, $usuario, $operacion): mixed {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite reversiones.');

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
