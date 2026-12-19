<?php

namespace App\Services;

use App\Models\Almacen;
use App\Models\Empresa;
use App\Models\InventarioLote;
use App\Models\InventarioLoteSaldo;
use App\Models\InventarioReservaAsignacion;
use App\Models\InventarioSerie;
use App\Models\Producto;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Selección física bloqueada para reservas y despachos de productos trazables. */
class AsignacionReservaInventarioService
{
    private const ESTADOS_RESERVA = ['activa', 'parcial'];

    public function __construct(private readonly TrazabilidadInventarioService $trazabilidad) {}

    /**
     * Devuelve las identidades que se guardarán en la reserva. No modifica existencias.
     * El llamador debe haber bloqueado la empresa.
     *
     * @return array{lotes:list<array<string,mixed>>,series:list<array<string,mixed>>}
     */
    public function prepararReserva(
        Empresa $empresa,
        User $usuario,
        Producto $producto,
        Almacen $almacen,
        BigDecimal $cantidad,
        array $datos,
    ): array {
        $this->validarConfiguracion($producto);
        $this->validarSaldoFisico($empresa, $producto, $almacen);
        $manual = (bool) ($datos['seleccion_manual'] ?? false);
        $motivo = trim((string) ($datos['motivo_seleccion'] ?? ''));
        if ($manual) {
            $this->validarSeleccionManual($usuario, $motivo);
        } elseif (($datos['lotes'] ?? []) !== [] || ($datos['series'] ?? []) !== []) {
            throw ValidationException::withMessages(['seleccion_manual' => 'Las identidades solo se aceptan cuando se solicita una selección manual autorizada.']);
        }

        $saldoReservado = $this->saldoReservadoTrazable($empresa, $producto, $almacen);
        $lotesDisponibles = $this->lotesFisicosDisponibles($empresa, $producto, $almacen);

        return $manual
            ? $this->resolverSeleccionManual($empresa, $usuario, $producto, $almacen, $cantidad, $datos, $motivo, $saldoReservado, $lotesDisponibles)
            : $this->seleccionarAutomaticamente($empresa, $producto, $almacen, $cantidad, $saldoReservado, $lotesDisponibles);
    }

    public function cantidadDisponible(Empresa $empresa, Producto $producto, Almacen $almacen): BigDecimal
    {
        $this->validarConfiguracion($producto);
        $saldoReservado = $this->saldoReservadoTrazable($empresa, $producto, $almacen);
        $lotes = $this->lotesFisicosDisponibles($empresa, $producto, $almacen);
        if ($producto->controla_series && ! $producto->controla_lotes) {
            return BigDecimal::of($this->seriesDisponibles($empresa, $producto, $almacen, null, $saldoReservado['series_ids'])->count());
        }
        $disponible = BigDecimal::zero();
        foreach ($lotes as $lote) {
            $loteId = (int) $lote->lote_id;
            $saldoLote = $this->cantidad((string) $lote->cantidad)->minus($saldoReservado['lotes'][$loteId] ?? BigDecimal::zero());
            if (! $saldoLote->isGreaterThan('0')) {
                continue;
            }
            if ($producto->controla_series) {
                $series = $this->seriesDisponibles($empresa, $producto, $almacen, $loteId, $saldoReservado['series_ids'])->count();
                $saldoLote = $saldoLote->min(BigDecimal::of($series));
            }
            $disponible = $disponible->plus($saldoLote);
        }

        return $disponible->toScale(6, RoundingMode::HalfUp);
    }

