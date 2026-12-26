<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AjusteInventario;
use App\Models\Empresa;
use App\Models\OperacionInventario;
use App\Models\User;
use App\Services\InventarioService;
use App\Services\VersionKardexInventarioQuery;
use App\Support\CsvSeguro;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventarioController extends Controller
{
    public function __construct(
        private readonly InventarioService $inventario,
        private readonly VersionKardexInventarioQuery $versionKardex,
    ) {}

    public function existencias(Request $request): JsonResponse
    {
        $this->authorize('inventario.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'almacen_id' => ['sometimes', 'integer', 'min:1'],
            'producto_id' => ['sometimes', 'integer', 'min:1'],
            'solo_con_saldo' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $empresa->existenciasAlmacen()
            ->with(['almacen', 'producto'])
            ->orderBy('almacen_id')
            ->orderBy('producto_id');

        foreach (['almacen_id', 'producto_id'] as $filtro) {
            if (isset($filtros[$filtro])) {
                $consulta->where($filtro, $filtros[$filtro]);
            }
        }

        if (($filtros['solo_con_saldo'] ?? false) === true) {
            $consulta->where('cantidad', '>', 0);
        }

        return response()->json(['existencias' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function nivelesStock(Request $request): JsonResponse
    {
        $this->authorize('inventario.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'almacen_id' => ['sometimes', 'integer', 'min:1'],
            'producto_id' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = DB::table('inventario_niveles_stock as ns')
            ->join('almacenes as a', function ($join): void {
                $join->on('a.empresa_id', '=', 'ns.empresa_id')
                    ->on('a.id', '=', 'ns.almacen_id');
            })
            ->join('productos as p', function ($join): void {
                $join->on('p.empresa_id', '=', 'ns.empresa_id')
                    ->on('p.id', '=', 'ns.producto_id');
            })
            ->leftJoin('existencias_almacen as ea', function ($join): void {
                $join->on('ea.empresa_id', '=', 'ns.empresa_id')
                    ->on('ea.almacen_id', '=', 'ns.almacen_id')
                    ->on('ea.producto_id', '=', 'ns.producto_id');
            })
            ->where('ns.empresa_id', $empresa->getKey())
            ->whereNull('a.deleted_at')
            ->whereNull('p.deleted_at')
            ->select([
                'ns.id', 'ns.almacen_id', 'a.codigo as almacen_codigo', 'a.nombre as almacen_nombre',
                'ns.producto_id', 'p.codigo as producto_codigo', 'p.nombre as producto_nombre',
                'ns.cantidad_minima', 'ns.cantidad_maxima',
                DB::raw('COALESCE(ea.cantidad, 0) as cantidad_actual'),
                DB::raw("CASE WHEN ns.cantidad_minima IS NOT NULL AND COALESCE(ea.cantidad, 0) < ns.cantidad_minima THEN 'bajo' WHEN ns.cantidad_maxima IS NOT NULL AND COALESCE(ea.cantidad, 0) > ns.cantidad_maxima THEN 'sobre' ELSE 'normal' END as estado_nivel"),
            ])
            ->orderBy('a.nombre')
            ->orderBy('p.nombre')
            ->orderBy('ns.id');

        foreach (['almacen_id', 'producto_id'] as $filtro) {
            if (isset($filtros[$filtro])) {
                $consulta->where('ns.'.$filtro, $filtros[$filtro]);
            }
        }

        $niveles = $consulta->paginate($filtros['por_pagina'] ?? 20);
        $niveles->getCollection()->transform(function (object $nivel): object {
            $nivel->cantidad_actual = (string) BigDecimal::of((string) $nivel->cantidad_actual)
                ->toScale(6, RoundingMode::Unnecessary);
            foreach (['cantidad_minima', 'cantidad_maxima'] as $columna) {
                if ($nivel->{$columna} !== null) {
                    $nivel->{$columna} = (string) BigDecimal::of((string) $nivel->{$columna})
                        ->toScale(6, RoundingMode::Unnecessary);
                }
            }

            return $nivel;
        });

        return response()->json(['niveles_stock' => $niveles]);
    }

    public function guardarNivelStock(Request $request, string $almacen, string $producto): JsonResponse
    {
        $this->authorize('inventario.niveles.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'cantidad_minima' => ['present', 'nullable', 'regex:/^\\d{1,16}(?:\\.\\d{1,6})?$/'],
            'cantidad_maxima' => ['present', 'nullable', 'regex:/^\\d{1,16}(?:\\.\\d{1,6})?$/'],
        ]);

        if ($datos['cantidad_minima'] === null && $datos['cantidad_maxima'] === null) {
            throw ValidationException::withMessages([
                'cantidad_minima' => 'Define un mínimo o un máximo; usa DELETE para retirar la configuración.',
            ]);
        }

        if ($datos['cantidad_minima'] !== null && $datos['cantidad_maxima'] !== null
            && BigDecimal::of((string) $datos['cantidad_minima'])->isGreaterThan((string) $datos['cantidad_maxima'])) {
            throw ValidationException::withMessages([
                'cantidad_maxima' => 'La cantidad máxima debe ser igual o superior a la mínima.',
            ]);
        }

        $nivel = DB::transaction(function () use ($empresa, $almacen, $producto, $datos) {
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $empresaBloqueada->almacenes()
                ->whereKey($almacen)
                ->where('activo', true)
                ->lockForUpdate()
                ->firstOrFail();
            $empresaBloqueada->productos()
                ->whereKey($producto)
                ->where('tipo', 'producto')
                ->where('controla_existencias', true)
                ->where('activo', true)
                ->lockForUpdate()
                ->firstOrFail();

            $nivel = $empresaBloqueada->nivelesStockInventario()
                ->where('almacen_id', $almacen)
                ->where('producto_id', $producto)
                ->lockForUpdate()
                ->first();

            if ($nivel === null) {
                $nivel = $empresaBloqueada->nivelesStockInventario()->create([
                    'almacen_id' => $almacen,
                    'producto_id' => $producto,
                    'cantidad_minima' => $datos['cantidad_minima'],
                    'cantidad_maxima' => $datos['cantidad_maxima'],
                ]);
            } else {
                $nivel->fill([
                    'cantidad_minima' => $datos['cantidad_minima'],
                    'cantidad_maxima' => $datos['cantidad_maxima'],
                ])->save();
            }

            return $nivel->load(['almacen', 'producto']);
        });

        return response()->json(['message' => 'Niveles de existencias guardados correctamente.', 'nivel_stock' => $nivel]);
    }

    public function eliminarNivelStock(Request $request, string $almacen, string $producto): JsonResponse
    {
        $this->authorize('inventario.niveles.gestionar');
        $empresa = $this->empresaDelContexto($request);

        DB::transaction(function () use ($empresa, $almacen, $producto): void {
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $empresaBloqueada->nivelesStockInventario()
                ->where('almacen_id', $almacen)
                ->where('producto_id', $producto)
                ->lockForUpdate()
                ->firstOrFail()
                ->delete();
        });

        return response()->json(['message' => 'Configuración de niveles de existencias retirada correctamente.']);
    }

    public function kardex(Request $request): JsonResponse
    {
        $this->authorize('inventario.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'almacen_id' => ['required', 'integer', 'min:1'],
            'producto_id' => ['required', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $almacen = $empresa->almacenes()->withTrashed()->whereKey($filtros['almacen_id'])->firstOrFail();
        $producto = $empresa->productos()->withTrashed()->whereKey($filtros['producto_id'])->firstOrFail();

        $movimientos = $empresa->movimientosInventario()
            ->join('operaciones_inventario as oi', function ($join): void {
                $join->on('oi.empresa_id', '=', 'movimientos_inventario.empresa_id')
                    ->on('oi.id', '=', 'movimientos_inventario.operacion_id');
            })
            ->with('operacion.usuario')
            ->where('movimientos_inventario.almacen_id', $almacen->getKey())
            ->where('movimientos_inventario.producto_id', $producto->getKey())
            ->select('movimientos_inventario.*');
        $this->versionKardex->agregarVersionActual($movimientos->getQuery(), 'movimientos_inventario', 'oi');
        $movimientos = $movimientos
            ->orderBy('version_kardex_fecha_efectiva')
            ->orderBy('movimientos_inventario.id')
            ->paginate($filtros['por_pagina'] ?? 50);
        $movimientos->through(function ($movimiento) {
            foreach ([
                'cantidad_anterior', 'cantidad_posterior', 'costo_unitario', 'costo_total',
                'costo_promedio_anterior', 'costo_promedio_posterior',
            ] as $campo) {
                $movimiento->setAttribute($campo, $movimiento->getAttribute("version_kardex_{$campo}"));
                $movimiento->makeHidden("version_kardex_{$campo}");
            }
            $movimiento->setAttribute('fecha_efectiva', $movimiento->getAttribute('version_kardex_fecha_efectiva'));
            $movimiento->makeHidden('version_kardex_fecha_efectiva');

            return $movimiento;
        });

        return response()->json([
            'almacen' => $almacen,
            'producto' => $producto,
            'movimientos' => $movimientos,
        ]);
    }

    public function exportarKardex(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('inventario.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'pagina' => ['prohibited'],
            'page' => ['prohibited'],
            'por_pagina' => ['prohibited'],
            'almacen_id' => ['required', 'integer', 'min:1'],
            'producto_id' => ['required', 'integer', 'min:1'],
        ]);

        $almacen = $empresa->almacenes()->withTrashed()->whereKey($filtros['almacen_id'])->firstOrFail();
        $producto = $empresa->productos()->withTrashed()->whereKey($filtros['producto_id'])->firstOrFail();
        $filas = DB::table('movimientos_inventario as mi')
            ->join('operaciones_inventario as oi', function ($join): void {
                $join->on('oi.empresa_id', '=', 'mi.empresa_id')
                    ->on('oi.id', '=', 'mi.operacion_id');
            })
            ->leftJoin('users as u', 'u.id', '=', 'oi.usuario_id')
            ->where('mi.empresa_id', $empresa->getKey())
            ->where('mi.almacen_id', $almacen->getKey())
            ->where('mi.producto_id', $producto->getKey())
            ->orderBy('version_kardex_fecha_efectiva')
            ->orderBy('mi.id')
            ->select([
                'mi.created_at', 'mi.tipo as tipo_movimiento', 'oi.tipo as tipo_operacion',
                'oi.referencia', 'oi.observacion', 'u.name as usuario_nombre', 'u.email as usuario_correo',
                'mi.cantidad', 'mi.cantidad_anterior', 'mi.cantidad_posterior',
                'mi.costo_unitario', 'mi.costo_total',
                'mi.costo_promedio_anterior', 'mi.costo_promedio_posterior',
            ]);
        $this->versionKardex->agregarVersionActual($filas, 'mi', 'oi');
        $filas = $filas->cursor();

        $nombre = sprintf('kardex_almacen_%d_producto_%d.csv', $almacen->getKey(), $producto->getKey());

        return response()->streamDownload(function () use ($filas, $almacen, $producto): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'almacen_codigo', 'almacen', 'producto_codigo', 'producto', 'fecha_hora',
                'tipo_movimiento', 'tipo_operacion', 'referencia', 'observacion', 'usuario',
                'cantidad', 'cantidad_anterior', 'cantidad_posterior', 'costo_unitario', 'costo_total',
                'costo_promedio_anterior', 'costo_promedio_posterior', 'fecha_efectiva',
            ]);

            foreach ($filas as $fila) {
                fputcsv($salida, [
                    CsvSeguro::texto($almacen->codigo),
                    CsvSeguro::texto($almacen->nombre),
                    CsvSeguro::texto($producto->codigo),
                    CsvSeguro::texto($producto->nombre),
                    CsvSeguro::texto($fila->created_at),
                    CsvSeguro::texto($fila->tipo_movimiento),
                    CsvSeguro::texto($fila->tipo_operacion),
                    CsvSeguro::texto($fila->referencia),
                    CsvSeguro::texto($fila->observacion),
                    CsvSeguro::texto($fila->usuario_nombre ?: $fila->usuario_correo),
                    (string) $fila->cantidad,
                    (string) $fila->version_kardex_cantidad_anterior,
                    (string) $fila->version_kardex_cantidad_posterior,
                    (string) $fila->version_kardex_costo_unitario,
                    (string) $fila->version_kardex_costo_total,
                    (string) $fila->version_kardex_costo_promedio_anterior,
                    (string) $fila->version_kardex_costo_promedio_posterior,
                    CsvSeguro::texto($fila->version_kardex_fecha_efectiva),
                ]);
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function storeSaldoInicial(Request $request): JsonResponse
    {
        $this->authorize('inventario.movimientos.registrar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate($this->reglasMovimiento($empresa, true));
        $operacion = $this->inventario->registrarSaldoInicial($empresa, $this->usuario($request), $datos);

        return $this->respuestaOperacion($operacion, 'Saldo inicial registrado correctamente.');
    }

    public function storeEntrada(Request $request): JsonResponse
    {
        $this->authorize('inventario.movimientos.registrar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate($this->reglasMovimiento($empresa, true));
        $operacion = $this->inventario->registrarEntrada($empresa, $this->usuario($request), $datos);

        return $this->respuestaOperacion($operacion, 'Entrada de inventario registrada correctamente.');
    }

    public function storeSalida(Request $request): JsonResponse
    {
        $this->authorize('inventario.movimientos.registrar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate($this->reglasMovimiento($empresa, false, true));
        $operacion = $this->inventario->registrarSalida($empresa, $this->usuario($request), $datos);

        return $this->respuestaOperacion($operacion, 'Salida de inventario registrada correctamente.');
    }

    public function storeTransferencia(Request $request): JsonResponse
    {
        $this->authorize('inventario.trasladar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'almacen_origen_id' => ['required', 'integer', 'min:1', $this->almacenActivoEn($empresa)],
            'almacen_destino_id' => ['required', 'integer', 'min:1', $this->almacenActivoEn($empresa), 'different:almacen_origen_id'],
            'producto_id' => ['required', 'integer', 'min:1', $this->productoActivoEn($empresa)],
            'cantidad' => ['required', 'numeric', 'decimal:0,6', 'gt:0', 'max:9999999999999999.999999'],
            'clave_idempotencia' => ['required', 'string', 'uuid', 'max:100'],
            'referencia' => ['sometimes', 'nullable', 'string', 'max:100'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);
        $resultado = $this->inventario->transferir($empresa, $this->usuario($request), $datos);

        return response()->json([
            'message' => $resultado['repetida'] ? 'El traslado ya había sido registrado.' : 'Traslado registrado correctamente.',
            'operacion' => $resultado['operacion'],
            'repetida' => $resultado['repetida'],
        ], $resultado['repetida'] ? 200 : 201);
    }

    public function transferencias(Request $request): JsonResponse
    {
        $this->authorize('inventario.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'almacen_id' => ['sometimes', 'integer', 'min:1'],
            'producto_id' => ['sometimes', 'integer', 'min:1'],
            'desde' => ['sometimes', 'date_format:Y-m-d'],
            'hasta' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'buscar' => ['sometimes', 'string', 'max:100'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $empresa->operacionesInventario()
            ->where('tipo', 'transferencia')
            ->select(['id', 'empresa_id', 'usuario_id', 'tipo', 'referencia', 'observacion', 'created_at'])
            ->with([
                'usuario:id,name',
                'movimientos' => fn ($movimientos) => $movimientos
                    ->select(['id', 'operacion_id', 'almacen_id', 'producto_id', 'tipo', 'cantidad', 'costo_unitario', 'costo_total', 'created_at'])
                    ->orderBy('id'),
                'movimientos.almacen:id,codigo,nombre',
                'movimientos.producto:id,codigo,nombre',
                'movimientos.asignacionesLotes:id,movimiento_id,movimiento_origen_id,lote_id,sentido,cantidad',
                'movimientos.asignacionesLotes.lote:id,codigo_lote,fecha_vencimiento',
                'movimientos.asignacionesSeries:id,movimiento_id,movimiento_origen_id,serie_id,sentido',
                'movimientos.asignacionesSeries.serie:id,numero_serie',
            ])
            ->orderByDesc('id');

        if (isset($filtros['almacen_id'])) {
            $consulta->whereHas('movimientos', fn ($movimientos) => $movimientos
                ->where('empresa_id', $empresa->getKey())
                ->where('almacen_id', $filtros['almacen_id']));
        }

        if (isset($filtros['producto_id'])) {
            $consulta->whereHas('movimientos', fn ($movimientos) => $movimientos
                ->where('empresa_id', $empresa->getKey())
                ->where('producto_id', $filtros['producto_id']));
        }

        if (isset($filtros['desde'])) {
            $consulta->whereDate('created_at', '>=', $filtros['desde']);
        }

        if (isset($filtros['hasta'])) {
            $consulta->whereDate('created_at', '<=', $filtros['hasta']);
        }

        if (isset($filtros['buscar'])) {
            $buscar = '%'.addcslashes(trim($filtros['buscar']), '%_\\').'%';
            $consulta->where(function ($operaciones) use ($empresa, $buscar): void {
                $operaciones->where('referencia', 'like', $buscar)
                    ->orWhere('observacion', 'like', $buscar)
                    ->orWhereHas('movimientos.producto', fn ($productos) => $productos
                        ->where('productos.empresa_id', $empresa->getKey())
                        ->where(function ($producto) use ($buscar): void {
                            $producto->where('codigo', 'like', $buscar)
                                ->orWhere('nombre', 'like', $buscar);
                        }));
            });
        }

        return response()->json(['transferencias' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function verTransferencia(Request $request, int $transferencia): JsonResponse
    {
        $this->authorize('inventario.ver');
        $empresa = $this->empresaDelContexto($request);
        $request->validate(['empresa_id' => ['prohibited']]);

        $operacion = $empresa->operacionesInventario()
            ->where('tipo', 'transferencia')
            ->select(['id', 'empresa_id', 'usuario_id', 'tipo', 'referencia', 'observacion', 'created_at'])
            ->with([
                'usuario:id,name',
                'movimientos' => fn ($movimientos) => $movimientos
                    ->select(['id', 'operacion_id', 'almacen_id', 'producto_id', 'tipo', 'cantidad', 'costo_unitario', 'costo_total', 'created_at'])
                    ->orderBy('id'),
                'movimientos.almacen:id,codigo,nombre',
                'movimientos.producto:id,codigo,nombre',
                'movimientos.asignacionesLotes:id,movimiento_id,movimiento_origen_id,lote_id,sentido,cantidad',
                'movimientos.asignacionesLotes.lote:id,codigo_lote,fecha_vencimiento',
                'movimientos.asignacionesSeries:id,movimiento_id,movimiento_origen_id,serie_id,sentido',
                'movimientos.asignacionesSeries.serie:id,numero_serie',
            ])
            ->findOrFail($transferencia);

        return response()->json(['transferencia' => $operacion]);
    }

    public function indexAjustes(Request $request): JsonResponse
    {
        $this->authorize('inventario.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $this->validarFiltrosAjustes($request);
        $consulta = $this->consultaAjustes($empresa, $filtros);

        return response()->json(['ajustes' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function exportarAjustes(Request $request): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('inventario.ver');
        $filtros = $this->validarFiltrosAjustes($request, exportacion: true);
        $filas = $this->consultaAjustes($this->empresaDelContexto($request), $filtros)
            ->with(['lotesContados', 'seriesContadas'])
            ->lazyById(100);

        return response()->streamDownload(static function () use ($filas): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'conteo_id', 'registrado_en', 'almacen_codigo', 'almacen', 'producto_codigo', 'producto',
                'cantidad_sistema', 'cantidad_contada', 'diferencia', 'estado', 'solicitante', 'aprobador',
                'observacion', 'motivo_rechazo', 'lotes_snapshot', 'series_snapshot',
            ]);

            foreach ($filas as $ajuste) {
                $diferencia = BigDecimal::of((string) $ajuste->cantidad_contada)
                    ->minus((string) $ajuste->cantidad_sistema)
                    ->toScale(6, RoundingMode::Unnecessary);
                $lotes = $ajuste->lotesContados->map(fn ($lote): array => [
                    'codigo' => $lote->codigo_lote,
                    'cantidad_sistema' => (string) $lote->cantidad_sistema,
                    'cantidad_contada' => (string) $lote->cantidad_contada,
                    'fecha_ingreso' => $lote->fecha_ingreso?->format('Y-m-d'),
                    'fecha_vencimiento' => $lote->fecha_vencimiento?->format('Y-m-d'),
                ])->values()->all();
                $series = $ajuste->seriesContadas->map(fn ($serie): array => [
                    'numero' => $serie->numero_serie,
                    'estado_sistema' => $serie->estado_sistema,
                    'codigo_lote_contado' => $serie->codigo_lote_contado,
                    'contada' => (bool) $serie->contada,
                ])->values()->all();

                fputcsv($salida, [
                    $ajuste->getKey(),
                    CsvSeguro::texto($ajuste->created_at?->toIso8601String()),
                    CsvSeguro::texto($ajuste->almacen?->codigo),
                    CsvSeguro::texto($ajuste->almacen?->nombre),
                    CsvSeguro::texto($ajuste->producto?->codigo),
                    CsvSeguro::texto($ajuste->producto?->nombre),
                    (string) $ajuste->cantidad_sistema,
                    (string) $ajuste->cantidad_contada,
                    (string) $diferencia,
                    CsvSeguro::texto($ajuste->estado),
                    CsvSeguro::texto($ajuste->solicitante?->name),
                    CsvSeguro::texto($ajuste->aprobador?->name),
                    CsvSeguro::texto($ajuste->observacion),
                    CsvSeguro::texto($ajuste->motivo_rechazo),
                    CsvSeguro::texto(json_encode($lotes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
                    CsvSeguro::texto(json_encode($series, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
                ]);
            }

            fclose($salida);
        }, 'conteos_inventario_'.now()->format('Ymd_His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function validarFiltrosAjustes(Request $request, bool $exportacion = false): array
    {
        $reglaHasta = ['sometimes', 'date_format:Y-m-d'];
        if ($request->filled('desde')) {
            $reglaHasta[] = 'after_or_equal:desde';
        }

        return $request->validate([
            'empresa_id' => ['prohibited'],
            'estado' => ['sometimes', Rule::in([
                AjusteInventario::ESTADO_PENDIENTE,
                AjusteInventario::ESTADO_APROBADO,
                AjusteInventario::ESTADO_RECHAZADO,
            ])],
            'almacen_id' => ['sometimes', 'integer', 'min:1'],
            'producto_id' => ['sometimes', 'integer', 'min:1'],
            'desde' => ['sometimes', 'date_format:Y-m-d'],
            'hasta' => $reglaHasta,
            'por_pagina' => $exportacion ? ['prohibited'] : ['sometimes', 'integer', 'between:1,100'],
            'page' => $exportacion ? ['prohibited'] : ['sometimes', 'integer', 'min:1'],
        ]);
    }

    /** @param array<string, mixed> $filtros */
    private function consultaAjustes(Empresa $empresa, array $filtros): HasMany
    {
        $consulta = $empresa->ajustesInventario()
            ->with(['almacen', 'producto', 'solicitante', 'aprobador', 'rechazador'])
            ->orderByDesc('id');

        foreach (['estado', 'almacen_id', 'producto_id'] as $campo) {
            if (isset($filtros[$campo])) {
                $consulta->where($campo, $filtros[$campo]);
            }
        }
        if (isset($filtros['desde'])) {
            $consulta->whereDate('created_at', '>=', $filtros['desde']);
        }
        if (isset($filtros['hasta'])) {
            $consulta->whereDate('created_at', '<=', $filtros['hasta']);
        }

        return $consulta;
    }

    public function storeAjuste(Request $request): JsonResponse
    {
        $this->authorize('inventario.contar');
        $empresa = $this->empresaDelContexto($request);
        $reglas = [
            'empresa_id' => ['prohibited'],
            'asignaciones_lotes' => ['prohibited'],
            'asignaciones_series' => ['prohibited'],
            'almacen_id' => ['required', 'integer', 'min:1', $this->almacenActivoEn($empresa)],
            'producto_id' => ['required', 'integer', 'min:1', $this->productoActivoEn($empresa)],
            'cantidad_contada' => ['required', 'numeric', 'decimal:0,6', 'min:0', 'max:9999999999999999.999999'],
            'costo_unitario' => ['prohibited'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
        $base = $request->validate($reglas);
        $producto = $empresa->productos()->whereKey($base['producto_id'])->firstOrFail();

        if ($producto->controla_lotes) {
            $reglas['lotes'] = ['present', 'array'];
            $reglas['lotes.*.codigo_lote'] = ['required', 'string', 'max:100', 'distinct'];
            $reglas['lotes.*.cantidad'] = ['required', 'numeric', 'decimal:0,6', 'min:0', 'max:9999999999999999.999999'];
            $reglas['lotes.*.fecha_ingreso'] = ['sometimes', 'date_format:Y-m-d'];
            $reglas['lotes.*.fecha_vencimiento'] = $producto->controla_vencimientos
                ? ['required', 'date_format:Y-m-d']
                : ['sometimes', 'nullable', 'date_format:Y-m-d'];
            foreach (['empresa_id', 'producto_id', 'lote_id'] as $campoInterno) {
                $reglas['lotes.*.'.$campoInterno] = ['prohibited'];
            }
            $reglas['lotes.*.estado_sistema'] = ['prohibited'];
        } else {
            $reglas['lotes'] = ['prohibited'];
        }

        if ($producto->controla_series) {
            $reglas['series'] = ['present', 'array'];
            $reglas['series.*.numero_serie'] = ['required', 'string', 'max:120', 'distinct'];
            $reglas['series.*.codigo_lote'] = $producto->controla_lotes
                ? ['required', 'string', 'max:100']
                : ['prohibited'];
            foreach (['empresa_id', 'producto_id', 'serie_id', 'almacen_id', 'lote_id'] as $campoInterno) {
                $reglas['series.*.'.$campoInterno] = ['prohibited'];
            }
            $reglas['series.*.estado_sistema'] = ['prohibited'];
        } else {
            $reglas['series'] = ['prohibited'];
        }

        $datos = $request->validate($reglas);
        $ajuste = $this->inventario->solicitarAjuste($empresa, $this->usuario($request), $datos);

        return response()->json(['message' => 'Conteo registrado y pendiente de aprobación.', 'ajuste' => $ajuste], 201);
    }

    public function showAjuste(Request $request, string $ajuste): JsonResponse
    {
        $this->authorize('inventario.ver');

        return response()->json([
            'ajuste' => $this->empresaDelContexto($request)->ajustesInventario()
                ->with(['almacen', 'producto', 'solicitante', 'aprobador', 'rechazador', 'lotesContados', 'seriesContadas', 'operacion.movimientos'])
                ->whereKey($ajuste)
                ->firstOrFail(),
        ]);
    }

    public function aprobarAjuste(Request $request, string $ajuste): JsonResponse
    {
        $this->authorize('inventario.ajustar');
        $this->authorize('inventario.aprobar_ajustes');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'costo_unitario' => ['sometimes', 'numeric', 'decimal:0,10', 'min:0', 'max:99999999999999.9999999999'],
        ]);
        $registro = $this->inventario->aprobarAjuste(
            $this->empresaDelContexto($request),
            $this->usuario($request),
            (int) $ajuste,
            $datos['costo_unitario'] ?? null,
        );

        return response()->json(['message' => 'Ajuste aprobado correctamente.', 'ajuste' => $registro]);
    }

    public function rechazarAjuste(Request $request, string $ajuste): JsonResponse
    {
        $this->authorize('inventario.ajustar');
        $this->authorize('inventario.aprobar_ajustes');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'motivo_rechazo' => ['required', 'string', 'max:1000'],
        ]);
        $registro = $this->inventario->rechazarAjuste(
            $this->empresaDelContexto($request),
            $this->usuario($request),
            (int) $ajuste,
            $datos['motivo_rechazo'],
        );

        return response()->json(['message' => 'Ajuste rechazado correctamente.', 'ajuste' => $registro]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        return $usuario;
    }

    private function respuestaOperacion(OperacionInventario $operacion, string $mensaje): JsonResponse
    {
        return response()->json(['message' => $mensaje, 'operacion' => $operacion], 201);
    }

    /** @return array<string, array<int, mixed>> */
    private function reglasMovimiento(Empresa $empresa, bool $requiereCosto, bool $esSalida = false): array
    {
        $reglas = [
            'empresa_id' => ['prohibited'],
            'tipo_movimiento' => ['prohibited'],
            'movimiento_origen_id' => ['prohibited'],
            'asignaciones_lotes' => ['prohibited'],
            'asignaciones_series' => ['prohibited'],
            'lotes' => ['sometimes', 'array', 'max:100'],
            'almacen_id' => ['required', 'integer', 'min:1', $this->almacenActivoEn($empresa)],
            'producto_id' => ['required', 'integer', 'min:1', $this->productoActivoEn($empresa)],
            'cantidad' => ['required', 'numeric', 'decimal:0,6', 'gt:0', 'max:9999999999999999.999999'],
            'costo_unitario' => [$requiereCosto ? 'required' : 'prohibited', 'numeric', 'decimal:0,10', 'min:0', 'max:99999999999999.9999999999'],
            'referencia' => ['sometimes', 'nullable', 'string', 'max:100'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];

        if ($esSalida) {
            $reglas['lotes.*'] = ['required', 'array:lote_id,cantidad'];
            $reglas['lotes.*.lote_id'] = [
                'required', 'integer', 'min:1',
                Rule::exists('inventario_lotes', 'id')->where('empresa_id', $empresa->getKey()),
            ];
            $reglas['lotes.*.cantidad'] = ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'];
            $reglas['motivo_seleccion_lote'] = ['required_with:lotes', 'nullable', 'string', 'max:500'];
            $reglas['lotes.*.codigo_lote'] = ['prohibited'];
            $reglas['lotes.*.fecha_vencimiento'] = ['prohibited'];
            $reglas['lotes.*.series'] = ['prohibited'];
            $reglas['series'] = ['prohibited'];
        } else {
            $reglas['lotes.*'] = ['required', 'array:codigo_lote,cantidad,fecha_vencimiento,series'];
            $reglas['lotes.*.codigo_lote'] = ['required', 'string', 'max:100'];
            $reglas['lotes.*.cantidad'] = ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'];
            $reglas['lotes.*.fecha_vencimiento'] = ['sometimes', 'nullable', 'date_format:Y-m-d'];
            $reglas['lotes.*.lote_id'] = ['prohibited'];
            $reglas['lotes.*.movimiento_origen_id'] = ['prohibited'];
            $reglas['lotes.*.series'] = ['sometimes', 'array', 'max:1000'];
            $reglas['lotes.*.series.*'] = ['required', 'string', 'max:120', 'distinct'];
            $reglas['series'] = ['sometimes', 'array', 'max:1000'];
            $reglas['series.*'] = ['required', 'string', 'max:120', 'distinct'];
            $reglas['motivo_seleccion_lote'] = ['prohibited'];
        }

        return $reglas;
    }

    private function almacenActivoEn(Empresa $empresa): mixed
    {
        return Rule::exists('almacenes', 'id')->where(
            fn (Builder $consulta): Builder => $consulta
                ->where('empresa_id', $empresa->getKey())
                ->where('activo', true)
                ->whereNull('deleted_at')
        );
    }

    private function productoActivoEn(Empresa $empresa): mixed
    {
        return Rule::exists('productos', 'id')->where(
            fn (Builder $consulta): Builder => $consulta
                ->where('empresa_id', $empresa->getKey())
                ->where('tipo', 'producto')
                ->where('controla_existencias', true)
                ->where('activo', true)
                ->whereNull('deleted_at')
        );
    }
}
