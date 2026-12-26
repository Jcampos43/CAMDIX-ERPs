<?php

namespace App\Services;

use App\Models\AjusteInventario;
use App\Models\Almacen;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\ExistenciaAlmacen;
use App\Models\InventarioLote;
use App\Models\MovimientoInventario;
use App\Models\OperacionInventario;
use App\Models\Producto;
use App\Models\RecepcionTrasladoInventario;
use App\Models\TrasladoInventario;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class InventarioService
{
    private const ESCALA_CANTIDAD = 6;

    private const ESCALA_COSTO = 10;

    public function __construct(
        private readonly TrazabilidadInventarioService $trazabilidad,
        private readonly ReservaInventarioService $reservas,
        private readonly ConteoTrazableInventarioService $conteosTrazables,
        private readonly PeriodoInventarioGuard $periodosInventario,
    ) {}

    /**
     * Registra el primer saldo de un producto en un almacÃ©n.
     *
     * @param  array{almacen_id: int, producto_id: int, cantidad: string, costo_unitario: string, referencia?: ?string, observacion?: ?string}  $datos
     */
    public function registrarSaldoInicial(Empresa $empresa, User $usuario, array $datos): OperacionInventario
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos): OperacionInventario {
            [$almacen, $producto] = $this->almacenYProductoActivos($empresaBloqueada, $datos['almacen_id'], $datos['producto_id']);
            $existencia = $this->obtenerOCrearExistencia($empresaBloqueada, $almacen, $producto);

            if (BigDecimal::of($existencia->cantidad)->isGreaterThan('0')
                || $empresaBloqueada->movimientosInventario()
                    ->where('almacen_id', $almacen->getKey())
                    ->where('producto_id', $producto->getKey())
                    ->exists()) {
                abort(409, 'El saldo inicial de este producto ya fue registrado en el almacÃ©n.');
            }

            $this->rechazarSiHayAjustePendiente($empresaBloqueada, $almacen, $producto);
            $operacion = $this->crearOperacion($empresaBloqueada, $usuario, 'saldo_inicial', $datos);
            $this->registrarEntradaEnSaldo(
                $empresaBloqueada,
                $operacion,
                $existencia,
                'saldo_inicial',
                $datos['cantidad'],
                $datos['costo_unitario'],
                $datos,
                $usuario,
            );

            return $operacion->load('movimientos');
        });
    }

    /**
     * @param  array{almacen_id: int, producto_id: int, cantidad: string, costo_unitario: string, referencia?: ?string, observacion?: ?string}  $datos
     */
    public function registrarEntrada(Empresa $empresa, User $usuario, array $datos): OperacionInventario
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos): OperacionInventario {
            [$almacen, $producto] = $this->almacenYProductoActivos($empresaBloqueada, $datos['almacen_id'], $datos['producto_id']);
            $existencia = $this->obtenerOCrearExistencia($empresaBloqueada, $almacen, $producto);
            $operacion = $this->crearOperacion($empresaBloqueada, $usuario, 'entrada', $datos);
            $this->registrarEntradaEnSaldo(
                $empresaBloqueada,
                $operacion,
                $existencia,
                'entrada',
                $datos['cantidad'],
                $datos['costo_unitario'],
                $datos,
                $usuario,
            );

            return $operacion->load('movimientos');
        });
    }

    /**
     * @param  array{almacen_id: int, producto_id: int, cantidad: string, referencia?: ?string, observacion?: ?string}  $datos
     */
    public function registrarSalida(Empresa $empresa, User $usuario, array $datos, ?array $pedido = null): OperacionInventario
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos, $pedido): OperacionInventario {
            [$almacen, $producto] = $this->almacenYProductoActivos($empresaBloqueada, $datos['almacen_id'], $datos['producto_id']);
            $existencia = $this->obtenerOCrearExistencia($empresaBloqueada, $almacen, $producto);
            $operacion = $this->crearOperacion($empresaBloqueada, $usuario, 'salida', $datos);
            $this->registrarSalidaDeSaldo(
                $empresaBloqueada,
                $operacion,
                $existencia,
                $datos['tipo_movimiento'] ?? 'salida',
                $datos['cantidad'],
                $datos,
                $usuario,
                $pedido,
            );

            return $operacion->load('movimientos');
        });
    }

    /**
     * Registra una baja autorizada sin borrar el kardex y conserva la identidad del lote/serie.
     *
     * @param  list<int>  $seriesIds
     */
    public function darBajaLote(
        Empresa $empresa,
        User $usuario,
        int $loteId,
        int $almacenId,
        string $cantidadTexto,
        string $motivo,
        string $claveIdempotencia,
        array $seriesIds,
    ): array {
        $cantidad = $this->cantidad($cantidadTexto);
        $seriesIds = array_values(array_unique(array_map('intval', $seriesIds)));
        sort($seriesIds);
        $hash = hash('sha256', json_encode([
            'lote_id' => $loteId,
            'almacen_id' => $almacenId,
            'cantidad' => (string) $cantidad,
            'motivo' => trim($motivo),
            'series' => $seriesIds,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use (
            $usuario,
            $loteId,
            $almacenId,
            $cantidad,
            $motivo,
            $claveIdempotencia,
            $seriesIds,
            $hash,
        ): array {
            $existente = DB::table('operaciones_inventario_idempotencias')
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('clave_idempotencia', $claveIdempotencia)
                ->lockForUpdate()
                ->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->hash_solicitud, $hash), 409, 'La clave de idempotencia ya se utilizó con otra baja.');

                return [
                    'operacion' => $empresaBloqueada->operacionesInventario()->with('movimientos')->whereKey($existente->operacion_inventario_id)->firstOrFail(),
                    'repetida' => true,
                ];
            }

            [$almacen, $producto] = $this->almacenYProductoActivos($empresaBloqueada, $almacenId, (int) DB::table('inventario_lotes')
                ->where('empresa_id', $empresaBloqueada->getKey())->where('id', $loteId)->value('producto_id'));
            abort_unless($producto->controla_lotes, 409, 'El producto no tiene control de lotes.');
            $lote = $empresaBloqueada->lotesInventario()->whereKey($loteId)->lockForUpdate()->firstOrFail();
            abort_unless((int) $lote->producto_id === (int) $producto->getKey(), 404);
            abort_if($lote->estado === InventarioLote::ESTADO_BAJA, 409, 'El lote ya fue dado de baja.');
            if (! $cantidad->isGreaterThan('0')) {
                throw ValidationException::withMessages(['cantidad' => 'La cantidad de baja debe ser mayor que cero.']);
            }

            $asignacionLote = [
                'lote_id' => $loteId,
                'cantidad' => (string) $cantidad,
                'permitir_lote_bloqueado' => true,
                'series' => [],
            ];
            $asignacionesSeries = [];
            if ($producto->controla_series) {
                if (! $cantidad->toScale(0, RoundingMode::Down)->isEqualTo($cantidad)
                    || count($seriesIds) !== $cantidad->toScale(0, RoundingMode::Down)->toInt()) {
                    throw ValidationException::withMessages(['series' => 'Indique una serie disponible por cada unidad dada de baja.']);
                }
                if ($producto->controla_lotes) {
                    $asignacionLote['series'] = array_map(fn (int $id): array => [
                        'serie_id' => $id,
                        'permitir_series_bloqueadas' => true,
                    ], $seriesIds);
                } else {
                    $asignacionesSeries = array_map(fn (int $id): array => [
                        'serie_id' => $id,
                        'permitir_series_bloqueadas' => true,
                    ], $seriesIds);
                }
            } elseif ($seriesIds !== []) {
                throw ValidationException::withMessages(['series' => 'El producto no controla números de serie.']);
            }

            $existencia = $this->obtenerOCrearExistencia($empresaBloqueada, $almacen, $producto);
            $datosOperacion = ['observacion' => trim($motivo)];
            $operacion = $this->crearOperacion($empresaBloqueada, $usuario, 'baja_lote', $datosOperacion);
            $movimiento = $this->registrarSalidaDeSaldo(
                $empresaBloqueada,
                $operacion,
                $existencia,
                'baja_lote_salida',
                (string) $cantidad,
                ['asignaciones_lotes' => [$asignacionLote], 'asignaciones_series' => $asignacionesSeries],
                $usuario,
            );
            DB::table('operaciones_inventario_idempotencias')->insert([
                'empresa_id' => $empresaBloqueada->getKey(),
                'operacion_inventario_id' => $operacion->getKey(),
                'clave_idempotencia' => $claveIdempotencia,
                'hash_solicitud' => $hash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->trazabilidad->registrarEventoBajaLote(
                $empresaBloqueada,
                $lote,
                $usuario,
                $movimiento,
                trim($motivo),
            );

            return ['operacion' => $operacion->load('movimientos'), 'repetida' => false];
        });
    }

    /** @param list<array{lote_id:int,cantidad:string}> $lotes @param list<int> $series */
    public function prepararAsignacionesDevolucion(
        Empresa $empresa,
        Producto $producto,
        MovimientoInventario $movimientoOrigen,
        string $cantidad,
        array $lotes,
        array $series,
        ?string $motivo,
        User $usuario,
        bool $devolucionCliente,
    ): array {
        return $this->trazabilidad->prepararAsignacionesDevolucion(
            $empresa,
            $producto,
            $movimientoOrigen,
            $cantidad,
            $lotes,
            $series,
            $motivo,
            $usuario,
            $devolucionCliente,
        );
    }

    /** @return array{asignaciones_lotes:list<array<string,mixed>>,asignaciones_series:list<array<string,mixed>>,series:list<array<string,mixed>>} */
    public function asignacionesParaReversion(MovimientoInventario $movimiento, bool $permitirLoteBloqueado = false): array
    {
        return $this->trazabilidad->asignacionesParaReversion($movimiento, $permitirLoteBloqueado);
    }

    /**
     * Repone existencias devueltas por un cliente al costo fotografiado en su despacho original.
     * Se permite usar productos y almacenes retirados lógicamente para conservar el historial.
     *
     * @param  array{almacen_id: int, producto_id: int, cantidad: string, costo_unitario: string, referencia?: ?string, observacion?: ?string}  $datos
     */
    public function registrarEntradaDevolucionVenta(Empresa $empresa, User $usuario, array $datos): OperacionInventario
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos): OperacionInventario {
            [$almacen, $producto] = $this->almacenYProductoHistoricos(
                $empresaBloqueada,
                (int) $datos['almacen_id'],
                (int) $datos['producto_id'],
            );
            $this->rechazarSiHayAjustePendiente($empresaBloqueada, $almacen, $producto);
            $existencia = $this->obtenerOCrearExistencia($empresaBloqueada, $almacen, $producto);
            $operacion = $this->crearOperacion($empresaBloqueada, $usuario, 'devolucion_venta', $datos);
            $this->registrarEntradaEnSaldo(
                $empresaBloqueada,
                $operacion,
                $existencia,
                'devolucion_venta_entrada',
                $datos['cantidad'],
                $datos['costo_unitario'],
                $datos,
                $usuario,
                true,
                true,
            );

            return $operacion->load('movimientos');
        });
    }

    /**
     * Retira del inventario bienes devueltos al proveedor al promedio móvil vigente.
     * Se permite usar productos y almacenes retirados lógicamente para conservar el historial.
     *
     * @param  array{almacen_id: int, producto_id: int, cantidad: string, referencia?: ?string, observacion?: ?string}  $datos
     */
    public function registrarSalidaDevolucionCompra(Empresa $empresa, User $usuario, array $datos): OperacionInventario
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos): OperacionInventario {
            [$almacen, $producto] = $this->almacenYProductoHistoricos(
                $empresaBloqueada,
                (int) $datos['almacen_id'],
                (int) $datos['producto_id'],
            );
            $this->rechazarSiHayAjustePendiente($empresaBloqueada, $almacen, $producto);
            $existencia = $this->obtenerOCrearExistencia($empresaBloqueada, $almacen, $producto);
            $operacion = $this->crearOperacion($empresaBloqueada, $usuario, 'devolucion_compra', $datos);
            $this->registrarSalidaDeSaldo(
                $empresaBloqueada,
                $operacion,
                $existencia,
                'devolucion_compra_salida',
                $datos['cantidad'],
                $datos,
                $usuario,
            );

            return $operacion->load('movimientos');
        });
    }

    /**
     * Repone las existencias retiradas por una devolución de compra al costo real del movimiento original.
     * La operación de reversión se añade al kardex; nunca se edita la devolución ni el movimiento original.
     *
     * @param  array{almacen_id: int, producto_id: int, cantidad: string, costo_unitario: string, referencia?: ?string, observacion?: ?string}  $datos
     */
    public function registrarEntradaReversionDevolucionCompra(Empresa $empresa, User $usuario, array $datos): OperacionInventario
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos): OperacionInventario {
            [$almacen, $producto] = $this->almacenYProductoHistoricos(
                $empresaBloqueada,
                (int) $datos['almacen_id'],
                (int) $datos['producto_id'],
            );
            $this->rechazarSiHayAjustePendiente($empresaBloqueada, $almacen, $producto);
            $existencia = $this->obtenerOCrearExistencia($empresaBloqueada, $almacen, $producto);
            $operacion = $this->crearOperacion($empresaBloqueada, $usuario, 'reversion_devolucion_compra', $datos);
            $this->registrarEntradaEnSaldo(
                $empresaBloqueada,
                $operacion,
                $existencia,
                'reversion_devolucion_compra_entrada',
                $datos['cantidad'],
                $datos['costo_unitario'],
                $datos,
                $usuario,
                true,
            );

            return $operacion->load('movimientos');
        });
    }

    /**
     * Retira de existencias el producto repuesto por una devolución de venta al promedio móvil vigente.
     * Si el saldo ya fue consumido, la validación de stock negativo rechaza la reversión y causa rollback.
     *
     * @param  array{almacen_id: int, producto_id: int, cantidad: string, referencia?: ?string, observacion?: ?string}  $datos
     */
    public function registrarSalidaReversionDevolucionVenta(Empresa $empresa, User $usuario, array $datos): OperacionInventario
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos): OperacionInventario {
            [$almacen, $producto] = $this->almacenYProductoHistoricos(
                $empresaBloqueada,
                (int) $datos['almacen_id'],
                (int) $datos['producto_id'],
            );
            $this->rechazarSiHayAjustePendiente($empresaBloqueada, $almacen, $producto);
            $existencia = $this->obtenerOCrearExistencia($empresaBloqueada, $almacen, $producto);
            $operacion = $this->crearOperacion($empresaBloqueada, $usuario, 'reversion_devolucion_venta', $datos);
            $this->registrarSalidaDeSaldo(
                $empresaBloqueada,
                $operacion,
                $existencia,
                'reversion_devolucion_venta_salida',
                $datos['cantidad'],
                $datos,
                $usuario,
            );

            return $operacion->load('movimientos');
        });
    }

    /**
     * Registra ambos lados del traslado dentro de una Ãºnica operaciÃ³n/transacciÃ³n.
     *
     * @param  array{almacen_origen_id: int, almacen_destino_id: int, producto_id: int, cantidad: string, clave_idempotencia: string, referencia?: ?string, observacion?: ?string}  $datos
     * @return array{operacion: OperacionInventario, repetida: bool}
     */
    public function transferir(Empresa $empresa, User $usuario, array $datos): array
    {
        if ((int) $datos['almacen_origen_id'] === (int) $datos['almacen_destino_id']) {
            throw ValidationException::withMessages([
                'almacen_destino_id' => 'El almacÃ©n de destino debe ser distinto al almacÃ©n de origen.',
            ]);
        }

        $claveIdempotencia = trim($datos['clave_idempotencia']);
        $cantidad = $this->cantidad($datos['cantidad']);
        $hash = hash('sha256', json_encode([
            'tipo' => 'transferencia',
            'almacen_origen_id' => (int) $datos['almacen_origen_id'],
            'almacen_destino_id' => (int) $datos['almacen_destino_id'],
            'producto_id' => (int) $datos['producto_id'],
            'cantidad' => (string) $cantidad,
            'referencia' => isset($datos['referencia']) ? trim((string) $datos['referencia']) : null,
            'observacion' => isset($datos['observacion']) ? trim((string) $datos['observacion']) : null,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos, $claveIdempotencia, $cantidad, $hash): array {
            $existente = DB::table('operaciones_inventario_idempotencias')
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('clave_idempotencia', $claveIdempotencia)
                ->lockForUpdate()
                ->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->hash_solicitud, $hash), 409, 'La clave de idempotencia ya se utilizó con otro traslado.');

                return [
                    'operacion' => $empresaBloqueada->operacionesInventario()->with('movimientos')->whereKey($existente->operacion_inventario_id)->firstOrFail(),
                    'repetida' => true,
                ];
            }

            $almacenes = collect([$datos['almacen_origen_id'], $datos['almacen_destino_id']])
                ->map(fn (int $id): int => (int) $id)
                ->sort()
                ->mapWithKeys(function (int $id) use ($empresaBloqueada): array {
                    $almacen = $empresaBloqueada->almacenes()
                        ->whereKey($id)
                        ->where('activo', true)
                        ->lockForUpdate()
                        ->firstOrFail();

                    return [$id => $almacen];
                });
            $origen = $almacenes->get((int) $datos['almacen_origen_id']);
            $destino = $almacenes->get((int) $datos['almacen_destino_id']);
            $producto = $this->productoActivo($empresaBloqueada, (int) $datos['producto_id']);
            $existenciaOrigen = $this->obtenerOCrearExistencia($empresaBloqueada, $origen, $producto);
            $existenciaDestino = $this->obtenerOCrearExistencia($empresaBloqueada, $destino, $producto);
            $operacion = $this->crearOperacion($empresaBloqueada, $usuario, 'transferencia', $datos);
            $costo = BigDecimal::of($existenciaOrigen->costo_promedio)->toScale(self::ESCALA_COSTO, RoundingMode::HalfUp);

            $movimientoSalida = $this->registrarSalidaDeSaldo(
                $empresaBloqueada,
                $operacion,
                $existenciaOrigen,
                'transferencia_salida',
                (string) $cantidad,
                [],
                $usuario,
            );
            $asignaciones = $this->trazabilidad->asignacionesDe($movimientoSalida);
            $datosEntrada = [
                'asignaciones_lotes' => array_map(fn (array $fila): array => [
                    'lote_id' => $fila['lote_id'],
                    'cantidad' => $fila['cantidad'],
                    'movimiento_origen_id' => $movimientoSalida->getKey(),
                    'series' => array_map(fn (array $serie): array => [
                        'serie_id' => $serie['serie_id'],
                        'movimiento_origen_id' => $movimientoSalida->getKey(),
                    ], array_values(array_filter($asignaciones['series'], fn (array $serie): bool => $serie['lote_id'] === $fila['lote_id']))),
                ], $asignaciones['lotes']),
                'series' => array_map(fn (array $serie): array => [
                    'serie_id' => $serie['serie_id'],
                    'movimiento_origen_id' => $movimientoSalida->getKey(),
                ], array_values(array_filter($asignaciones['series'], fn (array $serie): bool => $serie['lote_id'] === null))),
            ];
            $this->registrarEntradaEnSaldo(
                $empresaBloqueada,
                $operacion,
                $existenciaDestino,
                'transferencia_entrada',
                (string) $cantidad,
                (string) $costo,
                $datosEntrada,
                $usuario,
                true,
            );

            DB::table('operaciones_inventario_idempotencias')->insert([
                'empresa_id' => $empresaBloqueada->getKey(),
                'operacion_inventario_id' => $operacion->getKey(),
                'clave_idempotencia' => $claveIdempotencia,
                'hash_solicitud' => $hash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['operacion' => $operacion->load('movimientos'), 'repetida' => false];
        });
    }

    /**
     * Envía existencias a tránsito sin acreditarlas todavía en el almacén destino.
     * El kardex de salida queda inmutable y las recepciones posteriores se registran
     * como movimientos de entrada independientes con la misma trazabilidad física.
     *
     * @param  array{almacen_origen_id:int,almacen_destino_id:int,producto_id:int,cantidad:string,clave_idempotencia:string,referencia?:?string,observacion?:?string}  $datos
     * @return array{traslado:TrasladoInventario,repetida:bool}
     */
    public function transferirEnTransito(Empresa $empresa, User $usuario, array $datos): array
    {
        if ((int) $datos['almacen_origen_id'] === (int) $datos['almacen_destino_id']) {
            throw ValidationException::withMessages([
                'almacen_destino_id' => 'El almacén de destino debe ser distinto al almacén de origen.',
            ]);
        }

        $claveIdempotencia = trim($datos['clave_idempotencia']);
        $cantidad = $this->cantidad($datos['cantidad']);
        $hash = hash('sha256', json_encode([
            'tipo' => 'transferencia_en_transito',
            'almacen_origen_id' => (int) $datos['almacen_origen_id'],
            'almacen_destino_id' => (int) $datos['almacen_destino_id'],
            'producto_id' => (int) $datos['producto_id'],
            'cantidad' => (string) $cantidad,
            'referencia' => isset($datos['referencia']) ? trim((string) $datos['referencia']) : null,
            'observacion' => isset($datos['observacion']) ? trim((string) $datos['observacion']) : null,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos, $claveIdempotencia, $cantidad, $hash): array {
            $existente = DB::table('operaciones_inventario_idempotencias')
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('clave_idempotencia', $claveIdempotencia)
                ->lockForUpdate()
                ->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->hash_solicitud, $hash), 409, 'La clave de idempotencia ya se utilizó con otra operación.');
                $traslado = $empresaBloqueada->trasladosInventario()
                    ->where('operacion_salida_id', $existente->operacion_inventario_id)
                    ->firstOrFail();

                return ['traslado' => $this->cargarTraslado($traslado), 'repetida' => true];
            }

            $almacenes = collect([$datos['almacen_origen_id'], $datos['almacen_destino_id']])
                ->map(fn (int $id): int => (int) $id)
                ->sort()
                ->mapWithKeys(function (int $id) use ($empresaBloqueada): array {
                    $almacen = $empresaBloqueada->almacenes()
                        ->whereKey($id)
                        ->where('activo', true)
                        ->lockForUpdate()
                        ->firstOrFail();

                    return [$id => $almacen];
                });
            $origen = $almacenes->get((int) $datos['almacen_origen_id']);
            $destino = $almacenes->get((int) $datos['almacen_destino_id']);
            $producto = $this->productoActivo($empresaBloqueada, (int) $datos['producto_id']);
            $existenciaOrigen = $this->obtenerOCrearExistencia($empresaBloqueada, $origen, $producto);
            $this->rechazarSiHayAjustePendiente($empresaBloqueada, $origen, $producto);

            $operacion = $this->crearOperacion($empresaBloqueada, $usuario, 'transferencia_en_transito', $datos);
            $movimientoSalida = $this->registrarSalidaDeSaldo(
                $empresaBloqueada,
                $operacion,
                $existenciaOrigen,
                'transferencia_en_transito_salida',
                (string) $cantidad,
                [],
                $usuario,
            );

            $traslado = new TrasladoInventario;
            $traslado->forceFill([
                'empresa_id' => $empresaBloqueada->getKey(),
                'operacion_salida_id' => $operacion->getKey(),
                'movimiento_salida_id' => $movimientoSalida->getKey(),
                'almacen_origen_id' => $origen->getKey(),
                'almacen_destino_id' => $destino->getKey(),
                'producto_id' => $producto->getKey(),
                'usuario_id' => $usuario->getKey(),
                'cantidad_enviada' => (string) $cantidad,
                'cantidad_recibida' => '0.000000',
                'estado' => TrasladoInventario::ESTADO_EN_TRANSITO,
                'referencia' => $datos['referencia'] ?? null,
                'observacion' => $datos['observacion'] ?? null,
            ])->save();

            DB::table('operaciones_inventario_idempotencias')->insert([
                'empresa_id' => $empresaBloqueada->getKey(),
                'operacion_inventario_id' => $operacion->getKey(),
                'clave_idempotencia' => $claveIdempotencia,
                'hash_solicitud' => $hash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['traslado' => $this->cargarTraslado($traslado), 'repetida' => false];
        });
    }

    /**
     * Registra una recepción parcial o total. La empresa y el traslado se bloquean
     * antes de revisar el saldo pendiente; la asignación física procede solo del
     * movimiento de salida original y nunca vuelve a seleccionar FEFO/FIFO.
     *
     * @return array{traslado:TrasladoInventario,recepcion:RecepcionTrasladoInventario,repetida:bool}
     */
    public function recibirTrasladoEnTransito(
        Empresa $empresa,
        User $usuario,
        int $trasladoId,
        string $cantidadTexto,
        string $claveIdempotencia,
    ): array {
        $cantidad = $this->cantidad($cantidadTexto);
        $claveIdempotencia = trim($claveIdempotencia);
        $hash = hash('sha256', json_encode([
            'tipo' => 'recepcion_transferencia_en_transito',
            'traslado_id' => $trasladoId,
            'cantidad' => (string) $cantidad,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use (
            $usuario,
            $trasladoId,
            $cantidad,
            $claveIdempotencia,
            $hash,
        ): array {
            $existente = DB::table('operaciones_inventario_idempotencias')
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('clave_idempotencia', $claveIdempotencia)
                ->lockForUpdate()
                ->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->hash_solicitud, $hash), 409, 'La clave de idempotencia ya se utilizó con otra operación.');
                $recepcion = $empresaBloqueada->recepcionesTrasladoInventario()
                    ->where('operacion_id', $existente->operacion_inventario_id)
                    ->where('traslado_id', $trasladoId)
                    ->firstOrFail();

                return [
                    'traslado' => $this->cargarTraslado($recepcion->traslado),
                    'recepcion' => $recepcion->load('movimiento'),
                    'repetida' => true,
                ];
            }

            $traslado = $empresaBloqueada->trasladosInventario()->whereKey($trasladoId)->lockForUpdate()->firstOrFail();
            abort_unless($cantidad->isGreaterThan('0'), 422, 'La cantidad recibida debe ser mayor que cero.');
            $pendiente = $this->cantidad((string) $traslado->cantidad_enviada)
                ->minus($this->cantidad((string) $traslado->cantidad_recibida))
                ->toScale(self::ESCALA_CANTIDAD, RoundingMode::HalfUp);
            abort_if($cantidad->isGreaterThan($pendiente), 409, 'La recepción supera la cantidad que continúa en tránsito.');

            $destino = $empresaBloqueada->almacenes()->whereKey($traslado->almacen_destino_id)->lockForUpdate()->firstOrFail();
            $producto = $empresaBloqueada->productos()->withTrashed()->whereKey($traslado->producto_id)->lockForUpdate()->firstOrFail();
            abort_unless($producto->tipo === 'producto' && $producto->controla_existencias, 409, 'El producto ya no está configurado para control de existencias.');
            $this->rechazarSiHayAjustePendiente($empresaBloqueada, $destino, $producto);

            $movimientoSalida = $empresaBloqueada->movimientosInventario()
                ->whereKey($traslado->movimiento_salida_id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                $movimientoSalida->tipo === 'transferencia_en_transito_salida'
                    && (int) $movimientoSalida->almacen_id === (int) $traslado->almacen_origen_id
                    && (int) $movimientoSalida->producto_id === (int) $traslado->producto_id
                    && $this->cantidad((string) $movimientoSalida->cantidad)->isEqualTo($this->cantidad((string) $traslado->cantidad_enviada)),
                409,
                'El movimiento de salida no coincide con el traslado registrado.'
            );
            $asignaciones = $this->asignacionesPendientesDeRecepcion($empresaBloqueada, $traslado, $producto, $cantidad);
            $existenciaDestino = $this->obtenerOCrearExistencia($empresaBloqueada, $destino, $producto);
            $datosOperacion = [
                'referencia' => $traslado->referencia,
                'observacion' => $traslado->observacion,
            ];
            $operacion = $this->crearOperacion($empresaBloqueada, $usuario, 'recepcion_traslado_en_transito', $datosOperacion);
            $movimientoEntrada = $this->registrarEntradaEnSaldo(
                $empresaBloqueada,
                $operacion,
                $existenciaDestino,
                'transferencia_en_transito_entrada',
                (string) $cantidad,
                (string) $movimientoSalida->costo_unitario,
                $asignaciones,
                $usuario,
                true,
                false,
                true,
            );

            $recepcion = new RecepcionTrasladoInventario;
            $recepcion->forceFill([
                'empresa_id' => $empresaBloqueada->getKey(),
                'traslado_id' => $traslado->getKey(),
                'operacion_id' => $operacion->getKey(),
                'movimiento_id' => $movimientoEntrada->getKey(),
                'usuario_id' => $usuario->getKey(),
                'cantidad' => (string) $cantidad,
            ])->save();

            $cantidadRecibida = $this->cantidad((string) $traslado->cantidad_recibida)
                ->plus($cantidad)
                ->toScale(self::ESCALA_CANTIDAD, RoundingMode::HalfUp);
            $traslado->forceFill([
                'cantidad_recibida' => (string) $cantidadRecibida,
                'estado' => $cantidadRecibida->isEqualTo($this->cantidad((string) $traslado->cantidad_enviada))
                    ? TrasladoInventario::ESTADO_RECIBIDO
                    : TrasladoInventario::ESTADO_RECIBIDO_PARCIAL,
            ])->save();

            DB::table('operaciones_inventario_idempotencias')->insert([
                'empresa_id' => $empresaBloqueada->getKey(),
                'operacion_inventario_id' => $operacion->getKey(),
                'clave_idempotencia' => $claveIdempotencia,
                'hash_solicitud' => $hash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'traslado' => $this->cargarTraslado($traslado),
                'recepcion' => $recepcion->load('movimiento'),
                'repetida' => false,
            ];
        });
    }

    /**
     * Guarda una solicitud de conteo sin cambiar el saldo hasta su aprobaciÃ³n.
     *
     * @param  array{almacen_id: int, producto_id: int, cantidad_contada: string, observacion?: ?string}  $datos
     */
    public function solicitarAjuste(Empresa $empresa, User $usuario, array $datos): AjusteInventario
    {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $datos): AjusteInventario {
            [$almacen, $producto] = $this->almacenYProductoActivos($empresaBloqueada, $datos['almacen_id'], $datos['producto_id']);
            $existencia = $this->obtenerOCrearExistencia($empresaBloqueada, $almacen, $producto);
            $this->trazabilidad->validarSaldoFisico($empresaBloqueada, $producto, $almacen, (string) $existencia->cantidad);

            $pendiente = $empresaBloqueada->ajustesInventario()
                ->where('almacen_id', $almacen->getKey())
                ->where('producto_id', $producto->getKey())
                ->where('estado', AjusteInventario::ESTADO_PENDIENTE)
                ->exists();

            if ($pendiente) {
                abort(409, 'Ya existe un conteo pendiente para este producto y almacÃ©n.');
            }

            $cantidadContada = $this->cantidad($datos['cantidad_contada']);
            $cantidadSistema = $this->cantidad((string) $existencia->cantidad);

            $ajuste = $empresaBloqueada->ajustesInventario()->create([
                'almacen_id' => $almacen->getKey(),
                'producto_id' => $producto->getKey(),
                'solicitado_por' => $usuario->getKey(),
                'cantidad_sistema' => (string) $cantidadSistema,
                'cantidad_contada' => (string) $cantidadContada,
                'costo_unitario' => null,
                'estado' => AjusteInventario::ESTADO_PENDIENTE,
                'observacion' => $datos['observacion'] ?? null,
            ]);

            if ($producto->controla_lotes || $producto->controla_series) {
                $this->conteosTrazables->capturar($empresaBloqueada, $producto, $almacen, $ajuste, $datos);
            }

            return $ajuste->load(['lotesContados', 'seriesContadas']);
        });
    }

    public function aprobarAjuste(Empresa $empresa, User $usuario, int $ajusteId, ?string $costoUnitario): AjusteInventario
    {
        return $this->resolverAjuste($empresa, $usuario, $ajusteId, true, null, $costoUnitario);
    }

    public function rechazarAjuste(Empresa $empresa, User $usuario, int $ajusteId, string $motivo): AjusteInventario
    {
        return $this->resolverAjuste($empresa, $usuario, $ajusteId, false, $motivo, null);
    }

    /**
     * Todas las escrituras de inventario bloquean primero la empresa. Este orden comÃºn
     * serializa las operaciones de una empresa y evita carreras al crear un saldo que aÃºn
     * no existe. El costo es menor paralelismo entre productos; puede optimizarse luego
     * conservando un orden de bloqueo Ãºnico y la misma integridad transaccional.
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

            abort_unless($empresaBloqueada->activo, 409, 'La empresa activa no admite movimientos de inventario.');

            $membresia = EmpresaUsuario::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('user_id', $usuario->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($membresia?->activo, 403, 'Se requiere una membresÃ­a activa en la empresa.');

            return $operacion($empresaBloqueada);
        });
    }

    private function cargarTraslado(TrasladoInventario $traslado): TrasladoInventario
    {
        return $traslado->load([
            'usuario:id,name',
            'almacenOrigen:id,codigo,nombre',
            'almacenDestino:id,codigo,nombre',
            'producto:id,codigo,nombre',
            'movimientoSalida.asignacionesLotes.lote:id,codigo_lote,fecha_vencimiento',
            'movimientoSalida.asignacionesSeries.serie:id,numero_serie,lote_id',
            'recepciones.usuario:id,name',
            'recepciones.movimiento.almacen:id,codigo,nombre',
            'recepciones.movimiento.asignacionesLotes.lote:id,codigo_lote,fecha_vencimiento',
            'recepciones.movimiento.asignacionesSeries.serie:id,numero_serie,lote_id',
        ]);
    }

    /**
     * Divide una recepción únicamente entre las identidades de la salida original,
     * descontando lo ya recibido según los movimientos de entrada vinculados.
     *
     * @return array{asignaciones_lotes:list<array<string,mixed>>,asignaciones_series:list<array<string,mixed>>}
     */
    private function asignacionesPendientesDeRecepcion(
        Empresa $empresa,
        TrasladoInventario $traslado,
        Producto $producto,
        BigDecimal $cantidad,
    ): array {
        $movimientoOrigenId = (int) $traslado->movimiento_salida_id;
        $asignacionesLotes = [];
        $asignacionesSeries = [];
        $pendiente = $cantidad;
        $seriesSalida = DB::table('movimiento_inventario_series as mis')
            ->join('inventario_series as s', function ($join): void {
                $join->on('s.empresa_id', '=', 'mis.empresa_id')
                    ->on('s.id', '=', 'mis.serie_id')
                    ->on('s.producto_id', '=', 'mis.producto_id');
            })
            ->where('mis.empresa_id', $empresa->getKey())
            ->where('mis.movimiento_id', $movimientoOrigenId)
            ->where('mis.sentido', 'salida')
            ->orderBy('mis.id')
            ->select(['mis.serie_id', 's.lote_id'])
            ->get();
        $seriesRecibidas = DB::table('movimiento_inventario_series')
            ->where('empresa_id', $empresa->getKey())
            ->where('movimiento_origen_id', $movimientoOrigenId)
            ->where('sentido', 'entrada')
            ->pluck('serie_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($producto->controla_lotes) {
            $lotesSalida = DB::table('movimiento_inventario_lotes')
                ->where('empresa_id', $empresa->getKey())
                ->where('movimiento_id', $movimientoOrigenId)
                ->where('sentido', 'salida')
                ->orderBy('id')
                ->get();
            $lotesRecibidos = DB::table('movimiento_inventario_lotes')
                ->where('empresa_id', $empresa->getKey())
                ->where('movimiento_origen_id', $movimientoOrigenId)
                ->where('sentido', 'entrada')
                ->get()
                ->groupBy('lote_id');

            foreach ($lotesSalida as $loteSalida) {
                if (! $pendiente->isGreaterThan('0')) {
                    break;
                }

                $recibidoDeLote = ($lotesRecibidos->get($loteSalida->lote_id) ?? collect())
                    ->reduce(fn (BigDecimal $total, object $fila): BigDecimal => $total->plus((string) $fila->cantidad), BigDecimal::zero()->toScale(self::ESCALA_CANTIDAD));
                $disponibleDelLote = $this->cantidad((string) $loteSalida->cantidad)
                    ->minus($recibidoDeLote)
                    ->toScale(self::ESCALA_CANTIDAD, RoundingMode::HalfUp);
                if (! $disponibleDelLote->isGreaterThan('0')) {
                    continue;
                }

                $tomar = $disponibleDelLote->isLessThan($pendiente) ? $disponibleDelLote : $pendiente;
                $filaLote = [
                    'lote_id' => (int) $loteSalida->lote_id,
                    'cantidad' => (string) $tomar,
                    'movimiento_origen_id' => $movimientoOrigenId,
                    'series' => [],
                ];

                if ($producto->controla_series) {
                    $this->exigirCantidadEntera($tomar);
                    $cantidadSeries = (int) $tomar->toScale(0, RoundingMode::Down)->toInt();
                    $seriesPendientes = $seriesSalida
                        ->where('lote_id', $loteSalida->lote_id)
                        ->reject(fn (object $serie): bool => in_array((int) $serie->serie_id, $seriesRecibidas, true))
                        ->take($cantidadSeries)
                        ->values();
                    abort_unless($seriesPendientes->count() === $cantidadSeries, 409, 'Las series pendientes no coinciden con la cantidad de lotes en tránsito.');
                    foreach ($seriesPendientes as $serie) {
                        $filaLote['series'][] = [
                            'serie_id' => (int) $serie->serie_id,
                            'movimiento_origen_id' => $movimientoOrigenId,
                        ];
                        $seriesRecibidas[] = (int) $serie->serie_id;
                    }
                }

                $asignacionesLotes[] = $filaLote;
                $pendiente = $pendiente->minus($tomar)->toScale(self::ESCALA_CANTIDAD, RoundingMode::HalfUp);
            }
        } elseif ($producto->controla_series) {
            $this->exigirCantidadEntera($cantidad);
            $cantidadSeries = (int) $cantidad->toScale(0, RoundingMode::Down)->toInt();
            $seriesPendientes = $seriesSalida
                ->reject(fn (object $serie): bool => in_array((int) $serie->serie_id, $seriesRecibidas, true))
                ->take($cantidadSeries)
                ->values();
            abort_unless($seriesPendientes->count() === $cantidadSeries, 409, 'Las series pendientes no coinciden con la cantidad en tránsito.');
            $asignacionesSeries = $seriesPendientes->map(fn (object $serie): array => [
                'serie_id' => (int) $serie->serie_id,
                'movimiento_origen_id' => $movimientoOrigenId,
            ])->all();
            $pendiente = BigDecimal::zero()->toScale(self::ESCALA_CANTIDAD);
        } else {
            $pendiente = BigDecimal::zero()->toScale(self::ESCALA_CANTIDAD);
        }

        abort_unless(! $pendiente->isGreaterThan('0'), 409, 'La cantidad recibida supera las identidades disponibles en la salida original.');

        return ['asignaciones_lotes' => $asignacionesLotes, 'asignaciones_series' => $asignacionesSeries];
    }

    private function exigirCantidadEntera(BigDecimal $cantidad): void
    {
        if (! $cantidad->toScale(0, RoundingMode::Down)->isEqualTo($cantidad)) {
            throw ValidationException::withMessages(['cantidad' => 'Los productos con series se reciben en cantidades enteras.']);
        }
    }

    private function resolverAjuste(
        Empresa $empresa,
        User $usuario,
        int $ajusteId,
        bool $aprobar,
        ?string $motivo,
        ?string $costoUnitario,
    ): AjusteInventario {
        return $this->transaccionDeEmpresa($empresa, $usuario, function (Empresa $empresaBloqueada) use ($usuario, $ajusteId, $aprobar, $motivo, $costoUnitario): AjusteInventario {
            $ajuste = $empresaBloqueada->ajustesInventario()->whereKey($ajusteId)->lockForUpdate()->firstOrFail();

            if ($ajuste->estado !== AjusteInventario::ESTADO_PENDIENTE) {
                abort(409, 'El conteo ya fue resuelto.');
            }

            if ((int) $ajuste->solicitado_por === (int) $usuario->getKey()) {
                abort(403, 'La persona que registrÃ³ el conteo no puede resolver su propio ajuste.');
            }

            if (! $aprobar) {
                $ajuste->forceFill([
                    'estado' => AjusteInventario::ESTADO_RECHAZADO,
                    'rechazado_por' => $usuario->getKey(),
                    'motivo_rechazo' => $motivo,
                    'rechazado_at' => now(),
                ])->save();

                return $ajuste->load(['almacen', 'producto', 'solicitante', 'rechazador']);
            }

            $almacen = $empresaBloqueada->almacenes()
                ->whereKey($ajuste->almacen_id)
                ->where('activo', true)
                ->lockForUpdate()
                ->firstOrFail();
            $producto = $this->productoActivo($empresaBloqueada, (int) $ajuste->producto_id);
            $existencia = $this->obtenerOCrearExistencia($empresaBloqueada, $almacen, $producto);
            $sistemaAlContar = $this->cantidad((string) $ajuste->cantidad_sistema);
            $cantidadActual = $this->cantidad((string) $existencia->cantidad);

            if (! $sistemaAlContar->isEqualTo($cantidadActual)) {
                abort(409, 'El saldo cambiÃ³ desde el conteo; registre un nuevo conteo antes de ajustar.');
            }

            $cantidadContada = $this->cantidad((string) $ajuste->cantidad_contada);
            $diferencia = $cantidadContada->minus($cantidadActual)->toScale(self::ESCALA_CANTIDAD, RoundingMode::HalfUp);

            if ($producto->controla_lotes || $producto->controla_series) {
                $plan = $this->conteosTrazables->verificarYPreparar($empresaBloqueada, $producto, $almacen, $ajuste);
                $reservado = $this->reservas->sumarReservas((int) $empresaBloqueada->getKey(), (int) $almacen->getKey(), (int) $producto->getKey());
                if ($cantidadContada->minus($reservado)->isLessThan('0')) {
                    abort(409, 'El conteo físico dejaría saldo disponible negativo porque existen reservas activas. Libere o concilie las reservas antes de aprobar.');
                }

                $entrada = $this->cantidad($plan['entrada']);
                $salida = $this->cantidad($plan['salida']);
                $costoVigente = $this->costo((string) $existencia->costo_promedio);
                $costoEntrada = $costoVigente;
                $operacion = null;
                if ($costoVigente->isZero() && $diferencia->isGreaterThan('0')) {
                    if ($costoUnitario === null) {
                        throw ValidationException::withMessages([
                            'costo_unitario' => 'El aprobador debe indicar el costo para existencias que no tienen costo vigente.',
                        ]);
                    }
                    $costoEntrada = $this->costo($costoUnitario);
                } elseif ($costoUnitario !== null && ! $this->costo($costoUnitario)->isEqualTo($costoVigente)) {
                    throw ValidationException::withMessages([
                        'costo_unitario' => 'El ajuste debe conservar el costo promedio vigente del almacén.',
                    ]);
                }

                if ($entrada->isGreaterThan('0') || $salida->isGreaterThan('0')) {
                    $operacion = $this->crearOperacion($empresaBloqueada, $usuario, 'ajuste', [
                        'observacion' => $ajuste->observacion,
                    ]);

                    if ($costoVigente->isZero() && $salida->isGreaterThan('0')) {
                        $reemplazo = $entrada->isLessThan($salida) ? $entrada : $salida;
                        if ($reemplazo->isGreaterThan('0')) {
                            [$datosReemplazo, $datosNuevos] = $this->conteosTrazables->dividirEntrada($producto, $plan['datos_entrada'], (string) $reemplazo);
                            $this->registrarEntradaEnSaldo($empresaBloqueada, $operacion, $existencia, 'ajuste_entrada', (string) $reemplazo, '0', $datosReemplazo, $usuario, true);
                            $plan['datos_entrada'] = $datosNuevos;
                        }
                    }

                    if ($entrada->isGreaterThan('0')) {
                        $cantidadEntradaRestante = $costoVigente->isZero() && $salida->isGreaterThan('0')
                            ? $entrada->minus($entrada->isLessThan($salida) ? $entrada : $salida)
                            : $entrada;
                        if ($cantidadEntradaRestante->isGreaterThan('0')) {
                            $this->registrarEntradaEnSaldo(
                                $empresaBloqueada,
                                $operacion,
                                $existencia,
                                'ajuste_entrada',
                                (string) $cantidadEntradaRestante,
                                (string) $costoEntrada,
                                $plan['datos_entrada'],
                                $usuario,
                                true,
                            );
                        }
                    }

                    if ($salida->isGreaterThan('0')) {
                        $this->registrarSalidaDeSaldo(
                            $empresaBloqueada,
                            $operacion,
                            $existencia,
                            'ajuste_salida',
                            (string) $salida,
                            $plan['datos_salida'],
                            $usuario,
                            null,
                            true,
                        );
                    }
                }

                $ajuste->forceFill([
                    'estado' => AjusteInventario::ESTADO_APROBADO,
                    'aprobado_por' => $usuario->getKey(),
                    'costo_unitario' => ! $diferencia->isZero() ? (string) $costoEntrada : null,
                    'operacion_id' => $operacion?->getKey(),
                    'aprobado_at' => now(),
                ])->save();

                return $ajuste->load(['almacen', 'producto', 'solicitante', 'aprobador', 'lotesContados', 'seriesContadas', 'operacion.movimientos']);
            }

            $operacion = null;
            if (! $diferencia->isZero()) {
                $entrada = $diferencia->isGreaterThan('0');
                $cantidadMovimiento = $diferencia->abs()->toScale(self::ESCALA_CANTIDAD, RoundingMode::HalfUp);
                $costoVigente = $this->costo((string) $existencia->costo_promedio);
                $costo = $costoVigente;

                if ($entrada && $costoVigente->isZero()) {
                    if ($costoUnitario === null) {
                        throw ValidationException::withMessages([
                            'costo_unitario' => 'El aprobador debe indicar el costo para existencias que no tienen costo vigente.',
                        ]);
                    }

                    $costo = $this->costo($costoUnitario);
                } elseif ($costoUnitario !== null && ! $this->costo($costoUnitario)->isEqualTo($costoVigente)) {
                    throw ValidationException::withMessages([
                        'costo_unitario' => 'El ajuste debe conservar el costo promedio vigente del almacén.',
                    ]);
                }

                $operacion = $this->crearOperacion($empresaBloqueada, $usuario, 'ajuste', [
                    'observacion' => $ajuste->observacion,
                ]);

                if ($entrada) {
                    $this->registrarEntradaEnSaldo(
                        $empresaBloqueada,
                        $operacion,
                        $existencia,
                        'ajuste_entrada',
                        (string) $cantidadMovimiento,
                        (string) $costo,
                        [],
                        $usuario,
                    );
                } else {
                    $this->registrarSalidaDeSaldo(
                        $empresaBloqueada,
                        $operacion,
                        $existencia,
                        'ajuste_salida',
                        (string) $cantidadMovimiento,
                        [],
                        $usuario,
                    );
                }
            }

            $ajuste->forceFill([
                'estado' => AjusteInventario::ESTADO_APROBADO,
                'aprobado_por' => $usuario->getKey(),
                'costo_unitario' => ! $diferencia->isZero() ? (string) $costo : null,
                'operacion_id' => $operacion?->getKey(),
                'aprobado_at' => now(),
            ])->save();

            return $ajuste->load(['almacen', 'producto', 'solicitante', 'aprobador']);
        });
    }

    /** @return array{Almacen, Producto} */
    private function almacenYProductoActivos(Empresa $empresa, int $almacenId, int $productoId): array
    {
        $almacen = $empresa->almacenes()
            ->whereKey($almacenId)
            ->where('activo', true)
            ->lockForUpdate()
            ->firstOrFail();

        $producto = $this->productoActivo($empresa, $productoId);

        return [$almacen, $producto];
    }

    private function productoActivo(Empresa $empresa, int $productoId): Producto
    {
        $producto = $empresa->productos()
            ->whereKey($productoId)
            ->where('activo', true)
            ->lockForUpdate()
            ->firstOrFail();

        abort_unless(
            $producto->tipo === 'producto' && $producto->controla_existencias,
            422,
            'Solo se permiten movimientos para productos con control de existencias habilitado.'
        );

        return $producto;
    }

    /** @return array{Almacen, Producto} */
    private function almacenYProductoHistoricos(Empresa $empresa, int $almacenId, int $productoId): array
    {
        $almacen = $empresa->almacenes()
            ->withTrashed()
            ->whereKey($almacenId)
            ->lockForUpdate()
            ->firstOrFail();

        $producto = $empresa->productos()
            ->withTrashed()
            ->whereKey($productoId)
            ->lockForUpdate()
            ->firstOrFail();

        abort_unless(
            $producto->tipo === 'producto' && $producto->controla_existencias,
            422,
            'La devolución solo puede afectar productos con control de existencias.'
        );

        return [$almacen, $producto];
    }

    private function obtenerOCrearExistencia(Empresa $empresa, Almacen $almacen, Producto $producto): ExistenciaAlmacen
    {
        $existencia = $empresa->existenciasAlmacen()
            ->where('almacen_id', $almacen->getKey())
            ->where('producto_id', $producto->getKey())
            ->lockForUpdate()
            ->first();

        if ($existencia !== null) {
            return $existencia;
        }

        return $empresa->existenciasAlmacen()->create([
            'almacen_id' => $almacen->getKey(),
            'producto_id' => $producto->getKey(),
            'cantidad' => '0.000000',
            'costo_promedio' => '0.0000000000',
        ]);
    }

    private function registrarEntradaEnSaldo(
        Empresa $empresa,
        OperacionInventario $operacion,
        ExistenciaAlmacen $existencia,
        string $tipo,
        string $cantidadTexto,
        string $costoTexto,
        array $datosTrazabilidad,
        User $usuario,
        bool $permitirSeriesExistentes = false,
        bool $permitirReingresoLoteBaja = false,
        bool $permitirSeriesEnTransito = false,
    ): MovimientoInventario {
        $this->exigirFechaEnPeriodoAbierto($empresa);
        [$producto, $almacen] = $this->resolverContextoFisico($empresa, $existencia);
        $cantidad = $this->cantidad($cantidadTexto);
        $costoEntrada = $this->costo($costoTexto);
        $cantidadAnterior = $this->cantidad((string) $existencia->cantidad);
        $costoAnterior = $this->costo((string) $existencia->costo_promedio);
        $this->trazabilidad->validarSaldoFisico($empresa, $producto, $almacen, (string) $cantidadAnterior);
        $cantidadPosterior = $cantidadAnterior->plus($cantidad)->toScale(self::ESCALA_CANTIDAD, RoundingMode::HalfUp);
        $valorAnterior = $cantidadAnterior->multipliedBy($costoAnterior);
        $valorEntrada = $cantidad->multipliedBy($costoEntrada);
        $costoPosterior = $valorAnterior
            ->plus($valorEntrada)
            ->dividedBy($cantidadPosterior, self::ESCALA_COSTO, RoundingMode::HalfUp);

        $existencia->forceFill([
            'cantidad' => (string) $cantidadPosterior,
            'costo_promedio' => (string) $costoPosterior,
        ])->save();

        $movimiento = $this->crearMovimiento(
            $empresa,
            $operacion,
            $existencia,
            $tipo,
            $cantidad,
            $costoEntrada,
            $cantidadAnterior,
            $cantidadPosterior,
            $costoAnterior,
            $costoPosterior,
        );

        $this->trazabilidad->registrarEntrada(
            $empresa,
            $producto,
            $almacen,
            $movimiento,
            (string) $cantidad,
            $datosTrazabilidad,
            $usuario,
            $permitirSeriesExistentes,
            $permitirReingresoLoteBaja,
            $permitirSeriesEnTransito,
        );
        $this->trazabilidad->validarSaldoFisico($empresa, $producto, $almacen, (string) $cantidadPosterior);

        return $movimiento;
    }

    private function registrarSalidaDeSaldo(
        Empresa $empresa,
        OperacionInventario $operacion,
        ExistenciaAlmacen $existencia,
        string $tipo,
        string $cantidadTexto,
        array $datosTrazabilidad,
        User $usuario,
        ?array $pedido = null,
        bool $marcarSeriesFaltantes = false,
    ): MovimientoInventario {
        $this->exigirFechaEnPeriodoAbierto($empresa);
        [$producto, $almacen] = $this->resolverContextoFisico($empresa, $existencia);
        $cantidad = $this->cantidad($cantidadTexto);
        $cantidadAnterior = $this->cantidad((string) $existencia->cantidad);
        $this->trazabilidad->validarSaldoFisico($empresa, $producto, $almacen, (string) $cantidadAnterior);
        $planReserva = null;
        if ($producto->controla_lotes || $producto->controla_series || $producto->controla_vencimientos) {
            $asignacionesInternas = ($datosTrazabilidad['asignaciones_lotes'] ?? []) !== []
                || ($datosTrazabilidad['asignaciones_series'] ?? []) !== [];
            $planReserva = $pedido === null && $asignacionesInternas
                ? $this->reservas->validarSalidaTrazableAsignada(
                    $empresa,
                    (int) $almacen->getKey(),
                    (int) $producto->getKey(),
                    $cantidad,
                    $datosTrazabilidad,
                )
                : $this->reservas->prepararSalidaTrazable(
                    $empresa,
                    $usuario,
                    (int) $almacen->getKey(),
                    (int) $producto->getKey(),
                    $cantidad,
                    $pedido,
                    $datosTrazabilidad,
                );
            $datosTrazabilidad['asignaciones_lotes'] = $planReserva['trazabilidad']['lotes'];
            $datosTrazabilidad['asignaciones_series'] = $planReserva['trazabilidad']['series'];
            unset($datosTrazabilidad['lotes'], $datosTrazabilidad['motivo_seleccion_lote']);
        } else {
            $this->reservas->validarSalida(
                $empresa,
                $usuario,
                (int) $operacion->getKey(),
                (int) $almacen->getKey(),
                (int) $producto->getKey(),
                $cantidad,
                $cantidadAnterior,
                $pedido,
            );
        }

        if ($cantidad->isGreaterThan($cantidadAnterior)) {
            abort(409, 'La operaciÃ³n dejarÃ­a existencias negativas; no hay saldo suficiente.');
        }

        $costoAnterior = $this->costo((string) $existencia->costo_promedio);
        $cantidadPosterior = $cantidadAnterior
            ->minus($cantidad)
            ->toScale(self::ESCALA_CANTIDAD, RoundingMode::HalfUp);
        $costoPosterior = $cantidadPosterior->isZero()
            ? BigDecimal::zero()->toScale(self::ESCALA_COSTO)
            : $costoAnterior;

        $existencia->forceFill([
            'cantidad' => (string) $cantidadPosterior,
            'costo_promedio' => (string) $costoPosterior,
        ])->save();

        $movimiento = $this->crearMovimiento(
            $empresa,
            $operacion,
            $existencia,
            $tipo,
            $cantidad,
            $costoAnterior,
            $cantidadAnterior,
            $cantidadPosterior,
            $costoAnterior,
            $costoPosterior,
        );

        $this->trazabilidad->registrarSalida(
            $empresa,
            $producto,
            $almacen,
            $movimiento,
            (string) $cantidad,
            $datosTrazabilidad,
            $usuario,
            $marcarSeriesFaltantes,
        );
        if ($planReserva !== null) {
            $this->reservas->confirmarSalidaTrazable($empresa, $usuario, (int) $operacion->getKey(), $planReserva);
        }
        $this->trazabilidad->validarSaldoFisico($empresa, $producto, $almacen, (string) $cantidadPosterior);

        return $movimiento;
    }

    private function exigirFechaEnPeriodoAbierto(Empresa $empresa): void
    {
        $zona = $empresa->zona_horaria ?: config('app.timezone', 'UTC');
        $this->periodosInventario->exigirPeriodoAbierto($empresa, now($zona));
    }

    /** @return array{Producto, Almacen} */
    private function resolverContextoFisico(Empresa $empresa, ExistenciaAlmacen $existencia): array
    {
        $producto = $empresa->productos()->withTrashed()->whereKey($existencia->producto_id)->firstOrFail();
        $almacen = Almacen::withTrashed()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($existencia->almacen_id)
            ->firstOrFail();

        return [$producto, $almacen];
    }

    private function crearMovimiento(
        Empresa $empresa,
        OperacionInventario $operacion,
        ExistenciaAlmacen $existencia,
        string $tipo,
        BigDecimal $cantidad,
        BigDecimal $costoUnitario,
        BigDecimal $cantidadAnterior,
        BigDecimal $cantidadPosterior,
        BigDecimal $costoPromedioAnterior,
        BigDecimal $costoPromedioPosterior,
    ): MovimientoInventario {
        $movimiento = new MovimientoInventario([
            'almacen_id' => $existencia->almacen_id,
            'producto_id' => $existencia->producto_id,
            'tipo' => $tipo,
            'cantidad' => (string) $cantidad,
            'costo_unitario' => (string) $costoUnitario,
            'costo_total' => (string) $cantidad->multipliedBy($costoUnitario)->toScale(self::ESCALA_COSTO, RoundingMode::HalfUp),
            'cantidad_anterior' => (string) $cantidadAnterior,
            'cantidad_posterior' => (string) $cantidadPosterior,
            'costo_promedio_anterior' => (string) $costoPromedioAnterior,
            'costo_promedio_posterior' => (string) $costoPromedioPosterior,
        ]);
        $movimiento->forceFill(['empresa_id' => $empresa->getKey()]);
        $operacion->movimientos()->save($movimiento);

        return $movimiento;
    }

    /** @param array<string, mixed> $datos */
    private function crearOperacion(Empresa $empresa, User $usuario, string $tipo, array $datos): OperacionInventario
    {
        $campos = [
            'usuario_id' => $usuario->getKey(),
            'tipo' => $tipo,
            'referencia' => $datos['referencia'] ?? null,
            'observacion' => $datos['observacion'] ?? null,
        ];
        if (Schema::hasColumn('operaciones_inventario', 'fecha_efectiva')) {
            $campos['fecha_efectiva'] = now();
        }

        return $empresa->operacionesInventario()->create($campos);
    }

    private function rechazarSiHayAjustePendiente(Empresa $empresa, Almacen $almacen, Producto $producto): void
    {
        $pendiente = $empresa->ajustesInventario()
            ->where('almacen_id', $almacen->getKey())
            ->where('producto_id', $producto->getKey())
            ->where('estado', AjusteInventario::ESTADO_PENDIENTE)
            ->exists();

        if ($pendiente) {
            abort(409, 'Resuelva el conteo físico pendiente para este producto y almacén antes de registrar movimientos.');
        }
    }

    private function cantidad(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(self::ESCALA_CANTIDAD, RoundingMode::HalfUp);
    }

    private function costo(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(self::ESCALA_COSTO, RoundingMode::HalfUp);
    }
}