    /**
     * Prepara la salida trazable. Primero toma exactamente las identidades retenidas
     * para la línea despachada y completa con saldo libre FEFO/FIFO si hiciera falta.
     *
     * @param  array{pedido_venta_id:int,detalle_id:int}|null  $pedido
     * @return array{trazabilidad:array<string,mixed>,consumos:list<array{reserva_id:int,asignacion_id:int,cantidad:string}>,cantidad_reservada:string}
     */
    public function prepararSalida(
        Empresa $empresa,
        User $usuario,
        Producto $producto,
        Almacen $almacen,
        BigDecimal $cantidad,
        ?array $pedido,
        array $datosTrazabilidad,
    ): array {
        $this->validarConfiguracion($producto);
        $this->validarSaldoFisico($empresa, $producto, $almacen);
        $saldoReservado = $this->saldoReservadoTrazable($empresa, $producto, $almacen);
        $reservas = DB::table('inventario_reservas')->where('empresa_id', $empresa->getKey())
            ->where('almacen_id', $almacen->getKey())->where('producto_id', $producto->getKey())
            ->whereIn('estado', self::ESTADOS_RESERVA)->orderBy('id')->lockForUpdate()->get();
        $own = $reservas->filter(fn (object $reserva): bool => $pedido !== null
            && (int) $reserva->pedido_venta_id === $pedido['pedido_venta_id']
            && (int) $reserva->pedido_venta_detalle_id === $pedido['detalle_id']);

        $cantidadPropia = BigDecimal::zero();
        foreach ($own as $reserva) {
            $cantidadPropia = $cantidadPropia->plus($this->restante($reserva));
        }
        $cantidadReservada = $cantidad->isLessThan($cantidadPropia) ? $cantidad : $cantidadPropia;
        $manual = (array_key_exists('lotes', $datosTrazabilidad) && $datosTrazabilidad['lotes'] !== [])
            || (array_key_exists('series', $datosTrazabilidad) && $datosTrazabilidad['series'] !== []);
        if ($manual && $cantidadReservada->isGreaterThan('0')) {
            abort(409, 'Libere la reserva de esta línea antes de sustituir manualmente sus lotes. El despacho debe consumir las identidades reservadas.');
        }

        $consumos = [];
        $trazaReservada = ['lotes' => [], 'series' => []];
        $pendienteReservado = $cantidadReservada;
        foreach ($own as $reserva) {
            if (! $pendienteReservado->isGreaterThan('0')) {
                break;
            }
            $asignaciones = InventarioReservaAsignacion::query()
                ->where('empresa_id', $empresa->getKey())->where('reserva_id', $reserva->id)
                ->orderBy('id')->lockForUpdate()->get();
            foreach ($asignaciones as $asignacion) {
                if (! $pendienteReservado->isGreaterThan('0')) {
                    break;
                }
                $restante = $this->restante($asignacion);
                if (! $restante->isGreaterThan('0')) {
                    continue;
                }
                if ($asignacion->serie_id !== null) {
                    $this->exigirCantidadEntera($pendienteReservado);
                    $tomar = BigDecimal::one();
                    $fila = [
                        'serie_id' => (int) $asignacion->serie_id,
                        'lote_id' => $asignacion->lote_id === null ? null : (int) $asignacion->lote_id,
                        'seleccion_manual' => (bool) $asignacion->seleccion_manual,
                        'seleccionado_por' => $asignacion->seleccionado_por === null ? null : (int) $asignacion->seleccionado_por,
                        'motivo_seleccion' => $asignacion->motivo_seleccion,
                    ];
                    if ($producto->controla_lotes) {
                        $indice = $this->indiceLote($trazaReservada['lotes'], (int) $asignacion->lote_id);
                        if ($indice === null) {
                            $trazaReservada['lotes'][] = ['lote_id' => (int) $asignacion->lote_id, 'cantidad' => '0', 'series' => []];
                            $indice = array_key_last($trazaReservada['lotes']);
                        }
                        $trazaReservada['lotes'][$indice]['cantidad'] = (string) $this->cantidad($trazaReservada['lotes'][$indice]['cantidad'])->plus($tomar);
                        $trazaReservada['lotes'][$indice]['series'][] = $fila;
                    } else {
                        $trazaReservada['series'][] = $fila;
                    }
                } else {
                    $tomar = $restante->isLessThan($pendienteReservado) ? $restante : $pendienteReservado;
                    $trazaReservada['lotes'][] = [
                        'lote_id' => (int) $asignacion->lote_id,
                        'cantidad' => (string) $tomar,
                        'seleccion_manual' => (bool) $asignacion->seleccion_manual,
                        'seleccionado_por' => $asignacion->seleccionado_por === null ? null : (int) $asignacion->seleccionado_por,
                        'motivo_seleccion' => $asignacion->motivo_seleccion,
                        'series' => [],
                    ];
                }
                $consumos[] = [
                    'reserva_id' => (int) $reserva->id,
                    'asignacion_id' => (int) $asignacion->getKey(),
                    'cantidad' => (string) $tomar,
                ];
                $pendienteReservado = $pendienteReservado->minus($tomar);
            }
        }
        abort_if($pendienteReservado->isGreaterThan('0'), 409, 'La reserva activa no conserva asignaciones físicas suficientes para este despacho. Libere y vuelva a reservar el saldo.');

        $restante = $cantidad->minus($cantidadReservada);
        $trazabilidadLibre = ['lotes' => [], 'series' => []];
        if ($restante->isGreaterThan('0')) {
            $lotesFisicos = $this->lotesFisicosDisponibles($empresa, $producto, $almacen);
            $trazabilidadLibre = $manual
                ? $this->resolverSeleccionManual($empresa, $usuario, $producto, $almacen, $restante, $datosTrazabilidad, trim((string) ($datosTrazabilidad['motivo_seleccion_lote'] ?? '')), $saldoReservado, $lotesFisicos)
                : $this->seleccionarAutomaticamente($empresa, $producto, $almacen, $restante, $saldoReservado, $lotesFisicos);
        }

        return [
            'trazabilidad' => $this->combinarTrazabilidad($trazaReservada, $trazabilidadLibre),
            'consumos' => $consumos,
            'cantidad_reservada' => (string) $cantidadReservada,
        ];
    }

