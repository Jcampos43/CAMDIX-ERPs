<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\InventarioReserva;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ReservaInventarioService
{
    private const ESTADOS_ACTIVOS = ['activa', 'parcial'];

    public function __construct(private readonly AsignacionReservaInventarioService $asignaciones) {}

    /** @param array{almacen_id:int,cantidad:string,clave_idempotencia:string} $datos */
    public function reservar(Empresa $empresa, User $usuario, int $pedidoId, int $detalleId, array $datos): array
    {
        $cantidad = $this->cantidad($datos['cantidad']);
        $datosHash = [
            $pedidoId,
            $detalleId,
            (int) $datos['almacen_id'],
            (string) $cantidad,
        ];
        if ((bool) ($datos['seleccion_manual'] ?? false)) {
            $datosHash[] = [
                true,
                trim((string) ($datos['motivo_seleccion'] ?? '')),
                $datos['lotes'] ?? [],
                $datos['series'] ?? [],
            ];
        }
        $hash = $this->hash($datosHash);

        return DB::transaction(function () use ($empresa, $usuario, $pedidoId, $detalleId, $datos, $cantidad, $hash): array {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite reservas de inventario.');
            $this->validarMembresiaActiva($bloqueada, $usuario);
            $existente = DB::table('inventario_reservas')->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $datos['clave_idempotencia'])->lockForUpdate()->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->hash_solicitud, $hash), 409, 'La clave de idempotencia ya se utilizó con otra reserva.');

                return [
                    'reserva' => InventarioReserva::query()->where('empresa_id', $bloqueada->getKey())->whereKey($existente->id)->firstOrFail(),
                    'repetida' => true,
                ];
            }

            $pedido = $bloqueada->pedidosVenta()->whereKey($pedidoId)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($pedido->estado, ['aprobado', 'despacho_parcial'], true), 409, 'Solo se reserva inventario para pedidos aprobados con cantidades pendientes.');
            $detalle = $pedido->detalles()->whereKey($detalleId)->lockForUpdate()->firstOrFail();
            abort_unless($detalle->tipo_producto === 'producto', 422, 'No se reservan servicios.');
            $producto = $bloqueada->productos()->whereKey($detalle->producto_id)->where('activo', true)->firstOrFail();
            abort_unless($producto->controla_existencias, 422, 'El artículo no controla existencias.');
            if (($producto->controla_lotes || $producto->controla_series || $producto->controla_vencimientos)
                && ! $this->esquemaAsignacionesFisicasDisponible()) {
                abort(503, 'Las reservas de artículos trazables requieren aplicar la actualización de esquema de inventario.');
            }
            $almacen = $bloqueada->almacenes()->whereKey($datos['almacen_id'])->where('activo', true)->firstOrFail();
            if (! $cantidad->isGreaterThan('0')) {
                throw ValidationException::withMessages(['cantidad' => 'La cantidad reservada debe ser mayor que cero.']);
            }

            $cantidadPedido = $this->cantidad((string) $detalle->cantidad);
            $cantidadDespachada = $this->cantidad((string) $detalle->cantidad_despachada);
            $pendiente = $cantidadPedido->minus($cantidadDespachada);
            $reservadoDetalle = $this->sumarReservas($bloqueada->getKey(), null, null, (int) $detalle->getKey());
            if ($cantidad->isGreaterThan($pendiente->minus($reservadoDetalle))) {
                abort(409, 'La reserva supera la cantidad pendiente no reservada del pedido.');
            }

            $existencia = $bloqueada->existenciasAlmacen()->where('almacen_id', $almacen->getKey())
                ->where('producto_id', $producto->getKey())->lockForUpdate()->first();
            $fisico = $this->cantidad((string) ($existencia?->cantidad ?? '0'));
            $reservadoStock = $this->sumarReservas($bloqueada->getKey(), (int) $almacen->getKey(), (int) $producto->getKey());
            if ($cantidad->isGreaterThan($fisico->minus($reservadoStock))) {
                abort(409, 'No hay existencias disponibles suficientes para reservar.');
            }

            $asignacionesPreparadas = $producto->controla_lotes || $producto->controla_series || $producto->controla_vencimientos
                ? $this->asignaciones->prepararReserva($bloqueada, $usuario, $producto, $almacen, $cantidad, $datos)
                : ['lotes' => [], 'series' => []];

            $id = DB::table('inventario_reservas')->insertGetId([
                'empresa_id' => $bloqueada->getKey(), 'pedido_venta_id' => $pedido->getKey(),
                'pedido_venta_detalle_id' => $detalle->getKey(), 'almacen_id' => $almacen->getKey(),
                'producto_id' => $producto->getKey(), 'usuario_id' => $usuario->getKey(),
                'cantidad_reservada' => (string) $cantidad, 'cantidad_consumida' => '0.000000',
                'cantidad_liberada' => '0.000000', 'estado' => 'activa',
                'clave_idempotencia' => $datos['clave_idempotencia'], 'hash_solicitud' => $hash,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $filasAsignacion = $this->guardarAsignaciones($bloqueada, $id, (int) $producto->getKey(), (int) $almacen->getKey(), $asignacionesPreparadas);
            $this->evento($bloqueada, $usuario, $id, null, 'creada', $cantidad, $datos['clave_idempotencia'], $hash, 'Reserva explícita de pedido.', $filasAsignacion);

            return [
                'reserva' => InventarioReserva::query()->where('empresa_id', $bloqueada->getKey())->whereKey($id)->firstOrFail(),
                'repetida' => false,
            ];
        });
    }

    /** @param array{clave_idempotencia:string,motivo:string,cantidad:string} $datos */
    public function liberar(Empresa $empresa, User $usuario, int $pedidoId, int $reservaId, array $datos): array
    {
        $cantidad = $this->cantidad($datos['cantidad']);
        if (! $cantidad->isGreaterThan('0')) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad liberada debe ser mayor que cero.']);
        }
        $hash = $this->hash([$pedidoId, $reservaId, (string) $cantidad, trim($datos['motivo'])]);

        return DB::transaction(function () use ($empresa, $usuario, $pedidoId, $reservaId, $datos, $cantidad, $hash): array {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite liberar reservas.');
            $this->validarMembresiaActiva($bloqueada, $usuario);
            $eventoExistente = DB::table('inventario_reserva_eventos')->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $datos['clave_idempotencia'])->lockForUpdate()->first();
            if ($eventoExistente !== null) {
                abort_unless(hash_equals((string) $eventoExistente->hash_solicitud, $hash), 409, 'La clave de idempotencia ya se utilizó con otra liberación.');

                return [
                    'reserva' => InventarioReserva::query()->where('empresa_id', $bloqueada->getKey())->whereKey($reservaId)->firstOrFail(),
                    'repetida' => true,
                ];
            }
            $pedido = $bloqueada->pedidosVenta()->whereKey($pedidoId)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($pedido->estado, ['aprobado', 'despacho_parcial'], true), 409, 'El pedido ya no admite liberaciones manuales.');
            $reserva = DB::table('inventario_reservas')->where('empresa_id', $bloqueada->getKey())
                ->where('pedido_venta_id', $pedido->getKey())->where('id', $reservaId)->lockForUpdate()->first();
            abort_unless($reserva !== null, 404);
            $restante = $this->restante($reserva);
            if (! $restante->isGreaterThan('0')) {
                abort(409, 'La reserva ya está consumida o liberada.');
            }
            if ($cantidad->isGreaterThan($restante)) {
                abort(409, 'La cantidad liberada supera el saldo activo de la reserva.');
            }
            $eventoId = $this->evento($bloqueada, $usuario, $reservaId, null, 'liberada', $cantidad, $datos['clave_idempotencia'], $hash, trim($datos['motivo']));
            $this->liberarAsignaciones($bloqueada, $reservaId, $cantidad, $eventoId);
            $liberada = $this->cantidad((string) $reserva->cantidad_liberada)->plus($cantidad);
            $restantePosterior = $this->cantidad((string) $reserva->cantidad_reservada)
                ->minus($this->cantidad((string) $reserva->cantidad_consumida))
                ->minus($liberada);
            DB::table('inventario_reservas')->where('empresa_id', $bloqueada->getKey())->where('id', $reservaId)->update([
                'cantidad_liberada' => (string) $liberada,
                'estado' => $restantePosterior->isGreaterThan('0') ? 'parcial' : 'liberada',
                'updated_at' => now(),
            ]);

            return [
                'reserva' => InventarioReserva::query()->where('empresa_id', $bloqueada->getKey())->whereKey($reservaId)->firstOrFail(),
                'repetida' => false,
            ];
        });
    }

    /** Consumes this order's holds and rejects every other output from spending held stock. */
    public function validarSalida(Empresa $empresa, User $usuario, int $operacionId, int $almacenId, int $productoId, BigDecimal $cantidad, BigDecimal $fisico, ?array $pedido = null): void
    {
        $empresaId = (int) $empresa->getKey();
        $total = $this->sumarReservas($empresaId, $almacenId, $productoId);
        $reservas = DB::table('inventario_reservas')->where('empresa_id', $empresaId)->where('almacen_id', $almacenId)
            ->where('producto_id', $productoId)->whereIn('estado', self::ESTADOS_ACTIVOS)->orderBy('id')->lockForUpdate()->get();
        $propias = [];
        foreach ($reservas as $reserva) {
            $restante = $this->restante($reserva);
            if ($pedido !== null && (int) $reserva->pedido_venta_id === $pedido['pedido_venta_id'] && (int) $reserva->pedido_venta_detalle_id === $pedido['detalle_id']) {
                $propias[] = [$reserva, $restante];
            }
        }
        $consumir = BigDecimal::zero();
        foreach ($propias as [, $restante]) {
            $siguiente = $consumir->plus($restante);
            $consumir = $siguiente->isGreaterThan($cantidad) ? $cantidad : $siguiente;
            if ($consumir->isEqualTo($cantidad)) {
                break;
            }
        }
        $libre = $fisico->minus($total);
        if ($cantidad->minus($consumir)->isGreaterThan($libre)) {
            abort(409, 'La salida excedería el stock disponible porque parte está reservado para otros pedidos.');
        }
        $porConsumir = $consumir;
        foreach ($propias as [$reserva, $restante]) {
            if (! $porConsumir->isGreaterThan('0')) {
                break;
            }
            $tomar = $restante->isLessThan($porConsumir) ? $restante : $porConsumir;
            $key = 'consumir:'.$reserva->id.':'.$operacionId;
            $hash = $this->hash([$reserva->id, $operacionId, (string) $tomar]);
            $existente = DB::table('inventario_reserva_eventos')->where('empresa_id', $empresaId)->where('clave_idempotencia', $key)->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->hash_solicitud, $hash), 409, 'La clave de consumo de reserva tiene un contenido incompatible.');
                abort(409, 'Esta operación de inventario ya consumió la reserva indicada.');
            }
            $this->evento($empresa, $usuario, (int) $reserva->id, $operacionId, 'consumida', $tomar, $key, $hash, null);
            $consumida = $this->cantidad((string) $reserva->cantidad_consumida)->plus($tomar);
            $totalReserva = $this->cantidad((string) $reserva->cantidad_reservada);
            $liberada = $this->cantidad((string) $reserva->cantidad_liberada);
            $restantePosterior = $totalReserva->minus($consumida)->minus($liberada);
            $estado = $restantePosterior->isGreaterThan('0') ? 'parcial' : ($liberada->isGreaterThan('0') ? 'liberada' : 'consumida');
            DB::table('inventario_reservas')->where('empresa_id', $empresaId)->where('id', $reserva->id)->update([
                'cantidad_consumida' => (string) $consumida, 'estado' => $estado, 'updated_at' => now(),
            ]);
            $porConsumir = $porConsumir->minus($tomar);
        }
    }

    /** @return array<string,mixed> */
    public function prepararSalidaTrazable(
        Empresa $empresa,
        User $usuario,
        int $almacenId,
        int $productoId,
        BigDecimal $cantidad,
        ?array $pedido,
        array $datosTrazabilidad,
    ): array {
        $producto = $empresa->productos()->whereKey($productoId)->firstOrFail();
        $almacen = $empresa->almacenes()->whereKey($almacenId)->firstOrFail();

        return $this->asignaciones->prepararSalida($empresa, $usuario, $producto, $almacen, $cantidad, $pedido, $datosTrazabilidad);
    }

    /** @return array<string,mixed> */
    public function validarSalidaTrazableAsignada(
        Empresa $empresa,
        int $almacenId,
        int $productoId,
        BigDecimal $cantidad,
        array $datosTrazabilidad,
    ): array {
        $producto = $empresa->productos()->whereKey($productoId)->firstOrFail();
        $almacen = $empresa->almacenes()->withTrashed()->whereKey($almacenId)->firstOrFail();

        return $this->asignaciones->validarSalidaAsignada($empresa, $producto, $almacen, $cantidad, $datosTrazabilidad);
    }

    public function cantidadDisponibleTrazable(Empresa $empresa, int $productoId, int $almacenId): BigDecimal
    {
        $producto = $empresa->productos()->whereKey($productoId)->firstOrFail();
        $almacen = $empresa->almacenes()->whereKey($almacenId)->firstOrFail();

        return $this->asignaciones->cantidadDisponible($empresa, $producto, $almacen);
    }

    /** Confirma el consumo exacto después de que el kardex y la trazabilidad física se registraron. */
    public function confirmarSalidaTrazable(Empresa $empresa, User $usuario, int $operacionId, array $plan): void
    {
        $porReserva = collect($plan['consumos'] ?? [])->groupBy('reserva_id');
        foreach ($porReserva as $reservaId => $consumos) {
            $reserva = DB::table('inventario_reservas')->where('empresa_id', $empresa->getKey())
                ->where('id', $reservaId)->lockForUpdate()->first();
            abort_unless($reserva !== null, 409, 'La reserva vinculada dejó de existir durante el despacho.');
            $cantidad = BigDecimal::zero();
            foreach ($consumos as $consumo) {
                $cantidad = $cantidad->plus($this->cantidad((string) $consumo['cantidad']));
            }
            $key = 'consumir:'.$reservaId.':'.$operacionId;
            $detalleHash = $consumos->map(fn (array $fila): array => [(int) $fila['asignacion_id'], (string) $fila['cantidad']])->values()->all();
            $hash = $this->hash([$reservaId, $operacionId, $detalleHash]);
            $existente = DB::table('inventario_reserva_eventos')->where('empresa_id', $empresa->getKey())
                ->where('clave_idempotencia', $key)->lockForUpdate()->first();
            abort_if($existente !== null, 409, 'El despacho ya consumió las asignaciones de esta reserva.');
            $filas = [];
            foreach ($consumos as $consumo) {
                $asignacion = DB::table('inventario_reserva_asignaciones')->where('empresa_id', $empresa->getKey())
                    ->where('reserva_id', $reservaId)->where('id', $consumo['asignacion_id'])->lockForUpdate()->first();
                abort_unless($asignacion !== null, 409, 'La asignación física reservada cambió durante el despacho.');
                $restante = $this->restante($asignacion);
                $tomar = $this->cantidad((string) $consumo['cantidad']);
                abort_if(! $tomar->isGreaterThan('0') || $tomar->isGreaterThan($restante), 409, 'La cantidad reservada ya no está disponible para este despacho.');
                $filas[] = ['fila' => $asignacion, 'cantidad' => $tomar];
            }
            $eventoId = $this->evento($empresa, $usuario, (int) $reservaId, $operacionId, 'consumida', $cantidad, $key, $hash, null);
            foreach ($filas as $detalle) {
                $asignacion = $detalle['fila'];
                $tomar = $detalle['cantidad'];
                DB::table('inventario_reserva_asignaciones')->where('empresa_id', $empresa->getKey())->where('id', $asignacion->id)->update([
                    'cantidad_consumida' => (string) $this->cantidad((string) $asignacion->cantidad_consumida)->plus($tomar),
                    'updated_at' => now(),
                ]);
                $this->detalleEventoAsignacion($empresa, $eventoId, $asignacion, $tomar);
            }
            $consumida = $this->cantidad((string) $reserva->cantidad_consumida)->plus($cantidad);
            $restante = $this->cantidad((string) $reserva->cantidad_reservada)->minus($consumida)->minus($this->cantidad((string) $reserva->cantidad_liberada));
            DB::table('inventario_reservas')->where('empresa_id', $empresa->getKey())->where('id', $reservaId)->update([
                'cantidad_consumida' => (string) $consumida,
                'estado' => $restante->isGreaterThan('0') ? 'parcial' : ($this->cantidad((string) $reserva->cantidad_liberada)->isGreaterThan('0') ? 'liberada' : 'consumida'),
                'updated_at' => now(),
            ]);
        }
    }

    public function liberarPendientesPedido(Empresa $empresa, User $usuario, int $pedidoId, string $motivo): void
    {
        $rows = DB::table('inventario_reservas')->where('empresa_id', $empresa->getKey())->where('pedido_venta_id', $pedidoId)
            ->whereIn('estado', self::ESTADOS_ACTIVOS)->orderBy('id')->lockForUpdate()->get();
        foreach ($rows as $reserva) {
            $restante = $this->restante($reserva);
            if (! $restante->isGreaterThan('0')) {
                continue;
            }
            $key = 'auto-liberar:'.$pedidoId.':'.$reserva->id;
            $hash = $this->hash([$reserva->id, (string) $restante, $motivo]);
            $eventoId = $this->evento($empresa, $usuario, (int) $reserva->id, null, 'liberada', $restante, $key, $hash, $motivo);
            $this->liberarAsignaciones($empresa, (int) $reserva->id, $restante, $eventoId);
            DB::table('inventario_reservas')->where('empresa_id', $empresa->getKey())->where('id', $reserva->id)->update([
                'cantidad_liberada' => (string) $this->cantidad((string) $reserva->cantidad_liberada)->plus($restante),
                'estado' => 'liberada', 'updated_at' => now(),
            ]);
        }
    }

    /**
     * Libera reservas del detalle que excedan la cantidad que sigue pendiente
     * después de un despacho parcial. Se invoca dentro de la misma transacción
     * y con la empresa y el pedido ya bloqueados.
     */
    public function ajustarTrasDespacho(
        Empresa $empresa,
        User $usuario,
        int $pedidoId,
        int $detalleId,
        int $operacionId,
        string $cantidadPendiente,
    ): void {
        $pendiente = $this->cantidad($cantidadPendiente);
        $reservas = DB::table('inventario_reservas')
            ->where('empresa_id', $empresa->getKey())
            ->where('pedido_venta_id', $pedidoId)
            ->where('pedido_venta_detalle_id', $detalleId)
            ->whereIn('estado', self::ESTADOS_ACTIVOS)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        $totalReservado = BigDecimal::zero();
        foreach ($reservas as $reserva) {
            $totalReservado = $totalReservado->plus($this->restante($reserva));
        }

        $excedente = $totalReservado->minus($pendiente);
        if (! $excedente->isGreaterThan('0')) {
            return;
        }

        foreach ($reservas as $reserva) {
            if (! $excedente->isGreaterThan('0')) {
                break;
            }

            $restante = $this->restante($reserva);
            $liberar = $restante->isLessThan($excedente) ? $restante : $excedente;
            if (! $liberar->isGreaterThan('0')) {
                continue;
            }

            $motivo = 'Ajuste automático del saldo reservado al despacho parcial del pedido.';
            $clave = 'despacho-ajuste:'.$operacionId.':'.$reserva->id;
            $hash = $this->hash([$pedidoId, $detalleId, $operacionId, $reserva->id, (string) $liberar, $motivo]);
            $eventoId = $this->evento($empresa, $usuario, (int) $reserva->id, $operacionId, 'liberada', $liberar, $clave, $hash, $motivo);
            $this->liberarAsignaciones($empresa, (int) $reserva->id, $liberar, $eventoId);

            $liberada = $this->cantidad((string) $reserva->cantidad_liberada)->plus($liberar);
            $restantePosterior = $this->cantidad((string) $reserva->cantidad_reservada)
                ->minus($this->cantidad((string) $reserva->cantidad_consumida))
                ->minus($liberada);
            DB::table('inventario_reservas')->where('empresa_id', $empresa->getKey())->where('id', $reserva->id)->update([
                'cantidad_liberada' => (string) $liberada,
                'estado' => $restantePosterior->isGreaterThan('0') ? 'parcial' : 'liberada',
                'updated_at' => now(),
            ]);
            $excedente = $excedente->minus($liberar);
        }
    }

    public function sumarReservas(int $empresaId, ?int $almacenId, ?int $productoId, ?int $detalleId = null): BigDecimal
    {
        $query = DB::table('inventario_reservas')->where('empresa_id', $empresaId)->whereIn('estado', self::ESTADOS_ACTIVOS)
            ->orderBy('id')->lockForUpdate();
        if ($almacenId !== null) {
            $query->where('almacen_id', $almacenId);
        }
        if ($productoId !== null) {
            $query->where('producto_id', $productoId);
        }
        if ($detalleId !== null) {
            $query->where('pedido_venta_detalle_id', $detalleId);
        }
        $sum = BigDecimal::zero();
        foreach ($query->orderBy('id')->get() as $row) {
            $sum = $sum->plus($this->restante($row));
        }

        if ($detalleId === null && Schema::hasTable('reservas_materiales_produccion')) {
            $produccion = DB::table('reservas_materiales_produccion')
                ->where('empresa_id', $empresaId)
                ->whereIn('estado', ['activa', 'parcial'])
                ->when($almacenId !== null, fn ($consulta) => $consulta->where('almacen_id', $almacenId))
                ->when($productoId !== null, fn ($consulta) => $consulta->where('producto_id', $productoId))
                ->lockForUpdate()
                ->get();
            foreach ($produccion as $reserva) {
                $sum = $sum->plus($this->cantidad((string) $reserva->cantidad_reservada)
                    ->minus($this->cantidad((string) ($reserva->cantidad_consumida ?? '0')))
                    ->minus($this->cantidad((string) ($reserva->cantidad_mermada ?? '0')))
                    ->minus($this->cantidad((string) $reserva->cantidad_liberada)));
            }
        }

        return $sum;
    }

    /**
     * Disponibilidad informativa por línea de pedido y almacén. Las escrituras
     * recalculan el saldo bajo el bloqueo de empresa antes de reservar.
     *
     * @return list<array{detalle_id:int,almacen_id:int,almacen_nombre:string,producto_id:int,cantidad_fisica:string,cantidad_reservada:string,cantidad_disponible:string,reservable:bool}>
     */
    public function disponibilidadesPedido(Empresa $empresa, int $pedidoId): array
    {
        $pedido = $empresa->pedidosVenta()->with('detalles.producto')->whereKey($pedidoId)->firstOrFail();
        $almacenes = $empresa->almacenes()->where('activo', true)->orderBy('id')->get(['id', 'nombre']);
        $salidas = [];

        foreach ($pedido->detalles as $detalle) {
            if ($detalle->tipo_producto !== 'producto' || $detalle->producto === null) {
                continue;
            }

            foreach ($almacenes as $almacen) {
                $fisico = $this->cantidad((string) (DB::table('existencias_almacen')
                    ->where('empresa_id', $empresa->getKey())
                    ->where('almacen_id', $almacen->id)
                    ->where('producto_id', $detalle->producto_id)
                    ->value('cantidad') ?? '0'));
                $reservado = $this->sumarReservas((int) $empresa->getKey(), (int) $almacen->id, (int) $detalle->producto_id);
                $disponible = $fisico->minus($reservado);
                $producto = $detalle->producto;
                if ($producto->controla_lotes || $producto->controla_series || $producto->controla_vencimientos) {
                    $disponible = $this->cantidadDisponibleTrazable($empresa, (int) $producto->getKey(), (int) $almacen->id);
                }
                if ($disponible->isLessThan('0')) {
                    $disponible = BigDecimal::zero();
                }

                $salidas[] = [
                    'detalle_id' => (int) $detalle->getKey(),
                    'almacen_id' => (int) $almacen->id,
                    'almacen_nombre' => (string) $almacen->nombre,
                    'producto_id' => (int) $detalle->producto_id,
                    'cantidad_fisica' => (string) $fisico,
                    'cantidad_reservada' => (string) $reservado,
                    'cantidad_disponible' => (string) $disponible,
                    'reservable' => (bool) $producto->controla_existencias,
                ];
            }
        }

        return $salidas;
    }

    private function evento(
        Empresa $empresa,
        User $usuario,
        int $reservaId,
        ?int $operacionId,
        string $tipo,
        BigDecimal $cantidad,
        string $key,
        string $hash,
        ?string $motivo,
        array $asignaciones = [],
    ): int {
        $id = DB::table('inventario_reserva_eventos')->insertGetId([
            'empresa_id' => $empresa->getKey(), 'reserva_id' => $reservaId, 'operacion_inventario_id' => $operacionId,
            'usuario_id' => $usuario->getKey(), 'tipo' => $tipo, 'cantidad' => (string) $cantidad,
            'clave_idempotencia' => $key, 'hash_solicitud' => $hash, 'motivo' => $motivo, 'created_at' => now(),
        ]);

        foreach ($asignaciones as $asignacion) {
            $this->detalleEventoAsignacion($empresa, $id, $asignacion, $this->cantidad((string) $asignacion->cantidad_reservada));
        }

        return $id;
    }

    private function guardarAsignaciones(Empresa $empresa, int $reservaId, int $productoId, int $almacenId, array $seleccion): array
    {
        $filas = [];
        foreach ($seleccion['lotes'] ?? [] as $lote) {
            if (($lote['series'] ?? []) !== []) {
                foreach ($lote['series'] as $serie) {
                    $filas[] = [
                        'lote_id' => (int) $lote['lote_id'], 'serie_id' => (int) $serie['serie_id'],
                        'cantidad' => '1.000000', 'seleccion_manual' => (bool) ($lote['seleccion_manual'] ?? $serie['seleccion_manual'] ?? false),
                        'seleccionado_por' => $lote['seleccionado_por'] ?? $serie['seleccionado_por'] ?? null,
                        'motivo_seleccion' => $lote['motivo_seleccion'] ?? $serie['motivo_seleccion'] ?? null,
                    ];
                }
            } else {
                $filas[] = [
                    'lote_id' => (int) $lote['lote_id'], 'serie_id' => null, 'cantidad' => (string) $lote['cantidad'],
                    'seleccion_manual' => (bool) ($lote['seleccion_manual'] ?? false),
                    'seleccionado_por' => $lote['seleccionado_por'] ?? null, 'motivo_seleccion' => $lote['motivo_seleccion'] ?? null,
                ];
            }
        }
        foreach ($seleccion['series'] ?? [] as $serie) {
            $filas[] = [
                'lote_id' => null, 'serie_id' => (int) $serie['serie_id'], 'cantidad' => '1.000000',
                'seleccion_manual' => (bool) ($serie['seleccion_manual'] ?? false),
                'seleccionado_por' => $serie['seleccionado_por'] ?? null, 'motivo_seleccion' => $serie['motivo_seleccion'] ?? null,
            ];
        }
        if ($filas !== [] && ! $this->esquemaAsignacionesFisicasDisponible()) {
            abort(503, 'Las reservas de artículos trazables requieren aplicar la actualización de esquema de inventario.');
        }
        $guardadas = [];
        foreach ($filas as $fila) {
            $cantidad = $fila['cantidad'];
            unset($fila['cantidad']);
            $id = DB::table('inventario_reserva_asignaciones')->insertGetId([
                'empresa_id' => $empresa->getKey(), 'reserva_id' => $reservaId, 'producto_id' => $productoId,
                'almacen_id' => $almacenId, ...$fila, 'cantidad_reservada' => $cantidad,
                'cantidad_consumida' => '0.000000', 'cantidad_liberada' => '0.000000',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $guardadas[] = (object) ['id' => $id, 'producto_id' => $productoId, ...$fila, 'cantidad_reservada' => $cantidad];
        }

        return $guardadas;
    }

    private function liberarAsignaciones(Empresa $empresa, int $reservaId, BigDecimal $cantidad, int $eventoId): void
    {
        if (! $this->esquemaAsignacionesFisicasDisponible()) {
            return;
        }

        $filas = DB::table('inventario_reserva_asignaciones')->where('empresa_id', $empresa->getKey())
            ->where('reserva_id', $reservaId)->orderByDesc('id')->lockForUpdate()->get();
        if ($filas->isEmpty()) {
            return;
        }
        $haySeries = $filas->contains(fn (object $fila): bool => $fila->serie_id !== null && $this->restante($fila)->isGreaterThan('0'));
        if ($haySeries && ! $cantidad->toScale(0, RoundingMode::Down)->isEqualTo($cantidad)) {
            throw ValidationException::withMessages(['cantidad' => 'Las reservas serializadas solo se liberan en unidades enteras.']);
        }
        $pendiente = $cantidad;
        foreach ($filas as $fila) {
            if (! $pendiente->isGreaterThan('0')) {
                break;
            }
            $restante = $this->restante($fila);
            if (! $restante->isGreaterThan('0')) {
                continue;
            }
            $tomar = $fila->serie_id !== null
                ? BigDecimal::one()
                : ($restante->isLessThan($pendiente) ? $restante : $pendiente);
            abort_if($tomar->isGreaterThan($pendiente) || $tomar->isGreaterThan($restante), 409, 'La asignación física no coincide con el saldo liberable de la reserva.');
            DB::table('inventario_reserva_asignaciones')->where('empresa_id', $empresa->getKey())->where('id', $fila->id)->update([
                'cantidad_liberada' => (string) $this->cantidad((string) $fila->cantidad_liberada)->plus($tomar), 'updated_at' => now(),
            ]);
            $this->detalleEventoAsignacion($empresa, $eventoId, $fila, $tomar);
            $pendiente = $pendiente->minus($tomar);
        }
        abort_if($pendiente->isGreaterThan('0'), 409, 'La reserva no conserva identidades físicas suficientes para liberar la cantidad solicitada.');
    }

    private function detalleEventoAsignacion(Empresa $empresa, int $eventoId, object $asignacion, BigDecimal $cantidad): void
    {
        DB::table('inventario_reserva_evento_asignaciones')->insert([
            'empresa_id' => $empresa->getKey(), 'evento_id' => $eventoId, 'asignacion_id' => $asignacion->id,
            'producto_id' => $asignacion->producto_id, 'lote_id' => $asignacion->lote_id, 'serie_id' => $asignacion->serie_id,
            'cantidad' => (string) $cantidad, 'created_at' => now(),
        ]);
    }

    private function restante(object $row): BigDecimal
    {
        return $this->cantidad((string) $row->cantidad_reservada)
            ->minus($this->cantidad((string) $row->cantidad_consumida))
            ->minus($this->cantidad((string) $row->cantidad_liberada));
    }

    private function cantidad(string $value): BigDecimal
    {
        return BigDecimal::of($value)->toScale(6, RoundingMode::HalfUp);
    }

    private function hash(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function validarMembresiaActiva(Empresa $empresa, User $usuario): void
    {
        abort_unless(
            $empresa->empresaUsuarios()->where('user_id', $usuario->getKey())->where('activo', true)->exists(),
            403,
            'Se requiere una membresía activa en la empresa para operar reservas.'
        );
    }

    private function esquemaAsignacionesFisicasDisponible(): bool
    {
        $asignacionesExiste = Schema::hasTable('inventario_reserva_asignaciones');
        $eventosExiste = Schema::hasTable('inventario_reserva_evento_asignaciones');

        if ($asignacionesExiste !== $eventosExiste) {
            abort(503, 'El esquema de asignaciones físicas de inventario está incompleto.');
        }

        return $asignacionesExiste;
    }
}
