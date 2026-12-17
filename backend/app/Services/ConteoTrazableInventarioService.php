<?php

namespace App\Services;

use App\Models\AjusteInventario;
use App\Models\Almacen;
use App\Models\Empresa;
use App\Models\InventarioLoteSaldo;
use App\Models\InventarioSerie;
use App\Models\Producto;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Stages physical trace counts; identities are created only during approved application. */
class ConteoTrazableInventarioService
{
    private const ESCALA = 6;

    /** @param array<string, mixed> $datos */
    public function capturar(Empresa $empresa, Producto $producto, Almacen $almacen, AjusteInventario $ajuste, array $datos): void
    {
        $trazabilidad = app(TrazabilidadInventarioService::class);
        $cantidad = $this->cantidad((string) $ajuste->cantidad_contada);
        $trazabilidad->validarSaldoFisico(
            $empresa,
            $producto,
            $almacen,
            (string) $ajuste->cantidad_sistema,
        );

        $lotesActuales = InventarioLoteSaldo::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('almacen_id', $almacen->getKey())
            ->where('producto_id', $producto->getKey())
            ->where('cantidad', '>', 0)
            ->with('lote')
            ->lockForUpdate()
            ->get()
            ->keyBy('lote_id');

        $lotesConteo = [];
        if ($producto->controla_lotes) {
            $lotesConteo = $this->normalizarLotes($empresa, $producto, $lotesActuales, $datos['lotes'] ?? null);
            $totalLotes = collect($lotesConteo)->reduce(
                fn (BigDecimal $suma, array $lote): BigDecimal => $suma->plus($this->cantidad($lote['cantidad'])),
                BigDecimal::zero()->toScale(self::ESCALA),
            );
            $this->exigirMismaCantidad($cantidad, $totalLotes, 'lotes');

            foreach ($lotesConteo as $lote) {
                DB::table('ajustes_inventario_lotes')->insert([
                    'empresa_id' => $empresa->getKey(),
                    'ajuste_id' => $ajuste->getKey(),
                    'almacen_id' => $almacen->getKey(),
                    'producto_id' => $producto->getKey(),
                    'lote_id' => $lote['lote_id'],
                    'codigo_lote' => $lote['codigo_lote'],
                    'fecha_ingreso' => $lote['fecha_ingreso'],
                    'fecha_vencimiento' => $lote['fecha_vencimiento'],
                    'estado_sistema' => $lote['estado_sistema'],
                    'cantidad_sistema' => $lote['cantidad_sistema'],
                    'cantidad_contada' => $lote['cantidad'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } elseif (array_key_exists('lotes', $datos)) {
            $this->error('lotes', 'Este producto no controla lotes.');
        }

        if ($producto->controla_series) {
            $series = $this->normalizarSeries($empresa, $producto, $almacen, $datos['series'] ?? null, $lotesConteo);
            $this->validarCantidadEntera($cantidad, 'cantidad_contada');
            if (count($series['contadas']) !== (int) $cantidad->toScale(0, RoundingMode::Down)->toInt()) {
                $this->error('series', 'Debe identificar una serie por cada unidad contada.');
            }

            if ($producto->controla_lotes) {
                foreach ($lotesConteo as $lote) {
                    $esperadas = (int) $this->cantidad($lote['cantidad'])->toScale(0, RoundingMode::Down)->toInt();
                    if (count(array_filter($series['contadas'], fn (array $serie): bool => $serie['codigo_lote_contado'] === $lote['codigo_lote'])) !== $esperadas) {
                        $this->error('series', 'La cantidad de series por lote debe coincidir con las unidades contadas del lote.');
                    }
                }
            }

            foreach ($series['snapshot'] as $fila) {
                DB::table('ajustes_inventario_series')->insert([
                    'empresa_id' => $empresa->getKey(),
                    'ajuste_id' => $ajuste->getKey(),
                    'almacen_id' => $almacen->getKey(),
                    'producto_id' => $producto->getKey(),
                    'serie_id' => $fila['serie_id'],
                    'almacen_sistema_id' => $fila['almacen_sistema_id'],
                    'lote_sistema_id' => $fila['lote_sistema_id'],
                    'numero_serie' => $fila['numero_serie'],
                    'estado_sistema' => $fila['estado_sistema'],
                    'codigo_lote_contado' => $fila['codigo_lote_contado'],
                    'contada' => $fila['contada'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } elseif (array_key_exists('series', $datos)) {
            $this->error('series', 'Este producto no controla números de serie.');
        }
    }

    /**
     * Compare both the aggregate and the identities/distribution captured by the counter.
     * Returns inventory instructions whose total entries and exits can differ by distribution.
     *
     * @return array{entrada:string,salida:string,datos_entrada:array<string,mixed>,datos_salida:array<string,mixed>}
     */
    public function verificarYPreparar(Empresa $empresa, Producto $producto, Almacen $almacen, AjusteInventario $ajuste): array
    {
        $lotes = DB::table('ajustes_inventario_lotes')->where('empresa_id', $empresa->getKey())
            ->where('ajuste_id', $ajuste->getKey())->orderBy('codigo_lote')->lockForUpdate()->get();
        $series = DB::table('ajustes_inventario_series')->where('empresa_id', $empresa->getKey())
            ->where('ajuste_id', $ajuste->getKey())->orderBy('numero_serie')->lockForUpdate()->get();

        if ($producto->controla_lotes && $lotes->isEmpty()
            && ($this->cantidad((string) $ajuste->cantidad_sistema)->isGreaterThan('0')
                || $this->cantidad((string) $ajuste->cantidad_contada)->isGreaterThan('0'))) {
            abort(409, 'El conteo no tiene snapshot de lotes; debe registrarse nuevamente.');
        }
        if ($producto->controla_series && $series->isEmpty() && $this->cantidad((string) $ajuste->cantidad_contada)->isGreaterThan('0')) {
            abort(409, 'El conteo no tiene snapshot de series; debe registrarse nuevamente.');
        }

        if ($producto->controla_lotes) {
            $actuales = InventarioLoteSaldo::query()->where('empresa_id', $empresa->getKey())
                ->where('almacen_id', $almacen->getKey())->where('producto_id', $producto->getKey())
                ->where('cantidad', '>', 0)->lockForUpdate()->get()->keyBy('lote_id');
            $esperados = $lotes->filter(fn (object $fila): bool => $fila->lote_id !== null && $this->cantidad((string) $fila->cantidad_sistema)->isGreaterThan('0'))
                ->keyBy('lote_id');
            if ($actuales->keys()->sort()->values()->all() !== $esperados->keys()->sort()->values()->all()) {
                abort(409, 'Cambió la distribución de lotes desde el conteo; registre un nuevo conteo.');
            }
            foreach ($lotes as $fila) {
                $sistema = $this->cantidad((string) $fila->cantidad_sistema);
                $actual = $fila->lote_id === null
                    ? BigDecimal::zero()->toScale(self::ESCALA)
                    : $this->cantidad((string) ($actuales->get($fila->lote_id)?->cantidad ?? '0'));
                if (! $sistema->isEqualTo($actual)) {
                    abort(409, 'Cambió el saldo de un lote desde el conteo; registre un nuevo conteo.');
                }
                if ($fila->lote_id !== null) {
                    $lote = $empresa->lotesInventario()->where('producto_id', $producto->getKey())->whereKey($fila->lote_id)->lockForUpdate()->firstOrFail();
                    if ($lote->codigo_lote !== $fila->codigo_lote
                        || $lote->fecha_ingreso?->format('Y-m-d') !== $fila->fecha_ingreso
                        || $lote->fecha_vencimiento?->format('Y-m-d') !== $fila->fecha_vencimiento
                        || $lote->estado !== $fila->estado_sistema) {
                        abort(409, 'Cambió la identidad o vencimiento de un lote desde el conteo.');
                    }
                } elseif ($this->cantidad((string) $fila->cantidad_contada)->isGreaterThan('0')
                    && $empresa->lotesInventario()->where('producto_id', $producto->getKey())->where('codigo_lote', $fila->codigo_lote)->lockForUpdate()->exists()) {
                    abort(409, 'Un código de lote nuevo del conteo ya fue registrado; verifique su trazabilidad.');
                }
            }
        }

        $seriesActuales = collect();
        if ($producto->controla_series) {
            $seriesActuales = InventarioSerie::query()->where('empresa_id', $empresa->getKey())
                ->where('producto_id', $producto->getKey())->where('almacen_id', $almacen->getKey())
                ->whereIn('estado', [InventarioSerie::ESTADO_DISPONIBLE, InventarioSerie::ESTADO_CUARENTENA])
                ->lockForUpdate()->get()->keyBy('id');
            $snapshot = $series->filter(fn (object $fila): bool => $fila->serie_id !== null && $fila->estado_sistema !== null)->keyBy('serie_id');
            if ($seriesActuales->keys()->sort()->values()->all() !== $snapshot->keys()->sort()->values()->all()) {
                abort(409, 'Cambió la distribución de series desde el conteo; registre un nuevo conteo.');
            }
            foreach ($snapshot as $serieId => $fila) {
                $actual = $seriesActuales->get($serieId);
                if ($actual === null || $actual->estado !== $fila->estado_sistema
                    || (int) $actual->almacen_id !== (int) $fila->almacen_sistema_id
                    || ($actual->lote_id === null ? null : (int) $actual->lote_id) !== ($fila->lote_sistema_id === null ? null : (int) $fila->lote_sistema_id)) {
                    abort(409, 'Cambió el estado, almacén o lote de una serie desde el conteo.');
                }
            }
            foreach ($series->whereNull('serie_id')->where('contada', true) as $nueva) {
                $duplicada = $empresa->seriesInventario()->where('producto_id', $producto->getKey())
                    ->where('numero_serie', $nueva->numero_serie)->lockForUpdate()->exists();
                if ($duplicada) {
                    abort(409, 'Una serie nueva del conteo ya fue registrada; verifique su trazabilidad.');
                }
            }
        }

        return $this->plan($producto, $lotes, $series);
    }

    /** Split staged entries deterministically; used to preserve weighted average when book cost is zero. */
    public function dividirEntrada(Producto $producto, array $datos, string $primeraCantidad): array
    {
        $restanteInicial = $this->cantidad($primeraCantidad);
        $primera = [];
        $segunda = [];

        if ($producto->controla_lotes) {
            foreach ($datos['lotes'] ?? [] as $fila) {
                $cantidad = $this->cantidad((string) $fila['cantidad']);
                $toma = $cantidad->isLessThan($restanteInicial) ? $cantidad : $restanteInicial;
                if ($producto->controla_series) {
                    $series = $fila['series'] ?? [];
                    $cantidadToma = (int) $toma->toScale(0, RoundingMode::Down)->toInt();
                    $seriesPrimera = array_slice($series, 0, $cantidadToma);
                    $seriesSegunda = array_slice($series, $cantidadToma);
                    if ($seriesPrimera !== []) {
                        $primera['lotes'][] = [...$fila, 'cantidad' => (string) $toma, 'series' => $seriesPrimera];
                    }
                    $cantidadSegunda = $cantidad->minus($toma);
                    if ($cantidadSegunda->isGreaterThan('0')) {
                        $segunda['lotes'][] = [...$fila, 'cantidad' => (string) $cantidadSegunda, 'series' => $seriesSegunda];
                    }
                } else {
                    if ($toma->isGreaterThan('0')) {
                        $primera['lotes'][] = [...$fila, 'cantidad' => (string) $toma];
                    }
                    $cantidadSegunda = $cantidad->minus($toma);
                    if ($cantidadSegunda->isGreaterThan('0')) {
                        $segunda['lotes'][] = [...$fila, 'cantidad' => (string) $cantidadSegunda];
                    }
                }
                $restanteInicial = $restanteInicial->minus($toma);
            }
        } else {
            $series = $datos['series'] ?? [];
            $cantidadToma = (int) $restanteInicial->toScale(0, RoundingMode::Down)->toInt();
            $primera['series'] = array_slice($series, 0, $cantidadToma);
            $segunda['series'] = array_slice($series, $cantidadToma);
        }

        if ($restanteInicial->isGreaterThan('0')) {
            abort(409, 'No se pudo distribuir el conteo trazable para preservar el costo promedio.');
        }

        return [$primera, $segunda];
    }

    private function normalizarLotes(Empresa $empresa, Producto $producto, $lotesActuales, mixed $entrantes): array
    {
        if (! is_array($entrantes)) {
            $this->error('lotes', 'Indique todas las líneas de lote observadas, incluidos los lotes sin unidades contadas.');
        }
        if ($entrantes === [] && $lotesActuales->isNotEmpty()) {
            $this->error('lotes', 'Incluya todos los lotes con saldo del almacén y asigne cero a los que no fueron encontrados.');
        }
        $porCodigo = [];
        $codigosNormalizados = [];
        foreach ($entrantes as $indice => $fila) {
            $codigoSolicitado = trim((string) ($fila['codigo_lote'] ?? ''));
            if ($codigoSolicitado === '') {
                $this->error("lotes.{$indice}.codigo_lote", 'El código de lote es obligatorio.');
            }
            if (isset($codigosNormalizados[strtolower($codigoSolicitado)])) {
                $this->error("lotes.{$indice}.codigo_lote", 'No repita códigos de lote en el mismo conteo.');
            }
            $cantidad = $this->cantidad((string) ($fila['cantidad'] ?? ''));
            if ($cantidad->isLessThan('0')) {
                $this->error("lotes.{$indice}.cantidad", 'La cantidad contada de lote no puede ser negativa.');
            }

            $lote = $empresa->lotesInventario()->where('producto_id', $producto->getKey())
                ->where('codigo_lote', $codigoSolicitado)->lockForUpdate()->first();
            $codigo = $lote?->codigo_lote ?? $codigoSolicitado;
            $codigosNormalizados[strtolower($codigo)] = true;
            $saldoActual = $lote === null ? null : $lotesActuales->get($lote->getKey());
            if ($saldoActual === null && $lote === null && ! $cantidad->isGreaterThan('0')) {
                $this->error("lotes.{$indice}.cantidad", 'Un lote nuevo solo se registra si se contaron unidades físicas.');
            }

            $fechaIngreso = $lote?->fecha_ingreso?->format('Y-m-d') ?? ($fila['fecha_ingreso'] ?? null);
            $fechaVencimiento = $lote?->fecha_vencimiento?->format('Y-m-d') ?? ($fila['fecha_vencimiento'] ?? null);
            if ($lote !== null && (isset($fila['fecha_ingreso']) && (string) $fila['fecha_ingreso'] !== $fechaIngreso
                || isset($fila['fecha_vencimiento']) && (string) $fila['fecha_vencimiento'] !== $fechaVencimiento)) {
                $this->error("lotes.{$indice}", 'Las fechas observadas difieren del lote registrado; use el flujo de corrección de identidad.');
            }
            if ($lote === null && blank($fechaIngreso)) {
                $this->error("lotes.{$indice}.fecha_ingreso", 'La fecha de ingreso es obligatoria para una identidad de lote nueva.');
            }
            if ($producto->controla_vencimientos && blank($fechaVencimiento)) {
                $this->error("lotes.{$indice}.fecha_vencimiento", 'La fecha de vencimiento es obligatoria para este producto.');
            }
            $porCodigo[$codigo] = [
                'lote_id' => $lote?->getKey(),
                'codigo_lote' => $codigo,
                'fecha_ingreso' => $fechaIngreso,
                'fecha_vencimiento' => $fechaVencimiento,
                'estado_sistema' => $lote?->estado,
                'cantidad_sistema' => $this->cantidad((string) ($saldoActual?->cantidad ?? '0'))->__toString(),
                'cantidad' => (string) $cantidad,
            ];
        }

        foreach ($lotesActuales as $saldo) {
            $codigo = (string) $saldo->lote->codigo_lote;
            if (! isset($porCodigo[$codigo])) {
                $this->error('lotes', 'Incluya todos los lotes con saldo del almacén y asigne cero a los que no fueron encontrados.');
            }
        }

        return array_values($porCodigo);
    }

    private function normalizarSeries(Empresa $empresa, Producto $producto, Almacen $almacen, mixed $entrantes, array $lotesConteo): array
    {
        if (! is_array($entrantes)) {
            $this->error('series', 'Indique las series físicas encontradas.');
        }
        $porNumero = [];
        $numerosNormalizados = [];
        foreach ($entrantes as $indice => $fila) {
            $numero = trim((string) ($fila['numero_serie'] ?? ''));
            if ($numero === '') {
                $this->error("series.{$indice}.numero_serie", 'El número de serie es obligatorio.');
            }
            if (isset($numerosNormalizados[strtolower($numero)])) {
                $this->error("series.{$indice}.numero_serie", 'No repita números de serie en el mismo conteo.');
            }
            $numerosNormalizados[strtolower($numero)] = true;
            $codigoLoteSolicitado = $producto->controla_lotes ? trim((string) ($fila['codigo_lote'] ?? '')) : null;
            $loteContado = $producto->controla_lotes
                ? collect($lotesConteo)->first(fn (array $lote): bool => strtolower($lote['codigo_lote']) === strtolower((string) $codigoLoteSolicitado))
                : null;
            if ($producto->controla_lotes && ($loteContado === null || ! $this->cantidad($loteContado['cantidad'])->isGreaterThan('0'))) {
                $this->error("series.{$indice}.codigo_lote", 'La serie debe asignarse a un lote contado con saldo.');
            }
            $codigoLote = $loteContado['codigo_lote'] ?? null;
            $serie = $empresa->seriesInventario()->where('producto_id', $producto->getKey())
                ->where('numero_serie', $numero)->lockForUpdate()->first();
            if ($serie !== null && ((int) $serie->almacen_id !== (int) $almacen->getKey()
                || ! in_array($serie->estado, [InventarioSerie::ESTADO_DISPONIBLE, InventarioSerie::ESTADO_CUARENTENA], true))) {
                abort(409, 'La serie contada ya existe en otro estado o almacén; no se puede crear una identidad duplicada.');
            }
            if ($serie !== null && $producto->controla_lotes) {
                $loteSerie = $empresa->lotesInventario()->whereKey($serie->lote_id)->first();
                if ($loteSerie?->codigo_lote !== $codigoLote) {
                    $this->error("series.{$indice}.codigo_lote", 'La serie existente pertenece a otro lote; use el flujo de transición trazable.');
                }
            }
            $numero = $serie?->numero_serie ?? $numero;
            $porNumero[strtolower($numero)] = [
                'serie_id' => $serie?->getKey(),
                'almacen_sistema_id' => $serie?->almacen_id,
                'lote_sistema_id' => $serie?->lote_id,
                'numero_serie' => $numero,
                'estado_sistema' => $serie?->estado,
                'codigo_lote_contado' => $codigoLote,
                'contada' => true,
            ];
        }

        $actuales = $empresa->seriesInventario()->where('producto_id', $producto->getKey())
            ->where('almacen_id', $almacen->getKey())
            ->whereIn('estado', [InventarioSerie::ESTADO_DISPONIBLE, InventarioSerie::ESTADO_CUARENTENA])
            ->lockForUpdate()->get();
        $snapshot = [];
        foreach ($actuales as $serie) {
            $claveNumero = strtolower($serie->numero_serie);
            $snapshot[] = $porNumero[$claveNumero] ?? [
                'serie_id' => $serie->getKey(),
                'almacen_sistema_id' => $serie->almacen_id,
                'lote_sistema_id' => $serie->lote_id,
                'numero_serie' => $serie->numero_serie,
                'estado_sistema' => $serie->estado,
                'codigo_lote_contado' => null,
                'contada' => false,
            ];
            unset($porNumero[$claveNumero]);
        }
        foreach ($porNumero as $serie) {
            $snapshot[] = $serie;
        }

        return ['snapshot' => $snapshot, 'contadas' => array_values(array_filter($snapshot, fn (array $serie): bool => $serie['contada']))];
    }

    private function plan(Producto $producto, $lotes, $series): array
    {
        $entradaCantidad = BigDecimal::zero()->toScale(self::ESCALA);
        $salidaCantidad = BigDecimal::zero()->toScale(self::ESCALA);
        $datosEntrada = [];
        $datosSalida = [];
        $salidasSeriePorLote = $series->whereNotNull('serie_id')->whereNotNull('estado_sistema')->where('contada', false)->groupBy('lote_sistema_id');
        $entradasSeriePorLote = $series->whereNull('serie_id')->where('contada', true)->groupBy('codigo_lote_contado');

        if ($producto->controla_lotes) {
            foreach ($lotes as $lote) {
                $diferencia = $this->cantidad((string) $lote->cantidad_contada)->minus($this->cantidad((string) $lote->cantidad_sistema));
                $filasSeriesEntrada = $producto->controla_series ? $entradasSeriePorLote->get($lote->codigo_lote, collect()) : collect();
                $filasSeriesSalida = $producto->controla_series ? $salidasSeriePorLote->get($lote->lote_id, collect()) : collect();
                $cantidadEntradaLote = $producto->controla_series
                    ? BigDecimal::of((string) $filasSeriesEntrada->count())->toScale(self::ESCALA)
                    : ($diferencia->isGreaterThan('0') ? $diferencia : BigDecimal::zero()->toScale(self::ESCALA));
                $cantidadSalidaLote = $producto->controla_series
                    ? BigDecimal::of((string) $filasSeriesSalida->count())->toScale(self::ESCALA)
                    : ($diferencia->isLessThan('0') ? $diferencia->abs() : BigDecimal::zero()->toScale(self::ESCALA));

                if ($cantidadEntradaLote->isGreaterThan('0')) {
                    $datosEntrada['lotes'][] = [
                        'lote_id' => $lote->lote_id,
                        'codigo_lote' => $lote->codigo_lote,
                        'fecha_ingreso' => $lote->fecha_ingreso,
                        'fecha_vencimiento' => $lote->fecha_vencimiento,
                        'cantidad' => (string) $cantidadEntradaLote,
                        'series' => $filasSeriesEntrada->map(fn (object $serie): array => ['numero_serie' => $serie->numero_serie])->all(),
                    ];
                    $entradaCantidad = $entradaCantidad->plus($cantidadEntradaLote);
                }
                if ($cantidadSalidaLote->isGreaterThan('0')) {
                    $datosSalida['asignaciones_lotes'][] = [
                        'lote_id' => (int) $lote->lote_id,
                        'cantidad' => (string) $cantidadSalidaLote,
                        'series' => $filasSeriesSalida->map(fn (object $serie): array => [
                            'serie_id' => (int) $serie->serie_id,
                            'permitir_series_bloqueadas' => true,
                        ])->all(),
                        'permitir_lote_bloqueado' => true,
                    ];
                    $salidaCantidad = $salidaCantidad->plus($cantidadSalidaLote);
                }
            }
        } elseif ($producto->controla_series) {
            $faltantes = $series->whereNotNull('serie_id')->whereNotNull('estado_sistema')->where('contada', false);
            $nuevas = $series->whereNull('serie_id')->where('contada', true);
            $salidaCantidad = BigDecimal::of((string) $faltantes->count())->toScale(self::ESCALA);
            $entradaCantidad = BigDecimal::of((string) $nuevas->count())->toScale(self::ESCALA);
            $datosSalida['asignaciones_series'] = $faltantes->map(fn (object $serie): array => [
                'serie_id' => (int) $serie->serie_id,
                'permitir_series_bloqueadas' => true,
            ])->values()->all();
            $datosEntrada['series'] = $nuevas->pluck('numero_serie')->values()->all();
        }

        if ($producto->controla_series) {
            $this->validarCantidadEntera($entradaCantidad, 'series');
            $this->validarCantidadEntera($salidaCantidad, 'series');
            if ($producto->controla_lotes) {
                foreach ($datosEntrada['lotes'] ?? [] as $fila) {
                    if (count($fila['series']) !== (int) $this->cantidad($fila['cantidad'])->toInt()) {
                        abort(409, 'La diferencia de unidades de un lote no coincide con sus series nuevas.');
                    }
                }
                foreach ($datosSalida['asignaciones_lotes'] ?? [] as $fila) {
                    if (count($fila['series']) !== (int) $this->cantidad($fila['cantidad'])->toInt()) {
                        abort(409, 'La diferencia de unidades de un lote no coincide con sus series faltantes.');
                    }
                }
            }
        }

        return [
            'entrada' => (string) $entradaCantidad,
            'salida' => (string) $salidaCantidad,
            'datos_entrada' => $datosEntrada,
            'datos_salida' => $datosSalida,
        ];
    }

    private function exigirMismaCantidad(BigDecimal $esperada, BigDecimal $recibida, string $campo): void
    {
        if (! $esperada->isEqualTo($recibida)) {
            $this->error($campo, 'La suma de las cantidades trazables debe coincidir con la cantidad contada.');
        }
    }

    private function validarCantidadEntera(BigDecimal $cantidad, string $campo): void
    {
        if (! $cantidad->toScale(0, RoundingMode::Down)->isEqualTo($cantidad)) {
            $this->error($campo, 'Los productos con series solo admiten cantidades enteras.');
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