    /** Valida una salida interna que ya trae identidades de un documento de origen. */
    public function validarSalidaAsignada(
        Empresa $empresa,
        Producto $producto,
        Almacen $almacen,
        BigDecimal $cantidad,
        array $datos,
    ): array {
        $this->validarConfiguracion($producto);
        $this->validarSaldoFisico($empresa, $producto, $almacen);
        $saldoReservado = $this->saldoReservadoTrazable($empresa, $producto, $almacen);
        $lotes = $datos['asignaciones_lotes'] ?? [];
        $seriesSueltas = $datos['asignaciones_series'] ?? [];
        $idsSeries = [];
        $suma = BigDecimal::zero();
        $porLote = [];

        foreach ($lotes as $indice => $fila) {
            $loteId = (int) ($fila['lote_id'] ?? 0);
            $loteCantidad = $this->cantidad((string) ($fila['cantidad'] ?? '0'));
            abort_unless($loteId > 0 && $loteCantidad->isGreaterThan('0'), 422, 'La salida de origen contiene una asignación de lote inválida.');
            $lote = $empresa->lotesInventario()->where('producto_id', $producto->getKey())->whereKey($loteId)->lockForUpdate()->firstOrFail();
            $saldo = InventarioLoteSaldo::query()->where('empresa_id', $empresa->getKey())->where('almacen_id', $almacen->getKey())
                ->where('producto_id', $producto->getKey())->where('lote_id', $loteId)->lockForUpdate()->first();
            $libre = $this->cantidad((string) ($saldo?->cantidad ?? '0'))->minus($saldoReservado['lotes'][$loteId] ?? BigDecimal::zero());
            abort_if($loteCantidad->isGreaterThan($libre), 409, 'La salida identificada intentaría consumir unidades del lote retenidas por una reserva.');
            $series = $fila['series'] ?? [];
            if ($producto->controla_series) {
                $this->exigirCantidadEntera($loteCantidad);
                if (count($series) !== $loteCantidad->toScale(0, RoundingMode::Down)->toInt()) {
                    abort(409, 'La salida de origen no identifica una serie por unidad del lote.');
                }
                foreach ($series as $serie) {
                    $id = (int) ($serie['serie_id'] ?? 0);
                    abort_if($id < 1 || isset($idsSeries[$id]) || in_array($id, $saldoReservado['series_ids'], true), 409, 'La salida de origen incluye una serie duplicada o retenida por una reserva.');
                    $idsSeries[$id] = true;
                }
            }
            $suma = $suma->plus($loteCantidad);
            $porLote[$loteId] = ($porLote[$loteId] ?? BigDecimal::zero())->plus($loteCantidad);
        }

        foreach ($seriesSueltas as $serie) {
            $id = (int) ($serie['serie_id'] ?? 0);
            abort_if($id < 1 || isset($idsSeries[$id]) || in_array($id, $saldoReservado['series_ids'], true), 409, 'La salida de origen incluye una serie duplicada o retenida por una reserva.');
            $idsSeries[$id] = true;
            $suma = $suma->plus(BigDecimal::one());
        }
        if ($producto->controla_series && ! $producto->controla_lotes) {
            $this->exigirCantidadEntera($cantidad);
            abort_unless(count($idsSeries) === $cantidad->toScale(0, RoundingMode::Down)->toInt(), 409, 'La salida de origen no identifica una serie por unidad.');
        }
        abort_unless($suma->isEqualTo($cantidad), 409, 'Las identidades de origen no coinciden con la cantidad de la salida.');

        return [
            'trazabilidad' => ['lotes' => $lotes, 'series' => $seriesSueltas],
            'consumos' => [],
            'cantidad_reservada' => '0.000000',
        ];
    }

