<?php

namespace App\Services;

use App\Models\CompraDetalle;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\OrdenCompra;
use App\Models\RecepcionCompra;
use App\Models\RecepcionCompraDetalle;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompraService
{
    private const MAX_SUBTOTAL = '999999999999999999999999999999.99';

    public function __construct(private readonly InventarioService $inventario) {}

    /** @param array<string, mixed> $datos */
    public function crear(Empresa $empresa, User $usuario, array $datos): OrdenCompra
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos): OrdenCompra {
            $this->proveedorActivo($empresaBloqueada, (int) $datos['tercero_id']);

            $orden = $empresaBloqueada->ordenesCompra()->create([
                'tercero_id' => $datos['tercero_id'],
                'usuario_solicita_id' => $usuario->getKey(),
                'numero' => $datos['numero'],
                'fecha' => $datos['fecha'],
                'moneda' => $empresaBloqueada->codigo_moneda,
                'estado' => OrdenCompra::ESTADO_BORRADOR,
                'subtotal' => '0.0000000000',
                'observacion' => $datos['observacion'] ?? null,
            ]);

            $subtotal = $this->guardarDetalles($empresaBloqueada, $orden, $datos['detalles']);
            $orden->forceFill(['subtotal' => (string) $subtotal])->save();

            return $this->cargarOrden($empresaBloqueada, (int) $orden->getKey());
        });
    }

    /** @param array<string, mixed> $datos */
    public function actualizar(Empresa $empresa, User $usuario, int $ordenId, array $datos): OrdenCompra
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($ordenId, $datos): OrdenCompra {
            $orden = $empresaBloqueada->ordenesCompra()->whereKey($ordenId)->lockForUpdate()->firstOrFail();

            if ($orden->estado !== OrdenCompra::ESTADO_BORRADOR) {
                abort(409, 'Solo se puede modificar una orden en borrador.');
            }

            $terceroId = (int) ($datos['tercero_id'] ?? $orden->tercero_id);
            $this->proveedorActivo($empresaBloqueada, $terceroId);

            $orden->forceFill([
                'tercero_id' => $terceroId,
                'numero' => $datos['numero'] ?? $orden->numero,
                'fecha' => $datos['fecha'] ?? $orden->fecha,
                'observacion' => array_key_exists('observacion', $datos) ? $datos['observacion'] : $orden->observacion,
            ])->save();

            if (array_key_exists('detalles', $datos)) {
                $orden->detalles()->delete();
                $subtotal = $this->guardarDetalles($empresaBloqueada, $orden, $datos['detalles']);
                $orden->forceFill(['subtotal' => (string) $subtotal])->save();
            }

            return $this->cargarOrden($empresaBloqueada, (int) $orden->getKey());
        });
    }

    public function aprobar(Empresa $empresa, User $usuario, int $ordenId): OrdenCompra
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $ordenId): OrdenCompra {
            $orden = $empresaBloqueada->ordenesCompra()->whereKey($ordenId)->lockForUpdate()->firstOrFail();

            if ($orden->estado !== OrdenCompra::ESTADO_BORRADOR || ! $orden->detalles()->exists()) {
                abort(409, 'La orden debe estar en borrador y tener detalles para aprobarse.');
            }

            $orden->forceFill([
                'estado' => OrdenCompra::ESTADO_APROBADA,
                'usuario_aprueba_id' => $usuario->getKey(),
                'aprobado_at' => now(),
            ])->save();

            return $this->cargarOrden($empresaBloqueada, (int) $orden->getKey());
        });
    }

    /** @param array<string, mixed> $datos */
    public function registrarRecepcion(Empresa $empresa, User $usuario, int $ordenId, array $datos): RecepcionCompra
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $ordenId, $datos): RecepcionCompra {
            $orden = $empresaBloqueada->ordenesCompra()->whereKey($ordenId)->lockForUpdate()->firstOrFail();

            if (! in_array($orden->estado, [OrdenCompra::ESTADO_APROBADA, OrdenCompra::ESTADO_RECEPCION_PARCIAL], true)) {
                abort(409, 'Solo se reciben órdenes aprobadas que aún tengan cantidades pendientes.');
            }

            $almacen = $empresaBloqueada->almacenes()
                ->whereKey($datos['almacen_id'])
                ->where('activo', true)
                ->lockForUpdate()
                ->firstOrFail();

            $lineas = [];

            foreach ($datos['detalles'] as $indice => $lineaSolicitada) {
                $detalle = $orden->detalles()
                    ->whereKey($lineaSolicitada['detalle_id'])
                    ->lockForUpdate()
                    ->firstOrFail();
                $cantidad = $this->cantidad($lineaSolicitada['cantidad']);
                $cantidadOrdenada = $this->cantidad((string) $detalle->cantidad);
                $cantidadRecibida = $this->cantidad((string) $detalle->cantidad_recibida);
                $pendiente = $cantidadOrdenada->minus($cantidadRecibida);

                if (! $cantidad->isGreaterThan('0')) {
                    throw ValidationException::withMessages([
                        "detalles.{$indice}.cantidad" => 'La cantidad recibida debe ser mayor que cero.',
                    ]);
                }

                if ($cantidad->isGreaterThan($pendiente)) {
                    throw ValidationException::withMessages([
                        "detalles.{$indice}.cantidad" => 'La recepción supera la cantidad pendiente de la orden.',
                    ]);
                }

                $lineas[] = [
                    'detalle' => $detalle,
                    'cantidad' => $cantidad,
                    'costo_unitario' => $this->costo($lineaSolicitada['costo_unitario']),
                    'lotes' => $lineaSolicitada['lotes'] ?? [],
                    'series' => $lineaSolicitada['series'] ?? [],
                ];
            }

            $recepcion = $empresaBloqueada->recepcionesCompra()->create([
                'orden_compra_id' => $orden->getKey(),
                'almacen_id' => $almacen->getKey(),
                'usuario_id' => $usuario->getKey(),
                'numero' => $datos['numero'],
                'fecha' => $datos['fecha'],
                'documento_tipo_proveedor' => $datos['documento_tipo_proveedor'] ?? null,
                'documento_serie_proveedor' => $datos['documento_serie_proveedor'] ?? null,
                'documento_numero_proveedor' => $datos['documento_numero_proveedor'] ?? null,
                'fecha_documento_proveedor' => $datos['fecha_documento_proveedor'] ?? null,
                'observacion' => $datos['observacion'] ?? null,
            ]);

            foreach ($lineas as $linea) {
                /** @var CompraDetalle $detalle */
                $detalle = $linea['detalle'];
                /** @var BigDecimal $cantidad */
                $cantidad = $linea['cantidad'];
                /** @var BigDecimal $costo */
                $costo = $linea['costo_unitario'];

                $operacion = $this->inventario->registrarEntrada($empresaBloqueada, $usuario, [
                    'almacen_id' => (int) $almacen->getKey(),
                    'producto_id' => (int) $detalle->producto_id,
                    'cantidad' => (string) $cantidad,
                    'costo_unitario' => (string) $costo,
                    'referencia' => $datos['numero'],
                    'observacion' => 'Recepción de orden de compra '.$orden->numero,
                    'lotes' => array_map(fn (array $lote): array => $lote + ['fecha_ingreso' => $datos['fecha']], $linea['lotes']),
                    'series' => $linea['series'],
                ]);

                $this->registrarDetalleRecepcion($recepcion, $detalle, $operacion->getKey(), $cantidad, $costo);

                $detalle->forceFill([
                    'cantidad_recibida' => (string) $this->cantidad((string) $detalle->cantidad_recibida)->plus($cantidad),
                ])->save();
            }

            $todasRecibidas = $orden->detalles()->get()->every(
                fn (CompraDetalle $detalle): bool => $this->cantidad((string) $detalle->cantidad_recibida)
                    ->isGreaterThanOrEqualTo($this->cantidad((string) $detalle->cantidad))
            );
            $orden->forceFill([
                'estado' => $todasRecibidas ? OrdenCompra::ESTADO_RECIBIDA : OrdenCompra::ESTADO_RECEPCION_PARCIAL,
            ])->save();

            return $recepcion->load([
                'ordenCompra.proveedor',
                'almacen',
                'usuario',
                'detalles.detalleCompra',
                'detalles.operacionInventario.movimientos',
            ]);
        });
    }

    public function anular(Empresa $empresa, User $usuario, int $ordenId, string $motivo): OrdenCompra
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 3) {
            throw ValidationException::withMessages(['motivo' => 'Indique un motivo de anulación de al menos 3 caracteres.']);
        }

        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($ordenId, $usuario, $motivo): OrdenCompra {
            $orden = $empresaBloqueada->ordenesCompra()->whereKey($ordenId)->lockForUpdate()->firstOrFail();

            if (! in_array($orden->estado, [OrdenCompra::ESTADO_BORRADOR, OrdenCompra::ESTADO_APROBADA], true)
                || $orden->recepciones()->exists()) {
                abort(409, 'No se puede anular una orden con recepción parcial o completa.');
            }

            $orden->forceFill([
                'estado' => OrdenCompra::ESTADO_ANULADA,
                'usuario_anula_id' => $usuario->getKey(),
                'anulado_at' => now(),
                'motivo_anulacion' => $motivo,
            ])->save();

            return $this->cargarOrden($empresaBloqueada, (int) $orden->getKey());
        });
    }

    /**
     * Serializa órdenes y recepciones con inventario mediante el bloqueo inicial de la empresa.
     *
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

            abort_unless($empresaBloqueada->activo, 409, 'La empresa activa no admite cambios de compras.');

            $membresia = EmpresaUsuario::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('user_id', $usuario->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');

            return $operacion($empresaBloqueada);
        });
    }

    private function proveedorActivo(Empresa $empresa, int $terceroId): void
    {
        $proveedor = $empresa->terceros()
            ->whereKey($terceroId)
            ->where('es_proveedor', true)
            ->where('activo', true)
            ->lockForUpdate()
            ->first();

        abort_unless($proveedor !== null, 404, 'Proveedor no disponible en la empresa activa.');
    }

    /** @param list<array{producto_id: int, cantidad: string, precio_unitario: string}> $lineas */
    private function guardarDetalles(Empresa $empresa, OrdenCompra $orden, array $lineas): BigDecimal
    {
        $subtotal = BigDecimal::zero();

        foreach ($lineas as $linea) {
            $producto = $empresa->productos()
                ->with('unidadMedida')
                ->whereKey($linea['producto_id'])
                ->where('tipo', 'producto')
                ->where('controla_existencias', true)
                ->where('activo', true)
                ->lockForUpdate()
                ->first();

            abort_unless($producto !== null, 404, 'Producto no disponible en la empresa activa.');

            if ($producto->unidadMedida === null || ! $producto->unidadMedida->activo) {
                throw ValidationException::withMessages([
                    'detalles' => 'Cada producto debe tener una unidad de medida activa.',
                ]);
            }

            $cantidad = $this->cantidad($linea['cantidad']);

            if (! $cantidad->isGreaterThan('0')) {
                throw ValidationException::withMessages(['detalles' => 'Las cantidades de compra deben ser mayores que cero.']);
            }

            $precio = $this->costo($linea['precio_unitario']);
            // El costo unitario conserva diez decimales; cada importe comercial se redondea a centavos,
            // igual que en ventas. La recepción calcula por separado el costo exacto para inventario.
            $importe = $cantidad->multipliedBy($precio)->toScale(2, RoundingMode::HalfUp);
            $subtotal = $subtotal->plus($importe)->toScale(2, RoundingMode::HalfUp);

            if ($subtotal->isGreaterThan(self::MAX_SUBTOTAL)) {
                throw ValidationException::withMessages([
                    'detalles' => 'El subtotal excede la capacidad numérica permitida para una orden.',
                ]);
            }

            $detalle = new CompraDetalle([
                'producto_id' => $producto->getKey(),
                'codigo_producto' => $producto->codigo,
                'nombre_producto' => $producto->nombre,
                'simbolo_unidad' => $producto->unidadMedida->simbolo,
                'cantidad' => (string) $cantidad,
                'cantidad_recibida' => '0.000000',
                'precio_unitario' => (string) $precio,
                'subtotal' => (string) $importe,
            ]);
            $detalle->forceFill(['empresa_id' => $empresa->getKey()]);
            $orden->detalles()->save($detalle);
        }

        return $subtotal->toScale(2, RoundingMode::HalfUp);
    }

    private function registrarDetalleRecepcion(
        RecepcionCompra $recepcion,
        CompraDetalle $detalle,
        int $operacionId,
        BigDecimal $cantidad,
        BigDecimal $costo,
    ): void {
        $detalleRecepcion = new RecepcionCompraDetalle([
            'compra_detalle_id' => $detalle->getKey(),
            'operacion_inventario_id' => $operacionId,
            'cantidad' => (string) $cantidad,
            'costo_unitario' => (string) $costo,
            'costo_total' => (string) $cantidad->multipliedBy($costo)->toScale(10, RoundingMode::HalfUp),
        ]);
        $detalleRecepcion->forceFill(['empresa_id' => $recepcion->empresa_id]);
        $recepcion->detalles()->save($detalleRecepcion);
    }

    private function cargarOrden(Empresa $empresa, int $ordenId): OrdenCompra
    {
        return $empresa->ordenesCompra()
            ->with([
                'proveedor',
                'solicitante',
                'aprobador',
                'anulador',
                'detalles.producto',
                'recepciones.almacen',
                'recepciones.detalles.operacionInventario.movimientos',
            ])
            ->whereKey($ordenId)
            ->firstOrFail();
    }

    private function cantidad(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(6, RoundingMode::HalfUp);
    }

    private function costo(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(10, RoundingMode::HalfUp);
    }
}
