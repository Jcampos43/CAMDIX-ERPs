<?php

namespace App\Services;

use App\Models\Almacen;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\InventarioLote;
use App\Models\InventarioLoteEvento;
use App\Models\InventarioLoteSaldo;
use App\Models\InventarioSerie;
use App\Models\MovimientoInventario;
use App\Models\MovimientoInventarioLote;
use App\Models\MovimientoInventarioSerie;
use App\Models\Producto;
use App\Models\TrasladoInventario;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Persiste la identidad física dentro de la misma transacción que el saldo general y el kardex.
 * El llamador debe haber bloqueado la empresa, el producto y la existencia agregada.
 */
class TrazabilidadInventarioService
{
    private const ESCALA = 6;

    public function __construct(private readonly LiberarReservasLoteService $liberadorReservas) {}

    public function validarSaldoFisico(Empresa $empresa, Producto $producto, Almacen $almacen, string $cantidadAgregada): void
    {
        $esperada = $this->cantidad($cantidadAgregada);

        if ($producto->controla_lotes) {
            $cantidadLotes = $this->cantidad((string) InventarioLoteSaldo::query()
                ->where('empresa_id', $empresa->getKey())
                ->where('almacen_id', $almacen->getKey())
                ->where('producto_id', $producto->getKey())
                ->sum('cantidad'));
            if (! $cantidadLotes->isEqualTo($esperada)) {
                abort(409, 'El saldo general no coincide con la suma física de los lotes. Revise la trazabilidad antes de continuar.');
            }
        }

        if ($producto->controla_series) {
            $cantidadSeries = (int) InventarioSerie::query()
                ->where('empresa_id', $empresa->getKey())
                ->where('almacen_id', $almacen->getKey())
                ->where('producto_id', $producto->getKey())
                ->whereIn('estado', [InventarioSerie::ESTADO_DISPONIBLE, InventarioSerie::ESTADO_CUARENTENA])
                ->count();
            if (! BigDecimal::of($cantidadSeries)->isEqualTo($esperada)) {
                abort(409, 'El saldo general no coincide con los números de serie en el almacén. Revise la trazabilidad antes de continuar.');
            }
        }

        if ($producto->controla_lotes && $producto->controla_series) {
            $saldosPorLote = InventarioLoteSaldo::query()
                ->where('empresa_id', $empresa->getKey())
                ->where('almacen_id', $almacen->getKey())
                ->where('producto_id', $producto->getKey())
                ->pluck('cantidad', 'lote_id');

            $consultaSeries = InventarioSerie::query()
                ->where('empresa_id', $empresa->getKey())
                ->where('almacen_id', $almacen->getKey())
                ->where('producto_id', $producto->getKey())
                ->whereIn('estado', [InventarioSerie::ESTADO_DISPONIBLE, InventarioSerie::ESTADO_CUARENTENA]);

            abort_if(
                (clone $consultaSeries)->whereNull('lote_id')->exists(),
                409,
                'Un producto controlado por lotes y series tiene números de serie sin lote asignado.'
            );

            $seriesPorLote = $consultaSeries
                ->select('lote_id')
                ->selectRaw('COUNT(*) AS cantidad')
                ->groupBy('lote_id')
                ->get()
                ->keyBy(fn (InventarioSerie $serie): string => (string) $serie->lote_id);

            foreach ($saldosPorLote->keys()->merge($seriesPorLote->keys())->unique() as $loteId) {
                $saldoLote = $this->cantidad((string) $saldosPorLote->get($loteId, '0'));
                $cantidadSeriesLote = BigDecimal::of((string) ($seriesPorLote->get($loteId)?->cantidad ?? '0'));
                if (! $saldoLote->isEqualTo($cantidadSeriesLote)) {
                    abort(409, 'El saldo de un lote no coincide con sus números de serie en el almacén. Revise la trazabilidad antes de continuar.');
                }
            }
        }
    }

    /** @param array<string, mixed> $datos */
    public function registrarEntrada(
        Empresa $empresa,
        Producto $producto,
        Almacen $almacen,
        MovimientoInventario $movimiento,
        string $cantidadTexto,
        array $datos,
        User $usuario,
        bool $permitirSeriesExistentes = false,
        bool $permitirReingresoLoteBaja = false,
        bool $permitirSeriesEnTransito = false,
    ): void {
        $cantidad = $this->cantidad($cantidadTexto);
        $asignacionesLotes = [];
        $lotesEntrada = $datos['asignaciones_lotes'] ?? $datos['lotes'] ?? [];

        if ($producto->controla_lotes) {
            if (! is_array($lotesEntrada) || $lotesEntrada === []) {
                $this->error('lotes', 'Indique los lotes que componen la cantidad recibida.');
            }

            $sumaLotes = BigDecimal::zero()->toScale(self::ESCALA);
            foreach ($lotesEntrada as $indice => $fila) {
                $cantidadLote = $this->cantidad((string) ($fila['cantidad'] ?? '0'));
                if (! $cantidadLote->isGreaterThan('0')) {
                    $this->error("lotes.{$indice}.cantidad", 'La cantidad del lote debe ser mayor que cero.');
                }

                $lote = $this->resolverLoteEntrada($empresa, $producto, $fila, $usuario, $permitirReingresoLoteBaja);
                $sumaLotes = $sumaLotes->plus($cantidadLote);
                $this->aumentarSaldoLote($empresa, $almacen, $producto, $lote, $cantidadLote);
                $asignacionesLotes[] = ['lote_id' => (int) $lote->getKey(), 'cantidad' => $cantidadLote];

                $origen = $fila['movimiento_origen_id'] ?? null;
                $this->registrarMovimientoLote(
                    $empresa,
                    $almacen,
                    $producto,
                    $movimiento,
                    $lote,
                    'entrada',
                    $cantidadLote,
                    false,
                    null,
                    null,
                    $origen === null ? null : (int) $origen,
                );
            }

            $this->exigirMismaCantidad($cantidad, $sumaLotes, 'lotes');
        } elseif ($lotesEntrada !== []) {
            $this->error('lotes', 'Este producto no controla lotes.');
        }

        $seriesEntrada = $datos['series'] ?? [];
        if ($producto->controla_series) {
            if ($producto->controla_lotes && $seriesEntrada !== []) {
                $this->error('series', 'Cuando se controlan lotes y series, indique las series dentro de cada lote.');
            }
            $seriesPorLote = $producto->controla_lotes
                ? collect($lotesEntrada)->flatMap(function (array $fila, int $indice) use ($asignacionesLotes): array {
                    $asignacion = $asignacionesLotes[$indice];

                    return collect($fila['series'] ?? [])->map(fn ($serie): array => [
                        'serie_id' => is_array($serie) ? ($serie['serie_id'] ?? null) : null,
                        'numero_serie' => is_array($serie) ? ($serie['numero_serie'] ?? null) : $serie,
                        'lote_id' => $asignacion['lote_id'],
                        'movimiento_origen_id' => is_array($serie) ? ($serie['movimiento_origen_id'] ?? null) : null,
                    ])->all();
                })->all()
                : collect($seriesEntrada)->map(fn ($serie): array => is_array($serie)
                    ? $serie
                    : ['numero_serie' => $serie])->all();

            $this->validarCantidadEntera($cantidad, 'cantidad');
            if (count($seriesPorLote) !== (int) $cantidad->toScale(0, RoundingMode::Down)->toInt()) {
                $this->error('series', 'Debe registrar un número de serie distinto por cada unidad.');
            }

            if ($producto->controla_lotes) {
                foreach ($asignacionesLotes as $indice => $asignacion) {
                    $this->validarCantidadEntera($asignacion['cantidad'], "lotes.{$indice}.cantidad");
                    $esperadas = (int) $asignacion['cantidad']->toScale(0, RoundingMode::Down)->toInt();
                    $seriesDeLote = collect($seriesPorLote)->where('lote_id', $asignacion['lote_id'])->count();
                    if ($seriesDeLote !== $esperadas) {
                        $this->error("lotes.{$indice}.series", 'La cantidad de series debe coincidir con las unidades enteras del lote.');
                    }
                }
            }

            foreach ($seriesPorLote as $indice => $fila) {
                $this->registrarSerieEntrada(
                    $empresa,
                    $producto,
                    $almacen,
                    $movimiento,
                    $fila,
                    $usuario,
                    $permitirSeriesExistentes,
                    $permitirSeriesEnTransito,
                    $indice,
                );
            }
        } elseif ($seriesEntrada !== [] || ($datos['asignaciones_series'] ?? []) !== [] || ($producto->controla_lotes && collect($lotesEntrada)->contains(fn (array $fila): bool => ($fila['series'] ?? []) !== []))) {
            $this->error('series', 'Este producto no controla números de serie.');
        }
    }