    /** @param array<string,mixed> $datos @return array{lotes:list<array<string,mixed>>,series:list<array<string,mixed>>} */
    private function resolverSeleccionManual(
        Empresa $empresa,
        User $usuario,
        Producto $producto,
        Almacen $almacen,
        BigDecimal $cantidad,
        array $datos,
        string $motivo,
        array $saldoReservado,
        array $lotesFisicos,
    ): array {
        $this->validarSeleccionManual($usuario, $motivo);
        $resultado = ['lotes' => [], 'series' => []];
        if ($producto->controla_lotes) {
            $filas = $datos['lotes'] ?? [];
            if ($filas === []) {
                throw ValidationException::withMessages(['lotes' => 'Indique los lotes que desea reservar manualmente.']);
            }
            $suma = BigDecimal::zero();
            $vistos = [];
            foreach ($filas as $indice => $fila) {
                $loteId = (int) ($fila['lote_id'] ?? 0);
                $cantidadLote = $this->cantidad((string) ($fila['cantidad'] ?? '0'));
                if ($loteId < 1 || ! $cantidadLote->isGreaterThan('0') || isset($vistos[$loteId])) {
                    throw ValidationException::withMessages(["lotes.{$indice}" => 'Cada lote debe ser válido, positivo y aparecer una sola vez.']);
                }
                $vistos[$loteId] = true;
                $fisico = collect($lotesFisicos)->firstWhere('lote_id', $loteId);
                abort_unless($fisico !== null, 404, 'El lote no está disponible en el almacén y empresa activos.');
                $disponible = $this->cantidad((string) $fisico->cantidad)->minus($saldoReservado['lotes'][$loteId] ?? BigDecimal::zero());
                abort_if($cantidadLote->isGreaterThan($disponible), 409, 'El lote indicado no tiene saldo libre suficiente para reservar.');
                $asignacion = [
                    'lote_id' => $loteId,
                    'serie_id' => null,
                    'cantidad' => (string) $cantidadLote,
                    'seleccion_manual' => true,
                    'seleccionado_por' => (int) $usuario->getKey(),
                    'motivo_seleccion' => $motivo,
                    'series' => [],
                ];
                if ($producto->controla_series) {
                    $this->exigirCantidadEntera($cantidadLote);
                    $series = $fila['series'] ?? [];
                    $cantidadSeries = $cantidadLote->toScale(0, RoundingMode::Down)->toInt();
                    if ($series === []) {
                        $disponiblesSerie = $this->seriesDisponibles($empresa, $producto, $almacen, $loteId, $saldoReservado['series_ids']);
                        abort_if($disponiblesSerie->count() < $cantidadSeries, 409, 'El lote no tiene series libres suficientes para esta reserva.');
                        $asignacion['series'] = $disponiblesSerie->take($cantidadSeries)->map(fn (InventarioSerie $serie): array => [
                            'serie_id' => (int) $serie->getKey(), 'seleccion_manual' => true,
                            'seleccionado_por' => (int) $usuario->getKey(), 'motivo_seleccion' => $motivo,
                        ])->all();
                    } elseif (count($series) !== $cantidadSeries) {
                        throw ValidationException::withMessages(["lotes.{$indice}.series" => 'Indique una serie disponible por unidad del lote.']);
                    } else {
                        $asignacion['series'] = $this->seriesManuales($empresa, $producto, $almacen, $loteId, $series, $usuario, $motivo, $saldoReservado['series_ids']);
                    }
                }
                $resultado['lotes'][] = $asignacion;
                $suma = $suma->plus($cantidadLote);
            }
            $this->exigirMismaCantidad($cantidad, $suma);
        } elseif ($producto->controla_series) {
            $this->exigirCantidadEntera($cantidad);
            $resultado['series'] = $this->seriesManuales($empresa, $producto, $almacen, null, $datos['series'] ?? [], $usuario, $motivo, $saldoReservado['series_ids']);
            if (count($resultado['series']) !== $cantidad->toScale(0, RoundingMode::Down)->toInt()) {
                throw ValidationException::withMessages(['series' => 'Indique una serie disponible por cada unidad reservada.']);
            }
        }

        return $resultado;
    }

