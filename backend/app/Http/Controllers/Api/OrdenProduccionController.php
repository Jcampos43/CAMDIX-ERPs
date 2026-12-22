<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\FormulaProduccion;
use App\Models\FormulaProduccionVersion;
use App\Models\OrdenProduccion;
use App\Models\OrdenProduccionCancelacion;
use App\Models\OrdenProduccionComponente;
use App\Models\ReservaMaterialProduccion;
use App\Models\ResultadoPreliminarProduccion;
use App\Models\User;
use App\Services\ConsumoMaterialProduccionService;
use App\Services\MermaMaterialProduccionService;
use App\Services\ReporteCostosMaterialesProduccionService;
use App\Services\ReporteMermasProduccionService;
use App\Services\ReservaMaterialProduccionService;
use App\Support\CsvSeguro;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrdenProduccionController extends Controller
{
    private const CANTIDAD_MAXIMA = '9999999999999999.999999';

    public function index(Request $request): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'buscar' => ['sometimes', 'string', 'max:100'],
            'estado' => ['sometimes', Rule::in([OrdenProduccion::ESTADO_PLANIFICADA, OrdenProduccion::ESTADO_EN_PROCESO, OrdenProduccion::ESTADO_CANCELADA])],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = OrdenProduccion::query()
            ->where('empresa_id', $empresa->getKey())
            ->with(['componentes', 'cancelacion'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (isset($filtros['buscar'])) {
            $termino = $filtros['buscar'];
            $consulta->where(fn ($query) => $query->where('codigo', 'like', '%'.$termino.'%')
                ->orWhere('formula_codigo_snapshot', 'like', '%'.$termino.'%')
                ->orWhere('formula_nombre_snapshot', 'like', '%'.$termino.'%'));
        }

        if (isset($filtros['estado'])) {
            $consulta->where('estado', $filtros['estado']);
        }

        $ordenes = $consulta->paginate($filtros['por_pagina'] ?? 20);
        $ordenes->getCollection()->transform(fn (OrdenProduccion $orden): array => $this->representarOrden($orden));

        return response()->json(['ordenes' => $ordenes]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.planificar');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'codigo' => [
                'required', 'string', 'max:50',
                Rule::unique('ordenes_produccion', 'codigo')->where('empresa_id', $empresa->getKey()),
            ],
            'formula_produccion_id' => [
                'required', 'integer',
                Rule::exists('formulas_produccion', 'id')
                    ->where('empresa_id', $empresa->getKey())->where('activo', true)->whereNull('deleted_at'),
            ],
            'version_id' => [
                'required', 'integer',
                Rule::exists('formulas_produccion_versiones', 'id')
                    ->where('empresa_id', $empresa->getKey())->where('estado', FormulaProduccionVersion::ESTADO_PUBLICADA),
            ],
            'cantidad_objetivo' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'fecha_programada' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        $cantidadObjetivo = BigDecimal::of($datos['cantidad_objetivo']);
        if (! $cantidadObjetivo->isGreaterThan('0')) {
            throw ValidationException::withMessages(['cantidad_objetivo' => 'La cantidad objetivo debe ser mayor que cero.']);
        }

        try {
            $orden = DB::transaction(function () use ($empresa, $actor, $datos, $cantidadObjetivo): OrdenProduccion {
                $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
                $membresia = DB::table('empresa_usuario')
                    ->where('empresa_id', $bloqueada->getKey())
                    ->where('user_id', $actor->getKey())
                    ->where('activo', true)
                    ->lockForUpdate()
                    ->first();
                abort_unless($membresia !== null, 403, 'Se requiere una membresia activa para planificar la orden.');

                $formula = FormulaProduccion::query()
                    ->where('empresa_id', $bloqueada->getKey())
                    ->whereKey($datos['formula_produccion_id'])
                    ->where('activo', true)
                    ->lockForUpdate()
                    ->firstOrFail();

                $version = FormulaProduccionVersion::query()
                    ->where('empresa_id', $bloqueada->getKey())
                    ->where('formula_id', $formula->getKey())
                    ->whereKey($datos['version_id'])
                    ->where('estado', FormulaProduccionVersion::ESTADO_PUBLICADA)
                    ->lockForUpdate()
                    ->with(['unidadMedida', 'componentes.producto.unidadMedida'])
                    ->firstOrFail();

                $esVersionVigente = $formula->versionActual()->whereKey($version->getKey())->exists();
                abort_unless($esVersionVigente, 409, 'La version indicada ya no es la version publicada vigente de la formula.');

                $productoSalida = $bloqueada->productos()
                    ->whereKey($formula->producto_id)
                    ->where('tipo', 'producto')
                    ->where('controla_existencias', true)
                    ->where('activo', true)
                    ->whereNull('deleted_at')
                    ->lockForUpdate()
                    ->with('unidadMedida')
                    ->firstOrFail();
                abort_unless($productoSalida->unidadMedida?->activo, 409, 'La unidad del producto resultado esta inactiva.');
                abort_unless((string) $productoSalida->unidad_medida_id === (string) $version->unidad_medida_id, 409, 'La unidad de rendimiento ya no coincide con la unidad del producto resultado.');
                abort_if($version->componentes->isEmpty(), 409, 'La version publicada no contiene componentes planificables.');

                $idsProductos = $version->componentes->pluck('producto_id')->unique()->values();
                $productosActivos = $bloqueada->productos()
                    ->whereIn('id', $idsProductos)
                    ->where('tipo', 'producto')
                    ->where('controla_existencias', true)
                    ->where('activo', true)
                    ->whereNull('deleted_at')
                    ->lockForUpdate()
                    ->with('unidadMedida')
                    ->get()
                    ->keyBy('id');
                if ($productosActivos->count() !== $idsProductos->count()) {
                    abort(409, 'La version incluye componentes que ya no son productos inventariables activos de esta empresa.');
                }

                foreach ($productosActivos as $producto) {
                    abort_unless($producto->unidadMedida?->activo, 409, 'La unidad de un componente esta inactiva.');
                }

                $orden = new OrdenProduccion([
                    'codigo' => trim($datos['codigo']),
                    'estado' => OrdenProduccion::ESTADO_PLANIFICADA,
                    'cantidad_objetivo' => (string) $cantidadObjetivo,
                    'fecha_programada' => $datos['fecha_programada'] ?? null,
                    'formula_codigo_snapshot' => $formula->codigo,
                    'formula_nombre_snapshot' => $formula->nombre,
                    'version_numero_snapshot' => $version->numero_version,
                    'version_rendimiento_snapshot' => (string) $version->rendimiento,
                    'producto_codigo_snapshot' => $productoSalida->codigo,
                    'producto_nombre_snapshot' => $productoSalida->nombre,
                    'unidad_codigo_snapshot' => $version->unidadMedida->codigo,
                    'unidad_simbolo_snapshot' => $version->unidadMedida->simbolo,
                ]);
                $orden->empresa_id = $bloqueada->getKey();
                $orden->formula_produccion_id = $formula->getKey();
                $orden->formula_version_id = $version->getKey();
                $orden->producto_id = $productoSalida->getKey();
                $orden->unidad_medida_id = $version->unidad_medida_id;
                $orden->usuario_id = $actor->getKey();
                $orden->save();

                $rendimiento = BigDecimal::of((string) $version->rendimiento);
                foreach ($version->componentes as $componente) {
                    $producto = $productosActivos->get($componente->producto_id);
                    $cantidadBase = BigDecimal::of((string) $componente->cantidad);
                    $merma = BigDecimal::of((string) $componente->merma_porcentaje);
                    $cantidadRequerida = $cantidadBase
                        ->multipliedBy($cantidadObjetivo)
                        ->multipliedBy(BigDecimal::of('100')->plus($merma))
                        ->dividedBy($rendimiento->multipliedBy('100'), 6, RoundingMode::Ceiling);

                    if ($cantidadRequerida->isGreaterThan(self::CANTIDAD_MAXIMA)) {
                        throw ValidationException::withMessages([
                            'cantidad_objetivo' => 'El requerimiento calculado de un componente excede la precision admitida.',
                        ]);
                    }

                    $linea = new OrdenProduccionComponente;
                    $linea->empresa_id = $bloqueada->getKey();
                    $linea->formula_componente_id = $componente->getKey();
                    $linea->producto_id = $producto->getKey();
                    $linea->unidad_medida_id = $producto->unidad_medida_id;
                    $linea->numero_linea = $componente->numero_linea;
                    $linea->producto_codigo_snapshot = $producto->codigo;
                    $linea->producto_nombre_snapshot = $producto->nombre;
                    $linea->unidad_codigo_snapshot = $producto->unidadMedida->codigo;
                    $linea->unidad_simbolo_snapshot = $producto->unidadMedida->simbolo;
                    $linea->cantidad_base = (string) $cantidadBase;
                    $linea->merma_porcentaje = (string) $merma;
                    $linea->cantidad_requerida = (string) $cantidadRequerida;
                    $orden->componentes()->save($linea);
                }

                return $orden->load('componentes');
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El codigo ya existe en esta empresa.']);
        }

        return response()->json([
            'message' => 'Orden de produccion planificada. No se reservaron ni movieron existencias.',
            'orden' => $this->representarOrden($orden),
        ], 201);
    }

    public function show(Request $request, string $orden): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.ver');
        $empresa = $this->empresaDelContexto($request);
        $registro = OrdenProduccion::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($orden)
            ->with(['componentes', 'cancelacion'])
            ->firstOrFail();

        return response()->json(['orden' => $this->representarOrden($registro)]);
    }

    public function reservas(Request $request, string $orden, ReservaMaterialProduccionService $servicio): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        $empresa = $this->empresaDelContexto($request);
        $registro = OrdenProduccion::query()->where('empresa_id', $empresa->getKey())->whereKey($orden)->firstOrFail();

        return response()->json([
            'reservas' => array_map(fn (ReservaMaterialProduccion $reserva): array => $this->representarReserva($reserva),
                $servicio->listar($empresa, (int) $registro->getKey())),
        ]);
    }

    public function mermas(Request $request, ReporteMermasProduccionService $servicio): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'pagina' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $servicio->validarPeriodo($filtros['desde'], $filtros['hasta']);

        return response()->json([
            'reporte' => $servicio->consultar(
                $empresa,
                $filtros['desde'],
                $filtros['hasta'],
                $filtros['pagina'] ?? 1,
                $filtros['por_pagina'] ?? 20,
            ),
        ]);
    }

    public function exportarMermas(Request $request, ReporteMermasProduccionService $servicio): StreamedResponse
    {
        $this->authorize('reportes.exportar');
        $this->authorize('fabricacion.ordenes.ver');
        $empresa = $this->empresaDelContexto($request);
        $request->headers->set('Accept', 'application/json');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);
        $servicio->validarPeriodo($filtros['desde'], $filtros['hasta']);
        $filas = $servicio->exportar($empresa, $filtros['desde'], $filtros['hasta']);
        $nombre = 'mermas_produccion_'.$filtros['desde'].'_'.$filtros['hasta'].'.csv';

        return response()->streamDownload(static function () use ($filas): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'orden', 'producto_codigo', 'producto', 'almacen_codigo', 'almacen', 'cantidad',
                'motivo', 'usuario', 'movimiento_id', 'tipo_movimiento', 'registrada_at',
            ]);

            foreach ($filas as $fila) {
                fputcsv($salida, [
                    CsvSeguro::texto($fila['orden_codigo']),
                    CsvSeguro::texto($fila['producto_codigo']),
                    CsvSeguro::texto($fila['producto_nombre']),
                    CsvSeguro::texto($fila['almacen_codigo']),
                    CsvSeguro::texto($fila['almacen_nombre']),
                    $fila['cantidad'],
                    CsvSeguro::texto($fila['motivo']),
                    CsvSeguro::texto($fila['usuario_nombre']),
                    $fila['movimiento_id'],
                    CsvSeguro::texto($fila['tipo_movimiento']),
                    CsvSeguro::texto($fila['registrada_at']),
                ]);
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function costosOperativos(Request $request, string $orden, ReporteCostosMaterialesProduccionService $servicio): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.ver');
        $this->authorize('fabricacion.ordenes.costos.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        $empresa = $this->empresaDelContexto($request);

        return response()->json([
            'reporte' => $servicio->consultar($empresa, (int) $orden),
        ]);
    }

    public function reservarMateriales(Request $request, string $orden, ReservaMaterialProduccionService $servicio): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.planificar');
        $this->authorize('inventario.reservas.crear');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'componente_id' => ['required', 'integer', 'min:1'],
            'almacen_id' => ['required', 'integer', 'min:1'],
            'cantidad' => ['required', 'string', 'regex:/^\\d{1,16}(?:\\.\\d{1,6})?$/'],
            'clave_idempotencia' => ['required', 'string', 'min:1', 'max:100'],
        ]);

        $resultado = $servicio->reservar($empresa, $actor, (int) $orden, $datos);

        return response()->json([
            'message' => $resultado['repetida'] ? 'La reserva ya habia sido registrada.' : 'Material reservado para la orden de produccion.',
            'repetida' => $resultado['repetida'],
            'reserva' => $this->representarReserva($resultado['reserva']),
        ], $resultado['repetida'] ? 200 : 201);
    }

    public function liberarReservaMateriales(Request $request, string $orden, string $reserva, ReservaMaterialProduccionService $servicio): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.planificar');
        $this->authorize('inventario.reservas.liberar');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'cantidad' => ['required', 'string', 'regex:/^\\d{1,16}(?:\\.\\d{1,6})?$/'],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
            'clave_idempotencia' => ['required', 'string', 'min:1', 'max:100'],
        ]);
        $datos['motivo'] = trim($datos['motivo']);
        if ($datos['motivo'] === '') {
            throw ValidationException::withMessages(['motivo' => 'Indica un motivo para liberar material reservado.']);
        }

        $resultado = $servicio->liberar($empresa, $actor, (int) $orden, (int) $reserva, $datos);

        return response()->json([
            'message' => $resultado['repetida'] ? 'La liberacion ya habia sido registrada.' : 'Reserva de materiales liberada.',
            'repetida' => $resultado['repetida'],
            'reserva' => $this->representarReserva($resultado['reserva']),
        ]);
    }

    public function consumirMaterial(Request $request, string $orden, string $reserva, ConsumoMaterialProduccionService $servicio): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.consumir');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'asignaciones_lotes' => ['prohibited'],
            'asignaciones_series' => ['prohibited'],
            'cantidad' => ['required', 'string', 'regex:/^\\d{1,16}(?:\\.\\d{1,6})?$/'],
            'clave_idempotencia' => ['required', 'string', 'min:1', 'max:90'],
            'lotes' => ['sometimes', 'array', 'max:100'],
            'lotes.*' => ['required', 'array:lote_id,cantidad,series'],
            'lotes.*.lote_id' => [
                'required', 'integer', 'min:1',
                Rule::exists('inventario_lotes', 'id')->where('empresa_id', $empresa->getKey()),
            ],
            'lotes.*.cantidad' => ['required', 'string', 'regex:/^\\d{1,16}(?:\\.\\d{1,6})?$/'],
            'lotes.*.series' => ['sometimes', 'array', 'max:1000'],
            'lotes.*.series.*' => ['required', 'array:serie_id'],
            'lotes.*.series.*.serie_id' => [
                'required', 'integer', 'min:1',
                Rule::exists('inventario_series', 'id')->where('empresa_id', $empresa->getKey()),
            ],
            'series' => ['sometimes', 'array', 'max:1000'],
            'series.*' => ['required', 'array:serie_id'],
            'series.*.serie_id' => [
                'required', 'integer', 'min:1',
                Rule::exists('inventario_series', 'id')->where('empresa_id', $empresa->getKey()),
            ],
            'motivo_seleccion_lote' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $resultado = $servicio->consumir($empresa, $actor, (int) $orden, (int) $reserva, $datos);
        $consumo = $resultado['consumo'];

        return response()->json([
            'message' => $resultado['repetida'] ? 'El consumo ya habia sido registrado.' : 'Consumo de material registrado en el kardex.',
            'repetida' => $resultado['repetida'],
            'consumo' => [
                'id' => (int) $consumo->getKey(),
                'orden_produccion_id' => (int) $consumo->orden_produccion_id,
                'reserva_material_id' => (int) $consumo->reserva_material_id,
                'movimiento_id' => (int) $consumo->movimiento_id,
                'cantidad' => (string) $consumo->cantidad,
                'costo_unitario_snapshot' => (string) $consumo->costo_unitario_snapshot,
                'costo_total_snapshot' => (string) $consumo->costo_total_snapshot,
                'tipo_movimiento' => $consumo->movimiento?->tipo,
                'created_at' => $consumo->created_at,
            ],
        ], $resultado['repetida'] ? 200 : 201);
    }

    public function registrarMermaMaterial(Request $request, string $orden, string $reserva, MermaMaterialProduccionService $servicio): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.registrar_mermas');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'cantidad' => ['required', 'string', 'regex:/^\\d{1,16}(?:\\.\\d{1,6})?$/'],
            'motivo' => ['required', 'string', 'max:500'],
            'clave_idempotencia' => ['required', 'string', 'min:1', 'max:90'],
        ]);
        $datos['motivo'] = trim($datos['motivo']);
        if ($datos['motivo'] === '') {
            throw ValidationException::withMessages(['motivo' => 'Indica el motivo de la merma.']);
        }

        $resultado = $servicio->registrar($empresa, $actor, (int) $orden, (int) $reserva, $datos);
        $merma = $resultado['merma'];

        return response()->json([
            'message' => $resultado['repetida'] ? 'La merma ya habia sido registrada.' : 'Merma de material registrada en el kardex.',
            'repetida' => $resultado['repetida'],
            'merma' => [
                'id' => (int) $merma->getKey(),
                'orden_produccion_id' => (int) $merma->orden_produccion_id,
                'reserva_material_id' => (int) $merma->reserva_material_id,
                'movimiento_id' => (int) $merma->movimiento_id,
                'cantidad' => (string) $merma->cantidad,
                'motivo' => $merma->motivo,
                'costo_unitario_snapshot' => (string) $merma->costo_unitario_snapshot,
                'costo_total_snapshot' => (string) $merma->costo_total_snapshot,
                'tipo_movimiento' => $merma->movimiento?->tipo,
                'created_at' => $merma->created_at,
            ],
        ], $resultado['repetida'] ? 200 : 201);
    }

    public function cancelar(Request $request, string $orden): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.cancelar');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'motivo' => ['required', 'string', 'max:500'],
        ]);
        $motivo = trim($datos['motivo']);
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Indica un motivo para cancelar la orden.']);
        }

        $resultado = DB::transaction(function () use ($empresa, $actor, $orden, $motivo): array {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 404);

            $membresia = DB::table('empresa_usuario')
                ->where('empresa_id', $bloqueada->getKey())
                ->where('user_id', $actor->getKey())
                ->where('activo', true)
                ->lockForUpdate()
                ->first();
            abort_unless($membresia !== null, 403, 'Se requiere una membresia activa para cancelar la orden.');

            $registro = OrdenProduccion::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->whereKey($orden)
                ->lockForUpdate()
                ->firstOrFail();

            if ($registro->estado === OrdenProduccion::ESTADO_CANCELADA) {
                $registro->load(['componentes', 'cancelacion']);
                abort_unless($registro->cancelacion !== null, 409, 'La orden tiene estado cancelado sin su registro de auditoria.');

                return ['orden' => $registro, 'repetida' => true];
            }

            if (Schema::hasTable('resultados_preliminares_produccion')
                && ResultadoPreliminarProduccion::query()->where('empresa_id', $bloqueada->getKey())
                    ->where('orden_produccion_id', $registro->getKey())->exists()) {
                abort(409, 'La orden conserva historial inmutable de resultados preliminares y no se puede cancelar.');
            }

            abort_unless($registro->estado === OrdenProduccion::ESTADO_PLANIFICADA, 409, 'Solo se pueden cancelar ordenes que siguen planificadas.');

            if (Schema::hasTable('reservas_materiales_produccion') && DB::table('reservas_materiales_produccion')->where('empresa_id', $bloqueada->getKey())
                ->where('orden_produccion_id', $registro->getKey())
                ->whereIn('estado', ['activa', 'parcial'])
                ->exists()) {
                abort(409, 'Libera las reservas activas de materiales antes de cancelar la orden.');
            }

            $cancelacion = new OrdenProduccionCancelacion;
            $cancelacion->empresa_id = $bloqueada->getKey();
            $cancelacion->orden_produccion_id = $registro->getKey();
            $cancelacion->usuario_id = $actor->getKey();
            $cancelacion->motivo = $motivo;
            $cancelacion->cancelada_at = now();
            $cancelacion->save();

            $registro->estado = OrdenProduccion::ESTADO_CANCELADA;
            $registro->save();
            $registro->setRelation('cancelacion', $cancelacion);
            $registro->load('componentes');

            return ['orden' => $registro, 'repetida' => false];
        });

        return response()->json([
            'message' => $resultado['repetida'] ? 'La orden ya estaba cancelada.' : 'Orden de produccion cancelada. No se afecto el inventario.',
            'orden' => $this->representarOrden($resultado['orden']),
        ]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial validado.');

        return $empresa;
    }

    /** @return array<string, mixed> */
    private function representarOrden(OrdenProduccion $orden): array
    {
        return [
            'id' => $orden->getKey(),
            'codigo' => $orden->codigo,
            'estado' => $orden->estado,
            'cancelacion' => $orden->relationLoaded('cancelacion') && $orden->cancelacion !== null ? [
                'motivo' => $orden->cancelacion->motivo,
                'cancelada_at' => $orden->cancelacion->cancelada_at?->toISOString(),
                'usuario_id' => (int) $orden->cancelacion->usuario_id,
            ] : null,
            'cantidad_objetivo' => (string) $orden->cantidad_objetivo,
            'fecha_programada' => $orden->fecha_programada?->format('Y-m-d'),
            'formula' => [
                'id' => (int) $orden->formula_produccion_id,
                'codigo' => $orden->formula_codigo_snapshot,
                'nombre' => $orden->formula_nombre_snapshot,
            ],
            'version' => [
                'id' => (int) $orden->formula_version_id,
                'numero_version' => (int) $orden->version_numero_snapshot,
                'rendimiento' => (string) $orden->version_rendimiento_snapshot,
                'unidad_medida' => [
                    'codigo' => $orden->unidad_codigo_snapshot,
                    'simbolo' => $orden->unidad_simbolo_snapshot,
                ],
                'componentes' => $this->representarComponentes($orden),
            ],
            'producto' => [
                'id' => (int) $orden->producto_id,
                'codigo' => $orden->producto_codigo_snapshot,
                'nombre' => $orden->producto_nombre_snapshot,
            ],
            'componentes' => $this->representarComponentes($orden),
            'created_at' => $orden->created_at?->toISOString(),
        ];
    }

    /** @return array<string, mixed> */
    private function representarReserva(ReservaMaterialProduccion $reserva): array
    {
        return [
            'id' => (int) $reserva->getKey(),
            'orden_produccion_id' => (int) $reserva->orden_produccion_id,
            'componente' => [
                'id' => (int) $reserva->componente_id,
                'producto_codigo' => $reserva->componente?->producto_codigo_snapshot,
                'producto_nombre' => $reserva->componente?->producto_nombre_snapshot,
                'cantidad_requerida' => (string) $reserva->componente?->cantidad_requerida,
            ],
            'producto_id' => (int) $reserva->producto_id,
            'producto_codigo' => $reserva->componente?->producto_codigo_snapshot,
            'producto_nombre' => $reserva->componente?->producto_nombre_snapshot,
            'controla_lotes' => (bool) $reserva->producto?->controla_lotes,
            'controla_series' => (bool) $reserva->producto?->controla_series,
            'almacen' => $reserva->almacen === null ? null : [
                'id' => (int) $reserva->almacen_id,
                'codigo' => $reserva->almacen->codigo,
                'nombre' => $reserva->almacen->nombre,
            ],
            'cantidad_reservada' => (string) $reserva->cantidad_reservada,
            'cantidad_liberada' => (string) $reserva->cantidad_liberada,
            'cantidad_consumida' => (string) $reserva->cantidad_consumida,
            'cantidad_mermada' => (string) ($reserva->cantidad_mermada ?? '0.000000'),
            'cantidad_activa' => (string) BigDecimal::of((string) $reserva->cantidad_reservada)
                ->minus((string) $reserva->cantidad_consumida)
                ->minus((string) ($reserva->cantidad_mermada ?? '0'))
                ->minus((string) $reserva->cantidad_liberada)->toScale(6, RoundingMode::Unnecessary),
            'estado' => $reserva->estado,
            'eventos' => $reserva->relationLoaded('eventos') ? $reserva->eventos->map(fn (object $evento): array => [
                'tipo' => $evento->tipo,
                'cantidad' => (string) $evento->cantidad,
                'motivo' => $evento->motivo,
                'created_at' => $evento->created_at,
            ])->all() : [],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function representarComponentes(OrdenProduccion $orden): array
    {
        return $orden->relationLoaded('componentes')
            ? $orden->componentes->map(fn (OrdenProduccionComponente $componente): array => [
                'id' => $componente->getKey(),
                'formula_componente_id' => (int) $componente->formula_componente_id,
                'numero_linea' => (int) $componente->numero_linea,
                'producto' => [
                    'id' => (int) $componente->producto_id,
                    'codigo' => $componente->producto_codigo_snapshot,
                    'nombre' => $componente->producto_nombre_snapshot,
                ],
                'unidad_medida' => [
                    'codigo' => $componente->unidad_codigo_snapshot,
                    'simbolo' => $componente->unidad_simbolo_snapshot,
                ],
                'cantidad_base' => (string) $componente->cantidad_base,
                'merma_porcentaje' => (string) $componente->merma_porcentaje,
                'cantidad_requerida' => (string) $componente->cantidad_requerida,
            ])->all()
            : [];
    }
}