    /** @param array<string, mixed> $datos
     * @return array{lotes: list<array{lote_id:int,cantidad:string}>, series: list<int>}
     */
    public function registrarSalida(
        Empresa $empresa,
        Producto $producto,
        Almacen $almacen,
        MovimientoInventario $movimiento,
        string $cantidadTexto,
        array $datos,
        User $usuario,
        bool $marcarSeriesFaltantes = false,
    ): array {
        $cantidad = $this->cantidad($cantidadTexto);
        $manual = array_key_exists('lotes', $datos) && $datos['lotes'] !== [];
        $asignacionesInternas = array_key_exists('asignaciones_lotes', $datos) && $datos['asignaciones_lotes'] !== [];
        $asignacionesLotes = [];

        if ($producto->controla_lotes) {
            if ($manual && $asignacionesInternas) {
                $this->error('lotes', 'No se pueden combinar asignaciones internas y selecciones del cliente.');
            } elseif ($asignacionesInternas) {
                $solicitados = $datos['asignaciones_lotes'];
            } elseif ($manual) {
                if (! $usuario->can('inventario.lotes.seleccion_manual')) {
                    abort(403, 'No tiene permiso para seleccionar lotes manualmente.');
                }
                if (blank($datos['motivo_seleccion_lote'] ?? null)) {
                    $this->error('motivo_seleccion_lote', 'Indique el motivo de la selección manual.');
                }
                $solicitados = $datos['lotes'];
            } else {
                $solicitados = $this->seleccionarAutomaticamente($empresa, $producto, $almacen, $cantidad);
            }

            $suma = BigDecimal::zero()->toScale(self::ESCALA);
            foreach ($solicitados as $indice => $fila) {
                $cantidadLote = $this->cantidad((string) ($fila['cantidad'] ?? '0'));
                if (! $cantidadLote->isGreaterThan('0')) {
                    $this->error("lotes.{$indice}.cantidad", 'La cantidad del lote debe ser mayor que cero.');
                }
                $lote = $empresa->lotesInventario()
                    ->where('producto_id', $producto->getKey())
                    ->whereKey($fila['lote_id'] ?? 0)
                    ->lockForUpdate()
                    ->firstOrFail();
                if (! ($fila['permitir_lote_bloqueado'] ?? false)) {
                    $this->validarLoteDisponible($empresa, $lote);
                }

                $loteSaldo = InventarioLoteSaldo::query()
                    ->where('empresa_id', $empresa->getKey())
                    ->where('almacen_id', $almacen->getKey())
                    ->where('producto_id', $producto->getKey())
                    ->where('lote_id', $lote->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($loteSaldo === null || $this->cantidad((string) $loteSaldo->cantidad)->isLessThan($cantidadLote)) {
                    abort(409, 'El lote seleccionado no tiene cantidad disponible suficiente.');
                }

                $loteSaldo->forceFill([
                    'cantidad' => (string) $this->cantidad((string) $loteSaldo->cantidad)->minus($cantidadLote),
                ])->save();
                $suma = $suma->plus($cantidadLote);
                $asignacionesLotes[] = [
                    'lote_id' => (int) $lote->getKey(),
                    'cantidad' => $cantidadLote,
                    'series' => $fila['series'] ?? [],
                ];

                $seleccionManual = $manual || (bool) ($fila['seleccion_manual'] ?? false);

                $this->registrarMovimientoLote(
                    $empresa,
                    $almacen,
                    $producto,
                    $movimiento,
                    $lote,
                    'salida',
                    $cantidadLote,
                    $seleccionManual,
                    $fila['seleccionado_por'] ?? ($manual ? (int) $usuario->getKey() : null),
                    $fila['motivo_seleccion'] ?? ($manual ? (string) $datos['motivo_seleccion_lote'] : null),
                    isset($fila['movimiento_origen_id'])
                        ? (int) $fila['movimiento_origen_id']
                        : (isset($datos['movimiento_origen_id']) ? (int) $datos['movimiento_origen_id'] : null),
                );
            }
            $this->exigirMismaCantidad($cantidad, $suma, 'lotes');
        } elseif ($manual || ($datos['lotes'] ?? []) !== [] || ($datos['asignaciones_lotes'] ?? []) !== []) {
            $this->error('lotes', 'Este producto no controla lotes.');
        }

        $seriesSeleccionadas = [];
        if ($producto->controla_series) {
            $this->validarCantidadEntera($cantidad, 'cantidad');
            $porLote = $producto->controla_lotes ? $asignacionesLotes : [[
                'lote_id' => null,
                'cantidad' => $cantidad,
                'series' => $datos['asignaciones_series'] ?? [],
            ]];
            foreach ($porLote as $asignacion) {
                $cantidadSeries = (int) $asignacion['cantidad']->toScale(0, RoundingMode::Down)->toInt();
                $asignadas = $asignacion['series'] ?? [];
                if (count($asignadas) > 0) {
                    if (count($asignadas) !== $cantidadSeries
                        || count(array_unique(array_column($asignadas, 'serie_id'))) !== count($asignadas)) {
                        $this->error('series', 'La asignación debe identificar una serie disponible por unidad.');
                    }
                    $series = collect($asignadas)->map(function (array $fila) use ($empresa, $producto, $almacen, $asignacion): InventarioSerie {
                        $consulta = $empresa->seriesInventario()
                            ->where('producto_id', $producto->getKey())
                            ->whereKey($fila['serie_id'] ?? 0)
                            ->where('almacen_id', $almacen->getKey());
                        if ($fila['permitir_series_bloqueadas'] ?? false) {
                            $consulta->whereIn('estado', [InventarioSerie::ESTADO_DISPONIBLE, InventarioSerie::ESTADO_CUARENTENA]);
                        } else {
                            $consulta->where('estado', InventarioSerie::ESTADO_DISPONIBLE);
                        }
                        if ($producto->controla_lotes) {
                            $consulta->where('lote_id', $asignacion['lote_id']);
                        }

                        return $consulta->lockForUpdate()->firstOrFail();
                    });
                } else {
                    $consulta = InventarioSerie::query()
                        ->where('empresa_id', $empresa->getKey())
                        ->where('producto_id', $producto->getKey())
                        ->where('almacen_id', $almacen->getKey())
                        ->where('estado', InventarioSerie::ESTADO_DISPONIBLE);
                    if ($producto->controla_lotes) {
                        $consulta->where('lote_id', $asignacion['lote_id']);
                    }

                    $series = $consulta->orderBy('created_at')->orderBy('id')
                        ->lockForUpdate()
                        ->limit($cantidadSeries)
                        ->get();
                }

                if ($series->count() !== $cantidadSeries) {
                    abort(409, 'No hay números de serie disponibles suficientes para la salida.');
                }

                foreach ($series as $serie) {
                    $filaSerie = collect($asignadas)->firstWhere('serie_id', (int) $serie->getKey()) ?? [];
                    $serie->forceFill([
                        'estado' => $marcarSeriesFaltantes
                            ? InventarioSerie::ESTADO_FALTANTE
                            : (str_contains($movimiento->tipo, 'transferencia_en_transito')
                                ? InventarioSerie::ESTADO_EN_TRANSITO
                                : (str_contains($movimiento->tipo, 'baja_lote')
                            ? InventarioSerie::ESTADO_BAJA
                            : (str_contains($movimiento->tipo, 'devolucion_compra')
                                ? InventarioSerie::ESTADO_DEVUELTA_PROVEEDOR
                                : (str_contains($movimiento->tipo, 'produccion') ? 'consumida' : InventarioSerie::ESTADO_DESPACHADA)))),
                        'almacen_id' => null,
                    ])->save();
                    $this->registrarMovimientoSerie(
                        $empresa,
                        $almacen,
                        $producto,
                        $movimiento,
                        $serie,
                        'salida',
                        isset($filaSerie['movimiento_origen_id'])
                            ? (int) $filaSerie['movimiento_origen_id']
                            : (isset($datos['movimiento_origen_id']) ? (int) $datos['movimiento_origen_id'] : null),
                        (bool) ($filaSerie['seleccion_manual'] ?? false),
                        isset($filaSerie['seleccionado_por']) ? (int) $filaSerie['seleccionado_por'] : null,
                        isset($filaSerie['motivo_seleccion']) ? (string) $filaSerie['motivo_seleccion'] : null,
                    );
                    $seriesSeleccionadas[] = (int) $serie->getKey();
                }
            }
        }

        return [
            'lotes' => array_map(fn (array $fila): array => [
                'lote_id' => $fila['lote_id'],
                'cantidad' => (string) $fila['cantidad'],
            ], $asignacionesLotes),
            'series' => $seriesSeleccionadas,
        ];
    }

    /** @return array{lotes: list<array{lote_id:int,cantidad:string}>, series: list<array{serie_id:int,lote_id:?int}>} */
    public function asignacionesDe(MovimientoInventario $movimiento): array
    {
        return [
            'lotes' => $movimiento->asignacionesLotes()->orderBy('id')->get()
                ->map(fn (MovimientoInventarioLote $fila): array => [
                    'lote_id' => (int) $fila->lote_id,
                    'cantidad' => (string) $fila->cantidad,
                ])->all(),
            'series' => $movimiento->asignacionesSeries()
                ->with('serie:id,lote_id')
                ->orderBy('id')
                ->get()
                ->map(fn (MovimientoInventarioSerie $fila): array => [
                    'serie_id' => (int) $fila->serie_id,
                    'lote_id' => $fila->serie?->lote_id === null ? null : (int) $fila->serie->lote_id,
                ])->all(),
        ];
    }

    /**
     * Resuelve una devolución únicamente desde la identidad documentada en su movimiento fuente.
     * Los lotes se pueden inferir solo cuando queda un único lote posible; las series siempre
     * requieren identificar cada unidad física devuelta.
     *
     * @param  list<array{lote_id:int,cantidad:string}>  $lotesSolicitados
     * @param  list<int>  $seriesSolicitadas
     * @return array{asignaciones_lotes:list<array<string,mixed>>,asignaciones_series:list<array<string,mixed>>}
     */
    public function prepararAsignacionesDevolucion(
        Empresa $empresa,
        Producto $producto,
        MovimientoInventario $movimientoOrigen,
        string $cantidadTexto,
        array $lotesSolicitados,
        array $seriesSolicitadas,
        ?string $motivoSeleccion,
        User $usuario,
        bool $devolucionCliente,
    ): array {
        abort_unless(
            (int) $movimientoOrigen->empresa_id === (int) $empresa->getKey()
                && (int) $movimientoOrigen->producto_id === (int) $producto->getKey(),
            409,
            'El movimiento origen no corresponde al producto y empresa de la devolución.'
        );

        $cantidad = $this->cantidad($cantidadTexto);
        $sentidoOrigen = $devolucionCliente ? 'salida' : 'entrada';
        $sentidoRetorno = $devolucionCliente ? 'entrada' : 'salida';
        $asignacionesLotes = [];
        $asignacionesSeries = [];
        $origenLotes = $movimientoOrigen->asignacionesLotes()->where('sentido', $sentidoOrigen)->orderBy('id')->get();
        $origenSeries = $movimientoOrigen->asignacionesSeries()->where('sentido', $sentidoOrigen)->with('serie:id,lote_id')->orderBy('id')->get();

        if ($producto->controla_lotes) {
            if ($origenLotes->isEmpty()) {
                abort(409, 'El movimiento histórico no contiene trazabilidad de lotes; no se puede inventar una asignación para la devolución.');
            }

            $devolucionesLote = MovimientoInventarioLote::query()
                ->where('empresa_id', $empresa->getKey())
                ->where('movimiento_origen_id', $movimientoOrigen->getKey())
                ->where('sentido', $sentidoRetorno)
                ->get();
            $idsDevolucionesLote = $devolucionesLote->pluck('movimiento_id')->unique()->values();
            $reversionesLote = $idsDevolucionesLote->isEmpty()
                ? collect()
                : MovimientoInventarioLote::query()
                    ->where('empresa_id', $empresa->getKey())
                    ->whereIn('movimiento_origen_id', $idsDevolucionesLote)
                    ->where('sentido', $sentidoOrigen)
                    ->get();

            $usadoPorLote = [];
            foreach ($devolucionesLote as $fila) {
                $id = (int) $fila->lote_id;
                $usadoPorLote[$id] = ($usadoPorLote[$id] ?? BigDecimal::zero()->toScale(self::ESCALA))
                    ->plus($this->cantidad((string) $fila->cantidad));
            }
            foreach ($reversionesLote as $fila) {
                $id = (int) $fila->lote_id;
                $usadoPorLote[$id] = ($usadoPorLote[$id] ?? BigDecimal::zero()->toScale(self::ESCALA))
                    ->minus($this->cantidad((string) $fila->cantidad));
            }

            $disponiblePorLote = [];
            foreach ($origenLotes as $fila) {
                $id = (int) $fila->lote_id;
                $disponible = $this->cantidad((string) $fila->cantidad)
                    ->minus($usadoPorLote[$id] ?? BigDecimal::zero()->toScale(self::ESCALA));
                if ($disponible->isGreaterThan('0')) {
                    $disponiblePorLote[$id] = $disponible;
                }
            }

            if ($lotesSolicitados !== []) {
                abort_unless($usuario->can('inventario.lotes.seleccion_manual'), 403, 'No tiene permiso para identificar manualmente el lote de una devolución.');
                if (blank($motivoSeleccion)) {
                    $this->error('detalles.lotes', 'Indique el motivo de la selección manual del lote.');
                }
                $vistos = [];
                foreach ($lotesSolicitados as $indice => $fila) {
                    $id = (int) $fila['lote_id'];
                    if (isset($vistos[$id]) || ! isset($disponiblePorLote[$id])) {
                        $this->error("detalles.lotes.{$indice}.lote_id", 'El lote no pertenece al origen o ya fue devuelto en su totalidad.');
                    }
                    $vistos[$id] = true;
                    $cantidadLote = $this->cantidad((string) $fila['cantidad']);
                    if (! $cantidadLote->isGreaterThan('0') || $cantidadLote->isGreaterThan($disponiblePorLote[$id])) {
                        $this->error("detalles.lotes.{$indice}.cantidad", 'La cantidad supera el saldo retornable de este lote origen.');
                    }
                    $asignacionesLotes[] = [
                        'lote_id' => $id,
                        'cantidad' => (string) $cantidadLote,
                        'movimiento_origen_id' => (int) $movimientoOrigen->getKey(),
                        'seleccion_manual' => true,
                        'seleccionado_por' => (int) $usuario->getKey(),
                        'motivo_seleccion' => $motivoSeleccion,
                    ];
                }
            } else {
                if (count($disponiblePorLote) !== 1) {
                    $this->error('detalles.lotes', 'Seleccione el lote físico devuelto; el origen contiene varios lotes disponibles.');
                }
                $id = (int) array_key_first($disponiblePorLote);
                if ($cantidad->isGreaterThan($disponiblePorLote[$id])) {
                    $this->error('detalles.lotes', 'La cantidad supera el saldo retornable del lote de origen.');
                }
                $asignacionesLotes[] = [
                    'lote_id' => $id,
                    'cantidad' => (string) $cantidad,
                    'movimiento_origen_id' => (int) $movimientoOrigen->getKey(),
                    'seleccion_manual' => false,
                    'seleccionado_por' => null,
                    'motivo_seleccion' => null,
                ];
            }

            $sumaAsignada = array_reduce(
                $asignacionesLotes,
                fn (BigDecimal $total, array $fila): BigDecimal => $total->plus($this->cantidad((string) $fila['cantidad'])),
                BigDecimal::zero()->toScale(self::ESCALA),
            );
            $this->exigirMismaCantidad($cantidad, $sumaAsignada, 'detalles.lotes');
        } elseif ($lotesSolicitados !== []) {
            $this->error('detalles.lotes', 'El producto no controla lotes.');
        }

        if ($producto->controla_series) {
            $this->validarCantidadEntera($cantidad, 'detalles.cantidad');
            if ($origenSeries->isEmpty()) {
                abort(409, 'El movimiento origen no contiene números de serie; no se puede inventar trazabilidad para la devolución.');
            }
            if (count($seriesSolicitadas) !== (int) $cantidad->toScale(0, RoundingMode::Down)->toInt()
                || count(array_unique($seriesSolicitadas)) !== count($seriesSolicitadas)) {
                $this->error('detalles.series', 'Indique un número de serie de origen por cada unidad devuelta, sin duplicados.');
            }

            $retornosSerie = MovimientoInventarioSerie::query()
                ->where('empresa_id', $empresa->getKey())
                ->where('movimiento_origen_id', $movimientoOrigen->getKey())
                ->where('sentido', $sentidoRetorno)
                ->get();
            $idsRetornos = $retornosSerie->pluck('movimiento_id')->unique()->values();
            $reversionesSerie = $idsRetornos->isEmpty()
                ? collect()
                : MovimientoInventarioSerie::query()
                    ->where('empresa_id', $empresa->getKey())
                    ->whereIn('movimiento_origen_id', $idsRetornos)
                    ->where('sentido', $sentidoOrigen)
                    ->get();
            $devueltasActivas = $retornosSerie->pluck('serie_id')->map(fn ($id): int => (int) $id)->all();
            $revertidas = $reversionesSerie->pluck('serie_id')->map(fn ($id): int => (int) $id)->all();
            $disponibles = array_values(array_diff($devueltasActivas, $revertidas));
            $idsOrigen = $origenSeries->pluck('serie_id')->map(fn ($id): int => (int) $id)->all();
            $seriesPorId = $origenSeries->keyBy(fn ($fila): int => (int) $fila->serie_id);

            foreach ($seriesSolicitadas as $serieId) {
                $serieId = (int) $serieId;
                if (! in_array($serieId, $idsOrigen, true) || in_array($serieId, $disponibles, true)) {
                    $this->error('detalles.series', 'Una serie no pertenece al movimiento origen o ya fue devuelta.');
                }
                $filaOrigen = $seriesPorId->get($serieId);
                $asignacionSerie = [
                    'serie_id' => $serieId,
                    'lote_id' => $filaOrigen?->serie?->lote_id === null ? null : (int) $filaOrigen->serie->lote_id,
                    'movimiento_origen_id' => (int) $movimientoOrigen->getKey(),
                ];
                if ($producto->controla_lotes) {
                    $indiceLote = array_search($asignacionSerie['lote_id'], array_column($asignacionesLotes, 'lote_id'), true);
                    if ($indiceLote === false) {
                        $this->error('detalles.series', 'La serie elegida no pertenece al lote indicado para la devolución.');
                    }
                    $asignacionesLotes[$indiceLote]['series'][] = $asignacionSerie;
                } else {
                    $asignacionesSeries[] = $asignacionSerie;
                }
            }

            if ($producto->controla_lotes) {
                foreach ($asignacionesLotes as $indice => $fila) {
                    $this->validarCantidadEntera($this->cantidad((string) $fila['cantidad']), "detalles.lotes.{$indice}.cantidad");
                    $esperadas = (int) $this->cantidad((string) $fila['cantidad'])->toScale(0, RoundingMode::Down)->toInt();
                    if (count($fila['series'] ?? []) !== $esperadas) {
                        $this->error("detalles.lotes.{$indice}.series", 'Las series deben coincidir con las unidades devueltas de cada lote.');
                    }
                }
            }
        } elseif ($seriesSolicitadas !== []) {
            $this->error('detalles.series', 'El producto no controla números de serie.');
        }

        return ['asignaciones_lotes' => $asignacionesLotes, 'asignaciones_series' => $asignacionesSeries];
    }

    /**
     * Prepara la asignación inversa de una devolución desde el movimiento que se compensa.
     * Nunca vuelve a elegir FEFO/FIFO para una reversión.
     *
     * @return array{asignaciones_lotes:list<array<string,mixed>>,asignaciones_series:list<array<string,mixed>>,series:list<array<string,mixed>>}
     */
    public function asignacionesParaReversion(MovimientoInventario $movimiento, bool $permitirLoteBloqueado = false): array
    {
        $asignaciones = $this->asignacionesDe($movimiento);
        $seriesPorLote = collect($asignaciones['series'])->filter(fn (array $fila): bool => $fila['lote_id'] !== null)->groupBy('lote_id');
        $lotes = collect($asignaciones['lotes'])->map(fn (array $fila): array => [
            'lote_id' => $fila['lote_id'],
            'cantidad' => $fila['cantidad'],
            'movimiento_origen_id' => (int) $movimiento->getKey(),
            'permitir_lote_bloqueado' => $permitirLoteBloqueado,
            'series' => $seriesPorLote->get($fila['lote_id'], collect())->map(fn (array $serie): array => [
                'serie_id' => $serie['serie_id'],
                'movimiento_origen_id' => (int) $movimiento->getKey(),
            ])->all(),
        ])->all();
        $series = collect($asignaciones['series'])->filter(fn (array $fila): bool => $fila['lote_id'] === null)
            ->map(fn (array $serie): array => [
                'serie_id' => $serie['serie_id'],
                'movimiento_origen_id' => (int) $movimiento->getKey(),
            ])->all();

        return [
            'asignaciones_lotes' => $lotes,
            'asignaciones_series' => $series,
            'series' => $series,
        ];
    }

    public function cambiarEstadoLote(Empresa $empresa, User $usuario, int $loteId, string $estado, string $motivo): InventarioLote
    {
        return DB::transaction(function () use ($empresa, $usuario, $loteId, $estado, $motivo): InventarioLote {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite cambios de inventario.');
            $membresia = EmpresaUsuario::query()->where('empresa_id', $bloqueada->getKey())
                ->where('user_id', $usuario->getKey())->lockForUpdate()->first();
            abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');

            abort_unless(in_array($estado, [InventarioLote::ESTADO_DISPONIBLE, InventarioLote::ESTADO_CUARENTENA], true), 422);
            $lote = $bloqueada->lotesInventario()->whereKey($loteId)->lockForUpdate()->firstOrFail();
            abort_if($lote->estado === InventarioLote::ESTADO_BAJA, 409, 'Un lote dado de baja requiere el flujo de recuperación autorizado.');

            $zona = $bloqueada->zona_horaria ?: 'UTC';
            if ($estado === InventarioLote::ESTADO_DISPONIBLE && $lote->fecha_vencimiento !== null
                && CarbonImmutable::parse($lote->fecha_vencimiento->format('Y-m-d'), $zona)->startOfDay()
                    ->lt(CarbonImmutable::parse(now($zona)->toDateString(), $zona)->startOfDay())) {
                abort(409, 'No se puede liberar un lote vencido de cuarentena.');
            }

            if ($lote->estado === $estado) {
                return $lote->load('producto');
            }

            $anterior = $lote->estado;
            $lote->forceFill(['estado' => $estado])->save();
            InventarioSerie::query()->where('empresa_id', $bloqueada->getKey())
                ->where('producto_id', $lote->producto_id)
                ->where('lote_id', $lote->getKey())
                ->where('estado', $anterior === InventarioLote::ESTADO_CUARENTENA
                    ? InventarioSerie::ESTADO_CUARENTENA
                    : InventarioSerie::ESTADO_DISPONIBLE)
                ->update(['estado' => $estado]);
            $this->registrarEventoLote($bloqueada, $lote, $usuario, 'cambio_estado', $anterior, $estado, $motivo);

            return $lote->load('producto');
        });
    }

    /** @param list<int> $dias */
    public function actualizarAlertasVencimiento(Empresa $empresa, User $usuario, array $dias): array
    {
        return DB::transaction(function () use ($empresa, $usuario, $dias): array {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa activa no admite cambios de inventario.');
            $membresia = EmpresaUsuario::query()->where('empresa_id', $bloqueada->getKey())
                ->where('user_id', $usuario->getKey())->lockForUpdate()->first();
            abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');

            $dias = array_values(array_unique(array_map('intval', $dias)));
            sort($dias);
            $bloqueada->alertasVencimientoInventario()->update(['activo' => false]);
            foreach ($dias as $anticipacion) {
                $bloqueada->alertasVencimientoInventario()->updateOrCreate(
                    ['dias_anticipacion' => $anticipacion],
                    ['activo' => true],
                );
            }

            return $bloqueada->alertasVencimientoInventario()->where('activo', true)->orderBy('dias_anticipacion')
                ->pluck('dias_anticipacion')->map(fn ($valor): int => (int) $valor)->all();
        });
    }

    public function registrarEventoBajaLote(
        Empresa $empresa,
        InventarioLote $lote,
        User $usuario,
        MovimientoInventario $movimiento,
        string $motivo,
    ): InventarioLote {
        $saldoRestante = InventarioLoteSaldo::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('lote_id', $lote->getKey())
            ->sum('cantidad');
        $cantidadRestante = $this->cantidad((string) $saldoRestante);
        $estadoAnterior = $lote->estado;
        $estadoPosterior = $cantidadRestante->isZero() ? InventarioLote::ESTADO_BAJA : $estadoAnterior;

        if ($estadoPosterior === InventarioLote::ESTADO_BAJA && $this->loteTieneCantidadPendienteEnTransito($empresa, $lote)) {
            abort(409, 'No se puede dar de baja el lote mientras tenga unidades pendientes de recibir en un traslado.');
        }

        if ($estadoPosterior !== $estadoAnterior) {
            $lote->forceFill(['estado' => $estadoPosterior])->save();
        }

        $this->registrarEventoLote(
            $empresa,
            $lote,
            $usuario,
            $cantidadRestante->isZero() ? 'baja_total' : 'baja_parcial',
            $estadoAnterior,
            $estadoPosterior,
            $motivo,
            (int) $movimiento->getKey(),
        );

        return $lote->fresh();
    }

    private function loteTieneCantidadPendienteEnTransito(Empresa $empresa, InventarioLote $lote): bool
    {
        if (! Schema::hasTable('traslados_inventario') || ! Schema::hasTable('traslados_inventario_recepciones')) {
            return false;
        }

        $cantidadesRecibidas = DB::table('movimiento_inventario_lotes as entrada')
            ->join('traslados_inventario_recepciones as recepcion', function ($join): void {
                $join->on('recepcion.empresa_id', '=', 'entrada.empresa_id')
                    ->on('recepcion.movimiento_id', '=', 'entrada.movimiento_id');
            })
            ->where('entrada.sentido', 'entrada')
            ->select('entrada.empresa_id', 'entrada.movimiento_origen_id', 'entrada.lote_id')
            ->selectRaw('SUM(entrada.cantidad) as cantidad_recibida')
            ->groupBy('entrada.empresa_id', 'entrada.movimiento_origen_id', 'entrada.lote_id');

        return DB::table('movimiento_inventario_lotes as salida')
            ->join('traslados_inventario as traslado', function ($join): void {
                $join->on('traslado.empresa_id', '=', 'salida.empresa_id')
                    ->on('traslado.movimiento_salida_id', '=', 'salida.movimiento_id');
            })
            ->leftJoinSub($cantidadesRecibidas, 'recibidas', function ($join): void {
                $join->on('recibidas.empresa_id', '=', 'salida.empresa_id')
                    ->on('recibidas.movimiento_origen_id', '=', 'salida.movimiento_id')
                    ->on('recibidas.lote_id', '=', 'salida.lote_id');
            })
            ->where('salida.empresa_id', $empresa->getKey())
            ->where('salida.lote_id', $lote->getKey())
            ->where('salida.sentido', 'salida')
            ->whereIn('traslado.estado', [TrasladoInventario::ESTADO_EN_TRANSITO, TrasladoInventario::ESTADO_RECIBIDO_PARCIAL])
            ->whereColumn('traslado.cantidad_recibida', '<', 'traslado.cantidad_enviada')
            ->whereRaw('salida.cantidad > COALESCE(recibidas.cantidad_recibida, 0)')
            ->exists();
    }

    /** @param array{lotes?:array,series?:array} $asignaciones */
    public function registrarEntradaDeTransferencia(
        Empresa $empresa,
        Producto $producto,
        Almacen $almacen,
        MovimientoInventario $movimiento,
        array $asignaciones,
        User $usuario,
        int $movimientoOrigenId,
    ): void {
        $seriesPorLote = collect($asignaciones['series'] ?? [])
            ->filter(fn (array $serie): bool => $serie['lote_id'] !== null)
            ->groupBy('lote_id');
        $lotes = collect($asignaciones['lotes'] ?? [])->map(fn (array $fila): array => [
            'lote_id' => $fila['lote_id'],
            'cantidad' => $fila['cantidad'],
            'movimiento_origen_id' => $movimientoOrigenId,
            'series' => $seriesPorLote->get($fila['lote_id'], collect())->map(fn (array $serie): array => [
                'serie_id' => $serie['serie_id'],
                'movimiento_origen_id' => $movimientoOrigenId,
            ])->all(),
        ])->all();
        $series = collect($asignaciones['series'] ?? [])
            ->filter(fn (array $serie): bool => $serie['lote_id'] === null)
            ->map(fn (array $serie): array => [
                'serie_id' => $serie['serie_id'],
                'movimiento_origen_id' => $movimientoOrigenId,
            ])->all();

        $this->registrarEntrada(
            $empresa,
            $producto,
            $almacen,
            $movimiento,
            (string) $movimiento->cantidad,
            ['asignaciones_lotes' => $lotes, 'series' => $series],
            $usuario,
            true,
        );
    }

    /** @param array<string, mixed> $fila */
    private function resolverLoteEntrada(
        Empresa $empresa,
        Producto $producto,
        array $fila,
        User $usuario,
        bool $permitirReingresoLoteBaja = false,
    ): InventarioLote {
        $lote = isset($fila['lote_id'])
            ? $empresa->lotesInventario()->where('producto_id', $producto->getKey())->whereKey($fila['lote_id'])->lockForUpdate()->firstOrFail()
            : null;
        $codigo = $fila['codigo_lote'] ?? null;

        if ($lote === null && (! is_string($codigo) || trim($codigo) === '')) {
            $this->error('lotes.codigo_lote', 'El código de lote es obligatorio.');
        }

        $fechaVencimiento = $fila['fecha_vencimiento'] ?? null;
        if ($producto->controla_vencimientos && $lote === null && blank($fechaVencimiento)) {
            $this->error('lotes.fecha_vencimiento', 'La fecha de vencimiento es obligatoria para este producto.');
        }

        if ($lote === null) {
            $lote = $empresa->lotesInventario()
                ->where('producto_id', $producto->getKey())
                ->where('codigo_lote', trim((string) $codigo))
                ->lockForUpdate()
                ->first();
        }

        if ($lote === null) {
            $zona = $empresa->zona_horaria ?: 'UTC';
            $fecha = now($zona)->toDateString();
            $fechaIngreso = $fila['fecha_ingreso'] ?? $fecha;
            $vencido = $fechaVencimiento !== null
                && CarbonImmutable::parse((string) $fechaVencimiento, $zona)->startOfDay()->lt(CarbonImmutable::parse($fecha, $zona)->startOfDay());
            $lote = $empresa->lotesInventario()->create([
                'producto_id' => $producto->getKey(),
                'codigo_lote' => trim((string) $codigo),
                'fecha_ingreso' => $fechaIngreso,
                'fecha_vencimiento' => $fechaVencimiento,
                'estado' => $vencido ? InventarioLote::ESTADO_CUARENTENA : InventarioLote::ESTADO_DISPONIBLE,
            ]);

            if ($vencido) {
                $this->registrarEventoLote($empresa, $lote, $usuario, 'recepcion_vencida', null, InventarioLote::ESTADO_CUARENTENA, 'Recepción con vencimiento pasado; queda en cuarentena.');
            }
        } elseif ($fechaVencimiento !== null && $lote->fecha_vencimiento?->format('Y-m-d') !== (string) $fechaVencimiento) {
            $this->error('lotes.fecha_vencimiento', 'El código de lote ya existe con una fecha de vencimiento distinta.');
        }

        if ($producto->controla_vencimientos && $lote->fecha_vencimiento === null) {
            $this->error('lotes.fecha_vencimiento', 'No se puede recibir un lote existente sin vencimiento confirmado.');
        }

        $zona = $empresa->zona_horaria ?: 'UTC';
        $fechaActual = CarbonImmutable::parse(now($zona)->toDateString(), $zona)->startOfDay();
        $fechaLote = $lote->fecha_vencimiento;
        $loteVencido = $fechaLote !== null
            && CarbonImmutable::parse($fechaLote->format('Y-m-d'), $zona)->startOfDay()->lt($fechaActual);

        if ($loteVencido && $lote->estado === InventarioLote::ESTADO_DISPONIBLE) {
            $lote->forceFill(['estado' => InventarioLote::ESTADO_CUARENTENA])->save();
            $this->registrarEventoLote(
                $empresa,
                $lote,
                $usuario,
                'recepcion_vencida',
                InventarioLote::ESTADO_DISPONIBLE,
                InventarioLote::ESTADO_CUARENTENA,
                'RecepciÃ³n de un lote vencido; pasa a cuarentena.'
            );
        }

        if ($lote->estado === InventarioLote::ESTADO_BAJA && ! $permitirReingresoLoteBaja) {
            abort(409, 'No se puede recibir inventario en un lote dado de baja.');
        }

        if ($lote->estado === InventarioLote::ESTADO_BAJA && $permitirReingresoLoteBaja) {
            $lote->forceFill(['estado' => InventarioLote::ESTADO_CUARENTENA])->save();
            $this->registrarEventoLote(
                $empresa,
                $lote,
                $usuario,
                'devolucion_lote_baja',
                InventarioLote::ESTADO_BAJA,
                InventarioLote::ESTADO_CUARENTENA,
                'Devolución de cliente de un lote dado de baja; ingresa en cuarentena.'
            );
        }

        $this->validarProductoDeLote($lote, $producto);

        return $lote;
    }

    /** @param array<string, mixed> $fila */
    private function registrarSerieEntrada(
        Empresa $empresa,
        Producto $producto,
        Almacen $almacen,
        MovimientoInventario $movimiento,
        array $fila,
        User $usuario,
        bool $permitirExistentes,
        bool $permitirSeriesEnTransito,
        int $indice,
    ): void {
        $serieId = $fila['serie_id'] ?? null;
        $numero = $fila['numero_serie'] ?? null;
        if ($serieId === null && (! is_string($numero) || trim($numero) === '')) {
            $this->error("series.{$indice}.numero_serie", 'El número de serie es obligatorio.');
        }

        $serie = $serieId !== null
            ? $empresa->seriesInventario()->where('producto_id', $producto->getKey())->whereKey($serieId)->lockForUpdate()->firstOrFail()
            : $empresa->seriesInventario()->where('producto_id', $producto->getKey())->where('numero_serie', trim((string) $numero))->lockForUpdate()->first();
        $origen = $fila['movimiento_origen_id'] ?? null;

        if ($serie?->estado === InventarioSerie::ESTADO_EN_TRANSITO
            && (! $permitirSeriesEnTransito || $origen === null)) {
            abort(409, 'Un número de serie en tránsito solo puede recibirse desde su traslado original.');
        }

        if ($serie !== null && $origen !== null) {
            abort_unless(
                MovimientoInventarioSerie::query()
                    ->where('empresa_id', $empresa->getKey())
                    ->where('movimiento_id', (int) $origen)
                    ->where('serie_id', $serie->getKey())
                    ->where('producto_id', $producto->getKey())
                    ->exists(),
                409,
                'El número de serie no está asignado al movimiento de origen indicado.'
            );
        }

        if ($serie !== null && ! $permitirExistentes) {
            $this->error("series.{$indice}.numero_serie", 'El número de serie ya existe para este producto.');
        }

        if ($serie === null) {
            $estadoInicial = $this->loteEnCuarentena($empresa, $fila['lote_id'] ?? null)
                ? InventarioSerie::ESTADO_CUARENTENA
                : InventarioSerie::ESTADO_DISPONIBLE;
            $serie = $empresa->seriesInventario()->create([
                'producto_id' => $producto->getKey(),
                'lote_id' => $fila['lote_id'] ?? null,
                'almacen_id' => $almacen->getKey(),
                'numero_serie' => trim((string) $numero),
                'estado' => $estadoInicial,
            ]);
        } else {
            $reingresable = $serie->estado === InventarioSerie::ESTADO_DESPACHADA
                || $serie->estado === InventarioSerie::ESTADO_DEVUELTA_PROVEEDOR
                || ($serie->estado === InventarioSerie::ESTADO_DISPONIBLE && $serie->almacen_id === null)
                || ($permitirSeriesEnTransito && $serie->estado === InventarioSerie::ESTADO_EN_TRANSITO);
            if ((int) $serie->producto_id !== (int) $producto->getKey()
                || ! $reingresable
                || $serie->almacen_id !== null) {
                abort(409, 'El número de serie no está disponible para su reingreso.');
            }
            if (isset($fila['lote_id']) && (int) $serie->lote_id !== (int) $fila['lote_id']) {
                abort(409, 'El número de serie no pertenece al lote de origen.');
            }

            $serie->forceFill([
                'almacen_id' => $almacen->getKey(),
                'estado' => $this->loteEnCuarentena($empresa, $fila['lote_id'] ?? $serie->lote_id)
                    ? InventarioSerie::ESTADO_CUARENTENA
                    : InventarioSerie::ESTADO_DISPONIBLE,
            ])->save();
        }

        $this->registrarMovimientoSerie(
            $empresa,
            $almacen,
            $producto,
            $movimiento,
            $serie,
            'entrada',
            $origen === null ? null : (int) $origen,
        );
    }

    /** @return list<array{lote_id:int,cantidad:string}> */
    private function loteEnCuarentena(Empresa $empresa, int|string|null $loteId): bool
    {
        if ($loteId === null) {
            return false;
        }

        $lote = $empresa->lotesInventario()->whereKey($loteId)->firstOrFail();
        if ($lote->estado === InventarioLote::ESTADO_CUARENTENA || $lote->estado === InventarioLote::ESTADO_BAJA) {
            return true;
        }

        $zona = $empresa->zona_horaria ?: 'UTC';
        $vencimiento = $lote->fecha_vencimiento;

        return $vencimiento !== null
            && CarbonImmutable::parse($vencimiento->format('Y-m-d'), $zona)->startOfDay()
                ->lt(CarbonImmutable::parse(now($zona)->toDateString(), $zona)->startOfDay());
    }

    private function seleccionarAutomaticamente(Empresa $empresa, Producto $producto, Almacen $almacen, BigDecimal $cantidad): array
    {
        $pendiente = $cantidad;
        $consulta = InventarioLoteSaldo::query()
            ->join('inventario_lotes as l', function ($join): void {
                $join->on('l.empresa_id', '=', 'inventario_lotes_saldos.empresa_id')
                    ->on('l.id', '=', 'inventario_lotes_saldos.lote_id')
                    ->on('l.producto_id', '=', 'inventario_lotes_saldos.producto_id');
            })
            ->where('inventario_lotes_saldos.empresa_id', $empresa->getKey())
            ->where('inventario_lotes_saldos.almacen_id', $almacen->getKey())
            ->where('inventario_lotes_saldos.producto_id', $producto->getKey())
            ->where('inventario_lotes_saldos.cantidad', '>', 0)
            ->where('l.estado', InventarioLote::ESTADO_DISPONIBLE)
            ->where(function ($consulta) use ($empresa): void {
                $consulta->whereNull('l.fecha_vencimiento')
                    ->orWhereDate('l.fecha_vencimiento', '>=', now($empresa->zona_horaria ?: 'UTC')->toDateString());
            });

        if ($producto->controla_vencimientos) {
            $consulta->whereNotNull('l.fecha_vencimiento')
                ->whereDate('l.fecha_vencimiento', '>=', now($empresa->zona_horaria ?: 'UTC')->toDateString())
                ->orderBy('l.fecha_vencimiento');
        } else {
            $consulta->orderBy('l.fecha_ingreso');
        }

        $rows = $consulta->orderBy('l.id')
            ->select('inventario_lotes_saldos.id')
            ->lockForUpdate()
            ->get();
        $resultado = [];

        foreach ($rows as $row) {
            if (! $pendiente->isGreaterThan('0')) {
                break;
            }

            $saldo = InventarioLoteSaldo::query()->whereKey($row->id)->lockForUpdate()->firstOrFail();
            $disponible = $this->cantidad((string) $saldo->cantidad);
            $tomar = $disponible->isLessThan($pendiente) ? $disponible : $pendiente;
            $resultado[] = ['lote_id' => (int) $saldo->lote_id, 'cantidad' => (string) $tomar];
            $pendiente = $pendiente->minus($tomar);
        }

        if ($pendiente->isGreaterThan('0')) {
            abort(409, 'No hay lotes disponibles y vigentes suficientes para la salida.');
        }

        return $resultado;
    }

    private function validarLoteDisponible(Empresa $empresa, InventarioLote $lote): void
    {
        if ($lote->estado !== InventarioLote::ESTADO_DISPONIBLE) {
            abort(409, 'El lote no está disponible para salidas.');
        }

        if ($lote->fecha_vencimiento !== null
            && $lote->fecha_vencimiento->format('Y-m-d') < now($empresa->zona_horaria ?: 'UTC')->toDateString()) {
            abort(409, 'El lote está vencido y no se puede vender ni consumir.');
        }
    }

    private function validarProductoDeLote(InventarioLote $lote, Producto $producto): void
    {
        abort_unless((int) $lote->producto_id === (int) $producto->getKey(), 404);
    }

    private function aumentarSaldoLote(Empresa $empresa, Almacen $almacen, Producto $producto, InventarioLote $lote, BigDecimal $cantidad): void
    {
        $saldo = InventarioLoteSaldo::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('almacen_id', $almacen->getKey())
            ->where('producto_id', $producto->getKey())
            ->where('lote_id', $lote->getKey())
            ->lockForUpdate()
            ->first();

        if ($saldo === null) {
            $saldo = new InventarioLoteSaldo([
                'almacen_id' => $almacen->getKey(),
                'producto_id' => $producto->getKey(),
                'lote_id' => $lote->getKey(),
                'cantidad' => '0.000000',
            ]);
            $saldo->forceFill(['empresa_id' => $empresa->getKey()]);
        }

        $saldo->forceFill([
            'cantidad' => (string) $this->cantidad((string) $saldo->cantidad)->plus($cantidad),
        ])->save();
    }

    private function registrarMovimientoLote(
        Empresa $empresa,
        Almacen $almacen,
        Producto $producto,
        MovimientoInventario $movimiento,
        InventarioLote $lote,
        string $sentido,
        BigDecimal $cantidad,
        bool $seleccionManual,
        ?int $seleccionadoPor,
        ?string $motivo,
        ?int $movimientoOrigenId,
    ): void {
        if ($movimientoOrigenId !== null) {
            abort_unless(
                MovimientoInventarioLote::query()
                    ->where('empresa_id', $empresa->getKey())
                    ->where('movimiento_id', $movimientoOrigenId)
                    ->where('lote_id', $lote->getKey())
                    ->where('producto_id', $producto->getKey())
                    ->exists(),
                409,
                'El lote no está asignado al movimiento de origen indicado.'
            );
        }

        (new MovimientoInventarioLote)->forceFill([
            'empresa_id' => $empresa->getKey(),
            'movimiento_id' => $movimiento->getKey(),
            'movimiento_origen_id' => $movimientoOrigenId,
            'almacen_id' => $almacen->getKey(),
            'producto_id' => $producto->getKey(),
            'lote_id' => $lote->getKey(),
            'sentido' => $sentido,
            'cantidad' => (string) $cantidad,
            'seleccion_manual' => $seleccionManual,
            'seleccionado_por' => $seleccionadoPor,
            'motivo_seleccion' => $motivo,
        ])->save();
    }

    private function registrarMovimientoSerie(
        Empresa $empresa,
        Almacen $almacen,
        Producto $producto,
        MovimientoInventario $movimiento,
        InventarioSerie $serie,
        string $sentido,
        ?int $movimientoOrigenId,
        bool $seleccionManual = false,
        ?int $seleccionadoPor = null,
        ?string $motivoSeleccion = null,
    ): void {
        $auditoriaDisponible = Schema::hasColumn('movimiento_inventario_series', 'seleccion_manual');
        if ($movimientoOrigenId !== null) {
            abort_unless(
                MovimientoInventarioSerie::query()
                    ->where('empresa_id', $empresa->getKey())
                    ->where('movimiento_id', $movimientoOrigenId)
                    ->where('serie_id', $serie->getKey())
                    ->where('producto_id', $producto->getKey())
                    ->exists(),
                409,
                'El número de serie no está asignado al movimiento de origen indicado.'
            );
        }

        $atributos = [
            'empresa_id' => $empresa->getKey(),
            'movimiento_id' => $movimiento->getKey(),
            'movimiento_origen_id' => $movimientoOrigenId,
            'almacen_id' => $almacen->getKey(),
            'producto_id' => $producto->getKey(),
            'serie_id' => $serie->getKey(),
            'sentido' => $sentido,
        ];
        if ($auditoriaDisponible) {
            $atributos += [
                'seleccion_manual' => $seleccionManual,
                'seleccionado_por' => $seleccionManual ? $seleccionadoPor : null,
                'motivo_seleccion' => $seleccionManual ? $motivoSeleccion : null,
            ];
        }

        (new MovimientoInventarioSerie)->forceFill($atributos)->save();
    }

    private function registrarEventoLote(
        Empresa $empresa,
        InventarioLote $lote,
        User $usuario,
        string $tipo,
        ?string $estadoAnterior,
        ?string $estadoPosterior,
        string $motivo,
        ?int $movimientoId = null,
    ): int {
        $evento = (new InventarioLoteEvento)->forceFill([
            'empresa_id' => $empresa->getKey(),
            'lote_id' => $lote->getKey(),
            'movimiento_id' => $movimientoId,
            'usuario_id' => $usuario->getKey(),
            'tipo' => $tipo,
            'estado_anterior' => $estadoAnterior,
            'estado_posterior' => $estadoPosterior,
            'motivo' => $motivo,
        ]);
        $evento->save();

        if (($estadoPosterior === InventarioLote::ESTADO_CUARENTENA && $estadoAnterior !== InventarioLote::ESTADO_CUARENTENA)
            || ($estadoPosterior === InventarioLote::ESTADO_BAJA && $estadoAnterior !== InventarioLote::ESTADO_BAJA)) {
            $estadoBloqueado = (string) $estadoPosterior;
            $this->liberadorReservas->liberarPorCambioEstado(
                $empresa,
                $usuario,
                (int) $lote->getKey(),
                (int) $evento->getKey(),
                $estadoBloqueado,
                'Liberación automática de reserva por transición de lote: '.$motivo,
            );
        }

        return (int) $evento->getKey();
    }

    private function validarCantidadEntera(BigDecimal $cantidad, string $campo): void
    {
        if (! $cantidad->toScale(0, RoundingMode::Down)->isEqualTo($cantidad)) {
            $this->error($campo, 'Los productos con número de serie solo admiten cantidades enteras.');
        }
    }

    private function exigirMismaCantidad(BigDecimal $esperada, BigDecimal $recibida, string $campo): void
    {
        if (! $esperada->isEqualTo($recibida)) {
            $this->error($campo, 'La suma de las asignaciones debe coincidir exactamente con la cantidad del movimiento.');
        }
    }

    private function cantidad(string $valor): BigDecimal
    {
        return BigDecimal::of($valor)->toScale(self::ESCALA, RoundingMode::Unnecessary);
    }

    private function error(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