    /** @param list<array<string,mixed>> $series */
    private function seriesManuales(
        Empresa $empresa,
        Producto $producto,
        Almacen $almacen,
        ?int $loteId,
        array $series,
        User $usuario,
        string $motivo,
        array $reservadas,
    ): array {
        $resultado = [];
        $vistos = [];
        foreach ($series as $indice => $fila) {
            $serieId = (int) (is_array($fila) ? ($fila['serie_id'] ?? 0) : $fila);
            if ($serieId < 1 || isset($vistos[$serieId]) || in_array($serieId, $reservadas, true)) {
                throw ValidationException::withMessages(["series.{$indice}" => 'La serie es inválida, duplicada o ya está reservada.']);
            }
            $vistos[$serieId] = true;
            $consulta = $empresa->seriesInventario()->where('producto_id', $producto->getKey())
                ->where('almacen_id', $almacen->getKey())->where('estado', InventarioSerie::ESTADO_DISPONIBLE)
                ->whereKey($serieId);
            if ($producto->controla_lotes) {
                $consulta->where('lote_id', $loteId);
            } else {
                $consulta->whereNull('lote_id');
            }
            $serie = $consulta->lockForUpdate()->firstOrFail();
            $resultado[] = [
                'lote_id' => $serie->lote_id === null ? null : (int) $serie->lote_id,
                'serie_id' => (int) $serie->getKey(),
                'cantidad' => '1.000000',
                'seleccion_manual' => true,
                'seleccionado_por' => (int) $usuario->getKey(),
                'motivo_seleccion' => $motivo,
            ];
        }

        return $resultado;
    }

    private function seleccionarAutomaticamente(
        Empresa $empresa,
        Producto $producto,
        Almacen $almacen,
        BigDecimal $cantidad,
        array $saldoReservado,
        array $lotesFisicos,
    ): array {
        $resultado = ['lotes' => [], 'series' => []];
        if ($producto->controla_series) {
            $this->exigirCantidadEntera($cantidad);
            $pendiente = $cantidad;
            if ($producto->controla_lotes) {
                foreach ($lotesFisicos as $lote) {
                    if (! $pendiente->isGreaterThan('0')) {
                        break;
                    }
                    $loteId = (int) $lote->lote_id;
                    $disponibleLote = $this->cantidad((string) $lote->cantidad)
                        ->minus($saldoReservado['lotes'][$loteId] ?? BigDecimal::zero());
                    $series = $this->seriesDisponibles($empresa, $producto, $almacen, $loteId, $saldoReservado['series_ids']);
                    $capacidad = BigDecimal::of((string) min($series->count(), max(0, $disponibleLote->toScale(0, RoundingMode::Down)->toInt())));
                    $tomar = $capacidad->isLessThan($pendiente) ? $capacidad : $pendiente;
                    $cantidadTomar = $tomar->toScale(0, RoundingMode::Down)->toInt();
                    if ($cantidadTomar === 0) {
                        continue;
                    }
                    $seleccionadas = $series->take($cantidadTomar);
                    $resultado['lotes'][] = [
                        'lote_id' => $loteId,
                        'cantidad' => (string) $tomar,
                        'seleccion_manual' => false,
                        'seleccionado_por' => null,
                        'motivo_seleccion' => null,
                        'series' => $seleccionadas->map(fn (InventarioSerie $serie): array => [
                            'serie_id' => (int) $serie->getKey(),
                            'seleccion_manual' => false,
                            'seleccionado_por' => null,
                            'motivo_seleccion' => null,
                        ])->all(),
                    ];
                    $pendiente = $pendiente->minus($tomar);
                }
            } else {
                $series = $this->seriesDisponibles($empresa, $producto, $almacen, null, $saldoReservado['series_ids']);
                if ($series->count() < $cantidad->toScale(0, RoundingMode::Down)->toInt()) {
                    abort(409, 'No hay series libres suficientes para reservar en este almacén.');
                }
                $resultado['series'] = $series->take($cantidad->toScale(0, RoundingMode::Down)->toInt())
                    ->map(fn (InventarioSerie $serie): array => [
                        'lote_id' => null,
                        'serie_id' => (int) $serie->getKey(),
                        'cantidad' => '1.000000',
                        'seleccion_manual' => false,
                        'seleccionado_por' => null,
                        'motivo_seleccion' => null,
                    ])->all();
                $pendiente = BigDecimal::zero();
            }
            abort_if($pendiente->isGreaterThan('0'), 409, 'No hay lotes o series libres suficientes para reservar.');

            return $resultado;
        }

        if ($producto->controla_lotes) {
            $pendiente = $cantidad;
            foreach ($lotesFisicos as $lote) {
                if (! $pendiente->isGreaterThan('0')) {
                    break;
                }
                $loteId = (int) $lote->lote_id;
                $disponible = $this->cantidad((string) $lote->cantidad)->minus($saldoReservado['lotes'][$loteId] ?? BigDecimal::zero());
                if (! $disponible->isGreaterThan('0')) {
                    continue;
                }
                $tomar = $disponible->isLessThan($pendiente) ? $disponible : $pendiente;
                $resultado['lotes'][] = [
                    'lote_id' => $loteId,
                    'cantidad' => (string) $tomar,
                    'seleccion_manual' => false,
                    'seleccionado_por' => null,
                    'motivo_seleccion' => null,
                    'series' => [],
                ];
                $pendiente = $pendiente->minus($tomar);
            }
            abort_if($pendiente->isGreaterThan('0'), 409, 'No hay lotes vigentes y libres suficientes para reservar.');

            return $resultado;
        }

        abort(409, 'La asignación física solo aplica a productos con lotes o series.');
    }

    /** @return array<string,mixed> */
    private function saldoReservadoTrazable(Empresa $empresa, Producto $producto, Almacen $almacen): array
    {
        $filas = DB::table('inventario_reserva_asignaciones as a')
            ->join('inventario_reservas as r', function ($join): void {
                $join->on('r.empresa_id', '=', 'a.empresa_id')->on('r.id', '=', 'a.reserva_id');
            })
            ->where('a.empresa_id', $empresa->getKey())->where('a.producto_id', $producto->getKey())
            ->where('a.almacen_id', $almacen->getKey())->whereIn('r.estado', self::ESTADOS_RESERVA)
            ->orderBy('a.id')->lockForUpdate()
            ->select('a.*')->get();
        $lotes = [];
        $series = [];
        $asignado = BigDecimal::zero();
        foreach ($filas as $fila) {
            $restante = $this->restante($fila);
            if (! $restante->isGreaterThan('0')) {
                continue;
            }
            $asignado = $asignado->plus($restante);
            if ($fila->lote_id !== null) {
                $key = (int) $fila->lote_id;
                $lotes[$key] = ($lotes[$key] ?? BigDecimal::zero())->plus($restante);
            }
            if ($fila->serie_id !== null) {
                $series[] = (int) $fila->serie_id;
            }
        }

        $reservado = BigDecimal::zero();
        foreach (DB::table('inventario_reservas')->where('empresa_id', $empresa->getKey())
            ->where('almacen_id', $almacen->getKey())->where('producto_id', $producto->getKey())
            ->whereIn('estado', self::ESTADOS_RESERVA)->orderBy('id')->lockForUpdate()->get() as $fila) {
            $reservado = $reservado->plus($this->restante($fila));
        }
        abort_unless($reservado->isEqualTo($asignado), 409, 'Existen reservas sin identidades físicas asignadas para este producto. Libérelas y vuelva a reservar antes de continuar.');

        $produccionPendiente = BigDecimal::zero()->toScale(6);
        if (Schema::hasTable('reservas_materiales_produccion')) {
            $reservasProduccion = DB::table('reservas_materiales_produccion')
                ->where('empresa_id', $empresa->getKey())
                ->where('almacen_id', $almacen->getKey())
                ->where('producto_id', $producto->getKey())
                ->whereIn('estado', ['activa', 'parcial'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            foreach ($reservasProduccion as $reserva) {
                $produccionPendiente = $produccionPendiente->plus(
                    $this->cantidad((string) $reserva->cantidad_reservada)
                        ->minus($this->cantidad((string) ($reserva->cantidad_consumida ?? '0')))
                        ->minus($this->cantidad((string) ($reserva->cantidad_mermada ?? '0')))
                        ->minus($this->cantidad((string) $reserva->cantidad_liberada)),
                );
            }
        }

        if ($produccionPendiente->isGreaterThan('0')) {
            if ($producto->controla_lotes) {
                $pendiente = $produccionPendiente;
                foreach ($this->lotesFisicosDisponibles($empresa, $producto, $almacen) as $loteFisico) {
                    if (! $pendiente->isGreaterThan('0')) {
                        break;
                    }
                    $loteId = (int) $loteFisico->lote_id;
                    $saldoLote = $this->cantidad((string) $loteFisico->cantidad)
                        ->minus($lotes[$loteId] ?? BigDecimal::zero());
                    if (! $saldoLote->isGreaterThan('0')) {
                        continue;
                    }

                    if ($producto->controla_series) {
                        $seriesDisponibles = $this->seriesDisponibles($empresa, $producto, $almacen, $loteId, $series);
                        $capacidad = BigDecimal::of((string) min(
                            $seriesDisponibles->count(),
                            max(0, $saldoLote->toScale(0, RoundingMode::Down)->toInt()),
                        ));
                        $tomar = $capacidad->isLessThan($pendiente) ? $capacidad : $pendiente;
                        $tomar = $tomar->toScale(0, RoundingMode::Down);
                        if ($tomar->isGreaterThan('0')) {
                            foreach ($seriesDisponibles->take($tomar->toInt()) as $serie) {
                                $series[] = (int) $serie->getKey();
                            }
                        }
                    } else {
                        $tomar = $saldoLote->isLessThan($pendiente) ? $saldoLote : $pendiente;
                    }

                    if (! $tomar->isGreaterThan('0')) {
                        continue;
                    }
                    $lotes[$loteId] = ($lotes[$loteId] ?? BigDecimal::zero())->plus($tomar);
                    $pendiente = $pendiente->minus($tomar);
                }
                abort_if($pendiente->isGreaterThan('0'), 409, 'Las reservas de produccion exceden el saldo de lotes fisicos disponibles.');
            } elseif ($producto->controla_series) {
                $cantidadEntera = $produccionPendiente->toScale(0, RoundingMode::Down);
                abort_unless($cantidadEntera->isEqualTo($produccionPendiente), 409, 'La reserva de un producto serializado tiene una fraccion de unidad.');
                $seriesDisponibles = $this->seriesDisponibles($empresa, $producto, $almacen, null, $series);
                abort_if($seriesDisponibles->count() < $cantidadEntera->toInt(), 409, 'Las reservas de produccion exceden las series fisicas disponibles.');
                foreach ($seriesDisponibles->take($cantidadEntera->toInt()) as $serie) {
                    $series[] = (int) $serie->getKey();
                }
            } else {
                abort(409, 'La reserva trazable de produccion no coincide con la configuracion de lotes o series del producto.');
            }
        }

        return [
            'lotes' => $lotes,
            'series_ids' => array_values(array_unique($series)),
            'cantidad' => $asignado->plus($produccionPendiente),
        ];
    }

    /** @return list<object> */
    private function lotesFisicosDisponibles(Empresa $empresa, Producto $producto, Almacen $almacen): array
    {
        if (! $producto->controla_lotes) {
            return [];
        }
        $consulta = DB::table('inventario_lotes_saldos as s')
            ->join('inventario_lotes as l', function ($join): void {
                $join->on('l.empresa_id', '=', 's.empresa_id')->on('l.id', '=', 's.lote_id')->on('l.producto_id', '=', 's.producto_id');
            })
            ->where('s.empresa_id', $empresa->getKey())->where('s.almacen_id', $almacen->getKey())
            ->where('s.producto_id', $producto->getKey())->where('s.cantidad', '>', 0)
            ->where('l.estado', InventarioLote::ESTADO_DISPONIBLE);
        if ($producto->controla_vencimientos) {
            $consulta->whereNotNull('l.fecha_vencimiento')
                ->whereDate('l.fecha_vencimiento', '>=', now($empresa->zona_horaria ?: 'UTC')->toDateString())
                ->orderBy('l.fecha_vencimiento');
        } else {
            $consulta->where(fn ($query) => $query->whereNull('l.fecha_vencimiento')
                ->orWhereDate('l.fecha_vencimiento', '>=', now($empresa->zona_horaria ?: 'UTC')->toDateString()))
                ->orderBy('l.fecha_ingreso');
        }

        return $consulta->orderBy('l.id')->select('l.id as lote_id', 's.cantidad', 'l.fecha_ingreso', 'l.fecha_vencimiento')
            ->lockForUpdate()->get()->all();
    }

    private function seriesDisponibles(Empresa $empresa, Producto $producto, Almacen $almacen, ?int $loteId, array $reservadas): Collection
    {
        $consulta = InventarioSerie::query()->where('empresa_id', $empresa->getKey())
            ->where('producto_id', $producto->getKey())->where('almacen_id', $almacen->getKey())
            ->where('estado', InventarioSerie::ESTADO_DISPONIBLE);
        if ($producto->controla_lotes) {
            $consulta->where('lote_id', $loteId);
        } else {
            $consulta->whereNull('lote_id');
        }
        if ($reservadas !== []) {
            $consulta->whereNotIn('id', $reservadas);
        }

        return $consulta->orderBy('created_at')->orderBy('id')->lockForUpdate()->get();
    }

    private function validarConfiguracion(Producto $producto): void
    {
        abort_unless($producto->controla_existencias, 409, 'El producto no controla existencias.');
        abort_if($producto->controla_vencimientos && ! $producto->controla_lotes, 409, 'El control de vencimientos requiere lotes configurados.');
    }

    private function validarSaldoFisico(Empresa $empresa, Producto $producto, Almacen $almacen): void
    {
        $cantidad = DB::table('existencias_almacen')->where('empresa_id', $empresa->getKey())
            ->where('almacen_id', $almacen->getKey())->where('producto_id', $producto->getKey())->value('cantidad') ?? '0';
        $this->trazabilidad->validarSaldoFisico($empresa, $producto, $almacen, (string) $cantidad);
    }

    private function validarSeleccionManual(User $usuario, string $motivo): void
    {
        abort_unless($usuario->can('inventario.lotes.seleccion_manual'), 403, 'La selección física manual requiere inventario.lotes.seleccion_manual.');
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo_seleccion' => 'Indique el motivo de la selección manual.']);
        }
    }

    private function exigirCantidadEntera(BigDecimal $cantidad): void
    {
        if (! $cantidad->toScale(0, RoundingMode::Down)->isEqualTo($cantidad)) {
            throw ValidationException::withMessages(['cantidad' => 'Los productos serializados solo admiten cantidades enteras.']);
        }
    }

    private function exigirMismaCantidad(BigDecimal $esperada, BigDecimal $real): void
    {
        if (! $esperada->isEqualTo($real)) {
            throw ValidationException::withMessages(['lotes' => 'La suma de las asignaciones debe coincidir con la cantidad solicitada.']);
        }
    }

    private function restante(object $fila): BigDecimal
    {
        return $this->cantidad((string) $fila->cantidad_reservada)
            ->minus($this->cantidad((string) $fila->cantidad_consumida))
            ->minus($this->cantidad((string) $fila->cantidad_liberada));
    }

    private function cantidad(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(6, RoundingMode::HalfUp);
    }

    private function indiceLote(array $lotes, int $loteId): ?int
    {
        foreach ($lotes as $indice => $lote) {
            if ((int) $lote['lote_id'] === $loteId) {
                return $indice;
            }
        }

        return null;
    }

    private function combinarTrazabilidad(array $primera, array $segunda): array
    {
        return [
            'lotes' => [...$primera['lotes'], ...$segunda['lotes']],
            'series' => [...$primera['series'], ...$segunda['series']],
        ];
    }
}
