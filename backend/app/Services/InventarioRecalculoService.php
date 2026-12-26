<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\RecalculoInventario;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Coordina simulaciones y versiones inmutables del Kardex efectivo.
 *
 * Las escrituras solamente crean historia de proyección y mueven los punteros
 * activos dentro de una transacción. No editan movimientos, operaciones,
 * documentos, asignaciones de lote/serie ni snapshots contables/productivos.
 */
class InventarioRecalculoService
{
    public function __construct(
        private readonly CalculadorProyeccionKardexInventario $calculador,
        private readonly InventarioImpactoRecalculoService $impactos,
    ) {}

    /**
     * Lista operaciones con movimientos, filtradas estrictamente por empresa.
     *
     * @param  array{producto_id?:int,almacen_id?:int,desde?:string,hasta?:string,page?:int,por_pagina?:int}  $filtros
     */
    public function listar(Empresa $empresa, array $filtros = []): LengthAwarePaginator
    {
        return DB::transaction(function () use ($empresa, $filtros): LengthAwarePaginator {
            $consulta = DB::table('operaciones_inventario as operacion')
                ->join('movimientos_inventario as movimiento', function ($join): void {
                    $join->on('movimiento.empresa_id', '=', 'operacion.empresa_id')
                        ->on('movimiento.operacion_id', '=', 'operacion.id');
                })
                ->leftJoin('proyecciones_inventario_actuales as actual', function ($join): void {
                    $join->on('actual.empresa_id', '=', 'movimiento.empresa_id')
                        ->on('actual.almacen_id', '=', 'movimiento.almacen_id')
                        ->on('actual.producto_id', '=', 'movimiento.producto_id');
                })
                ->leftJoin('recalculo_inventario_detalles as version_activa', function ($join): void {
                    $join->on('version_activa.empresa_id', '=', 'movimiento.empresa_id')
                        ->on('version_activa.recalculo_id', '=', 'actual.recalculo_id')
                        ->on('version_activa.movimiento_id', '=', 'movimiento.id');
                })
                ->where('operacion.empresa_id', $empresa->getKey())
                ->select([
                    'operacion.id as operacion_inventario_id',
                    'operacion.tipo',
                    'operacion.referencia',
                    'operacion.fecha_efectiva as fecha_efectiva_original',
                    'operacion.created_at as creado_at',
                ])
                ->selectRaw('COALESCE(version_activa.fecha_efectiva, operacion.fecha_efectiva, operacion.created_at) as fecha_efectiva_vigente')
                ->selectRaw('COUNT(DISTINCT movimiento.id) as movimientos_count')
                ->groupBy('operacion.id', 'operacion.tipo', 'operacion.referencia', 'operacion.fecha_efectiva', 'operacion.created_at')
                ->groupByRaw('COALESCE(version_activa.fecha_efectiva, operacion.fecha_efectiva, operacion.created_at)');

            foreach (['producto_id' => 'movimiento.producto_id', 'almacen_id' => 'movimiento.almacen_id'] as $filtro => $columna) {
                if (isset($filtros[$filtro])) {
                    $consulta->where($columna, (int) $filtros[$filtro]);
                }
            }

            $zonaHoraria = $empresa->zona_horaria ?: config('app.timezone', 'UTC');
            if (isset($filtros['desde'])) {
                $desdeUtc = CarbonImmutable::createFromFormat('!Y-m-d', $filtros['desde'], $zonaHoraria)->utc()->format('Y-m-d H:i:s');
                $consulta->whereRaw('COALESCE(version_activa.fecha_efectiva, operacion.fecha_efectiva, operacion.created_at) >= ?', [$desdeUtc]);
            }
            if (isset($filtros['hasta'])) {
                $hastaUtc = CarbonImmutable::createFromFormat('!Y-m-d', $filtros['hasta'], $zonaHoraria)->addDay()->utc()->format('Y-m-d H:i:s');
                $consulta->whereRaw('COALESCE(version_activa.fecha_efectiva, operacion.fecha_efectiva, operacion.created_at) < ?', [$hastaUtc]);
            }

            $paginador = $consulta
                ->orderByRaw('COALESCE(version_activa.fecha_efectiva, operacion.fecha_efectiva, operacion.created_at) DESC')
                ->orderByDesc('operacion.id')
                ->paginate(min(max((int) ($filtros['por_pagina'] ?? 25), 1), 100));

            $operaciones = collect($paginador->items());
            $ids = $operaciones->pluck('operacion_inventario_id')->map(fn ($id): int => (int) $id)->all();
            if ($ids === []) {
                return $paginador;
            }

            $movimientos = DB::table('movimientos_inventario as movimiento')
                ->join('almacenes as almacen', function ($join): void {
                    $join->on('almacen.empresa_id', '=', 'movimiento.empresa_id')
                        ->on('almacen.id', '=', 'movimiento.almacen_id');
                })
                ->join('productos as producto', function ($join): void {
                    $join->on('producto.empresa_id', '=', 'movimiento.empresa_id')
                        ->on('producto.id', '=', 'movimiento.producto_id');
                })
                ->where('movimiento.empresa_id', $empresa->getKey())
                ->whereIn('movimiento.operacion_id', $ids)
                ->get([
                    'movimiento.id', 'movimiento.operacion_id', 'movimiento.almacen_id', 'movimiento.producto_id',
                    'almacen.codigo as almacen_codigo', 'almacen.nombre as almacen_nombre',
                    'producto.codigo as producto_codigo', 'producto.nombre as producto_nombre',
                ])
                ->groupBy('operacion_id');
            $recalculos = DB::table('recalculos_inventario')
                ->where('empresa_id', $empresa->getKey())
                ->whereIn('operacion_inventario_id', $ids)
                ->orderByDesc('version')
                ->get(['operacion_inventario_id', 'version', 'created_at'])
                ->unique('operacion_inventario_id')
                ->keyBy('operacion_inventario_id');

            $paginador->setCollection($operaciones->map(function (object $operacion) use ($movimientos, $recalculos, $empresa): object {
                $filas = $movimientos->get((int) $operacion->operacion_inventario_id, collect());
                $operacion->almacenes = $filas->unique('almacen_id')->map(fn (object $fila): array => [
                    'id' => (int) $fila->almacen_id,
                    'codigo' => (string) $fila->almacen_codigo,
                    'nombre' => (string) $fila->almacen_nombre,
                ])->values()->all();
                $operacion->productos = $filas->unique('producto_id')->map(fn (object $fila): array => [
                    'id' => (int) $fila->producto_id,
                    'codigo' => (string) $fila->producto_codigo,
                    'nombre' => (string) $fila->producto_nombre,
                ])->values()->all();
                foreach (['fecha_efectiva_original', 'fecha_efectiva_vigente', 'creado_at'] as $campoFecha) {
                    $valor = $operacion->{$campoFecha};
                    if ($valor !== null) {
                        $operacion->{$campoFecha} = $this->fechaPersistidaUtc((string) $valor)
                            ->setTimezone($empresa->zona_horaria ?: config('app.timezone', 'UTC'))
                            ->format('Y-m-d H:i:s');
                    }
                }
                $recalculo = $recalculos->get((int) $operacion->operacion_inventario_id);
                $operacion->recalculo_version_actual = $recalculo === null ? null : (int) $recalculo->version;
                $operacion->ultimo_recalculo_at = $recalculo?->created_at;

                return $operacion;
            }));

            return $paginador;
        }, 3);
    }

    /**
     * Consulta las versiones aplicadas sin recalcular ni alterar su contenido.
     *
     * @param  array{producto_id?:int,almacen_id?:int,desde?:string,hasta?:string,page?:int,por_pagina?:int}  $filtros
     */
    public function historial(Empresa $empresa, array $filtros = []): LengthAwarePaginator
    {
        return DB::transaction(function () use ($empresa, $filtros): LengthAwarePaginator {
            $consulta = RecalculoInventario::query()
                ->where('empresa_id', $empresa->getKey())
                ->with([
                    'usuario:id,name',
                    'operacionInventario:id,empresa_id,tipo,referencia',
                ])
                ->withCount(['detalles' => fn ($query) => $query->where('empresa_id', $empresa->getKey())]);

            if (isset($filtros['producto_id']) || isset($filtros['almacen_id'])) {
                $consulta->whereHas('detalles', function ($query) use ($empresa, $filtros): void {
                    $query->where('empresa_id', $empresa->getKey());
                    foreach (['producto_id', 'almacen_id'] as $campo) {
                        if (isset($filtros[$campo])) {
                            $query->where($campo, (int) $filtros[$campo]);
                        }
                    }
                });
            }

            $zonaHoraria = $empresa->zona_horaria ?: config('app.timezone', 'UTC');
            if (isset($filtros['desde'])) {
                $desdeUtc = CarbonImmutable::createFromFormat('!Y-m-d', $filtros['desde'], $zonaHoraria)->utc()->format('Y-m-d H:i:s');
                $consulta->where('fecha_efectiva_nueva', '>=', $desdeUtc);
            }
            if (isset($filtros['hasta'])) {
                $hastaUtc = CarbonImmutable::createFromFormat('!Y-m-d', $filtros['hasta'], $zonaHoraria)->addDay()->utc()->format('Y-m-d H:i:s');
                $consulta->where('fecha_efectiva_nueva', '<', $hastaUtc);
            }

            $paginador = $consulta
                ->orderByDesc('version')
                ->paginate(min(max((int) ($filtros['por_pagina'] ?? 20), 1), 100));
            $ids = collect($paginador->items())->pluck('id')->map(fn ($id): int => (int) $id)->all();
            if ($ids === []) {
                return $paginador;
            }

            $streamsTotales = DB::table('recalculo_inventario_detalles')
                ->where('empresa_id', $empresa->getKey())
                ->whereIn('recalculo_id', $ids)
                ->get(['recalculo_id', 'almacen_id', 'producto_id'])
                ->groupBy('recalculo_id')
                ->map(fn (Collection $filas): int => $filas->map(fn (object $fila): string => $fila->almacen_id.':'.$fila->producto_id)->unique()->count());
            $streamsActivos = DB::table('proyecciones_inventario_actuales')
                ->where('empresa_id', $empresa->getKey())
                ->whereIn('recalculo_id', $ids)
                ->selectRaw('recalculo_id, COUNT(*) as streams_activos')
                ->groupBy('recalculo_id')
                ->pluck('streams_activos', 'recalculo_id');

            $paginador->setCollection(collect($paginador->items())->map(function (RecalculoInventario $recalculo) use ($streamsTotales, $streamsActivos): array {
                $total = (int) $streamsTotales->get($recalculo->getKey(), 0);
                $activos = (int) $streamsActivos->get($recalculo->getKey(), 0);

                return [
                    'id' => $recalculo->getKey(),
                    'version' => $recalculo->version,
                    'estado' => $recalculo->estado,
                    'operacion_inventario_id' => $recalculo->operacion_inventario_id,
                    'operacion' => $recalculo->operacionInventario,
                    'usuario' => $recalculo->usuario,
                    'fecha_efectiva_anterior' => $recalculo->fecha_efectiva_anterior,
                    'fecha_efectiva_nueva' => $recalculo->fecha_efectiva_nueva,
                    'motivo' => $recalculo->motivo,
                    'hash_proyeccion' => $recalculo->hash_proyeccion,
                    'documentos_afectados' => $recalculo->documentos_afectados,
                    'movimientos_count' => $recalculo->detalles_count,
                    'streams_total' => $total,
                    'streams_activos' => $activos,
                    'activo_en_todos_los_streams' => $total > 0 && $activos === $total,
                    'created_at' => $recalculo->created_at,
                ];
            }));

            return $paginador;
        }, 3);
    }

    /**
     * Devuelve el snapshot inmutable de una versión dentro de la empresa activa.
     *
     * @param  array{page?:int,por_pagina?:int}  $filtros
     * @return array{recalculo:RecalculoInventario,detalles:LengthAwarePaginator}
     */
    public function detalleHistorial(Empresa $empresa, int $recalculoId, array $filtros = []): array
    {
        return DB::transaction(function () use ($empresa, $recalculoId, $filtros): array {
            $recalculo = RecalculoInventario::query()
                ->where('empresa_id', $empresa->getKey())
                ->with([
                    'usuario:id,name',
                    'operacionInventario:id,empresa_id,tipo,referencia',
                ])
                ->findOrFail($recalculoId);

            $detalles = DB::table('recalculo_inventario_detalles as detalle')
                ->join('movimientos_inventario as movimiento', function ($join): void {
                    $join->on('movimiento.empresa_id', '=', 'detalle.empresa_id')
                        ->on('movimiento.id', '=', 'detalle.movimiento_id');
                })
                ->join('operaciones_inventario as operacion', function ($join): void {
                    $join->on('operacion.empresa_id', '=', 'movimiento.empresa_id')
                        ->on('operacion.id', '=', 'movimiento.operacion_id');
                })
                ->join('almacenes as almacen', function ($join): void {
                    $join->on('almacen.empresa_id', '=', 'detalle.empresa_id')
                        ->on('almacen.id', '=', 'detalle.almacen_id');
                })
                ->join('productos as producto', function ($join): void {
                    $join->on('producto.empresa_id', '=', 'detalle.empresa_id')
                        ->on('producto.id', '=', 'detalle.producto_id');
                })
                ->where('detalle.empresa_id', $empresa->getKey())
                ->where('detalle.recalculo_id', $recalculo->getKey())
                ->orderBy('detalle.fecha_efectiva')
                ->orderBy('detalle.movimiento_id')
                ->select([
                    'detalle.id', 'detalle.recalculo_id', 'detalle.movimiento_id',
                    'detalle.almacen_id', 'almacen.codigo as almacen_codigo', 'almacen.nombre as almacen_nombre',
                    'detalle.producto_id', 'producto.codigo as producto_codigo', 'producto.nombre as producto_nombre',
                    'movimiento.tipo as tipo_movimiento', 'operacion.tipo as tipo_operacion', 'operacion.referencia',
                    'detalle.fecha_efectiva', 'detalle.sentido', 'detalle.cantidad',
                    'detalle.cantidad_anterior', 'detalle.cantidad_posterior', 'detalle.costo_unitario',
                    'detalle.costo_total', 'detalle.costo_promedio_anterior', 'detalle.costo_promedio_posterior',
                    'detalle.diferencia_valorizada',
                ])
                ->paginate(min(max((int) ($filtros['por_pagina'] ?? 100), 1), 100));

            return ['recalculo' => $recalculo, 'detalles' => $detalles];
        }, 3);
    }

    /**
     * @param  array{operacion_inventario_id:int,fecha_efectiva:string,motivo:string,clave_idempotencia:string,hash_proyeccion?:string}  $datos
     * @return array<string,mixed>
     */
    public function simular(Empresa $empresa, User $usuario, array $datos): array
    {
        return DB::transaction(function () use ($empresa, $usuario, $datos): array {
            [$empresaBloqueada, $operacion] = $this->bloquearContexto($empresa, $usuario, (int) $datos['operacion_inventario_id']);
            $proyeccion = $this->proyectar($empresaBloqueada, $operacion, $datos['fecha_efectiva']);

            return $this->respuestaProyeccion($empresaBloqueada, $operacion, $datos, $proyeccion);
        }, 3);
    }

    /**
     * Aplica una nueva versión completa de los streams vinculados de una operación.
     *
     * @param  array{operacion_inventario_id:int,fecha_efectiva:string,motivo:string,clave_idempotencia:string,hash_proyeccion?:string}  $datos
     * @return array{recalculo:RecalculoInventario, idempotente:bool, proyeccion:array<string,mixed>}
     */
    public function aplicar(Empresa $empresa, User $usuario, array $datos): array
    {
        return DB::transaction(function () use ($empresa, $usuario, $datos): array {
            [$empresaBloqueada, $operacion] = $this->bloquearContexto($empresa, $usuario, (int) $datos['operacion_inventario_id']);
            $hashSolicitud = $this->hashSolicitud($empresaBloqueada, $operacion, $datos['fecha_efectiva'], $datos['motivo']);
            $existente = RecalculoInventario::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('clave_idempotencia', $datos['clave_idempotencia'])
                ->lockForUpdate()
                ->first();

            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->hash_solicitud, $hashSolicitud), 409, 'La clave de idempotencia ya se utilizó con una solicitud diferente.');

                return [
                    'recalculo' => $existente->load('detalles'),
                    'idempotente' => true,
                    'proyeccion' => ['hash_proyeccion' => $existente->hash_proyeccion],
                ];
            }

            abort_unless(isset($datos['hash_proyeccion']) && preg_match('/^[a-f0-9]{64}$/', (string) $datos['hash_proyeccion']) === 1, 422, 'Se requiere el hash de la simulación que se desea aplicar.');
            $proyeccion = $this->proyectar($empresaBloqueada, $operacion, $datos['fecha_efectiva']);
            abort_unless(hash_equals($proyeccion['hash_proyeccion'], (string) $datos['hash_proyeccion']), 409, 'El Kardex cambió desde la simulación. Genere una nueva simulación antes de aplicar.');

            $version = ((int) DB::table('recalculos_inventario')->where('empresa_id', $empresaBloqueada->getKey())->max('version')) + 1;
            $recalculo = RecalculoInventario::query()->create([
                'empresa_id' => $empresaBloqueada->getKey(),
                'usuario_id' => $usuario->getKey(),
                'operacion_inventario_id' => $operacion->id,
                'version' => $version,
                'clave_idempotencia' => $datos['clave_idempotencia'],
                'hash_solicitud' => $hashSolicitud,
                'hash_proyeccion' => $proyeccion['hash_proyeccion'],
                'fecha_efectiva_anterior' => $proyeccion['fecha_efectiva_anterior'],
                'fecha_efectiva_nueva' => $this->normalizarFecha($empresaBloqueada, $datos['fecha_efectiva']),
                'motivo' => trim($datos['motivo']),
                'estado' => 'aplicado',
                'documentos_afectados' => $proyeccion['documentos_afectados'],
            ]);

            $detalles = [];
            foreach ($proyeccion['movimientos'] as $movimiento) {
                $detalles[] = [
                    'empresa_id' => $empresaBloqueada->getKey(),
                    'recalculo_id' => $recalculo->getKey(),
                    'movimiento_id' => $movimiento['movimiento_id'],
                    'almacen_id' => $movimiento['almacen_id'],
                    'producto_id' => $movimiento['producto_id'],
                    'fecha_efectiva' => CarbonImmutable::parse($movimiento['fecha_efectiva'])->utc()->format('Y-m-d H:i:s'),
                    'sentido' => $movimiento['sentido'],
                    'cantidad' => $movimiento['cantidad'],
                    'cantidad_anterior' => $movimiento['cantidad_anterior'],
                    'cantidad_posterior' => $movimiento['cantidad_posterior'],
                    'costo_unitario' => $movimiento['costo_unitario'],
                    'costo_total' => $movimiento['costo_total'],
                    'costo_promedio_anterior' => $movimiento['costo_promedio_anterior'],
                    'costo_promedio_posterior' => $movimiento['costo_promedio_posterior'],
                    'diferencia_valorizada' => $movimiento['diferencia_valorizada'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            foreach (array_chunk($detalles, 500) as $fragmento) {
                DB::table('recalculo_inventario_detalles')->insert($fragmento);
            }

            foreach ($proyeccion['saldos_por_stream'] as $saldo) {
                $existencia = DB::table('existencias_almacen')
                    ->where('empresa_id', $empresaBloqueada->getKey())
                    ->where('almacen_id', $saldo['almacen_id'])
                    ->where('producto_id', $saldo['producto_id'])
                    ->lockForUpdate()
                    ->first();
                abort_unless($existencia !== null, 409, 'Falta la existencia materializada de un stream con movimientos; el replay no puede activar una proyección incompleta.');
                DB::table('existencias_almacen')->where('id', $existencia->id)->update([
                    'cantidad' => $saldo['cantidad'],
                    'costo_promedio' => $saldo['costo_promedio'],
                    'updated_at' => now(),
                ]);

                $actual = DB::table('proyecciones_inventario_actuales')
                    ->where('empresa_id', $empresaBloqueada->getKey())
                    ->where('almacen_id', $saldo['almacen_id'])
                    ->where('producto_id', $saldo['producto_id'])
                    ->lockForUpdate()
                    ->first();
                $datosPuntero = [
                    'recalculo_id' => $recalculo->getKey(),
                    'version' => $version,
                    'cantidad' => $saldo['cantidad'],
                    'costo_promedio' => $saldo['costo_promedio'],
                    'valor_total' => $saldo['valor'],
                    'updated_at' => now(),
                ];
                if ($actual === null) {
                    DB::table('proyecciones_inventario_actuales')->insert([
                        'empresa_id' => $empresaBloqueada->getKey(),
                        'almacen_id' => $saldo['almacen_id'],
                        'producto_id' => $saldo['producto_id'],
                        ...$datosPuntero,
                    ]);
                } else {
                    DB::table('proyecciones_inventario_actuales')->where('id', $actual->id)->update($datosPuntero);
                }
            }

            return [
                'recalculo' => $recalculo->load('detalles'),
                'idempotente' => false,
                'proyeccion' => $proyeccion,
            ];
        }, 3);
    }

    /** @return array{Empresa,object} */
    private function bloquearContexto(Empresa $empresa, User $usuario, int $operacionId): array
    {
        abort_unless($empresa->exists && $empresa->getKey() !== null, 404, 'No se encontró la empresa activa.');
        $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->first();
        abort_unless($bloqueada?->activo, 409, 'La empresa no está activa.');
        $membresia = EmpresaUsuario::query()
            ->where('empresa_id', $bloqueada->getKey())
            ->where('user_id', $usuario->getKey())
            ->lockForUpdate()
            ->first();
        abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');

        $operacion = DB::table('operaciones_inventario')
            ->where('empresa_id', $bloqueada->getKey())
            ->where('id', $operacionId)
            ->lockForUpdate()
            ->first();
        abort_unless($operacion !== null, 404, 'No se encontró la operación de inventario.');

        return [$bloqueada, $operacion];
    }

    /**
     * Simula el replay para la operación y todo componente de streams enlazados.
     * Los pares de origen se resuelven con costos proyectados, no con snapshots viejos.
     *
     * @return array<string,mixed>
     */
    private function proyectar(Empresa $empresa, object $operacionObjetivo, string $fechaSolicitada): array
    {
        $fechaNueva = $this->normalizarFecha($empresa, $fechaSolicitada);
        $streams = DB::table('movimientos_inventario')
            ->where('empresa_id', $empresa->getKey())
            ->where('operacion_id', $operacionObjetivo->id)
            ->get(['almacen_id', 'producto_id'])
            ->map(fn (object $fila): string => $this->claveStream((int) $fila->almacen_id, (int) $fila->producto_id))
            ->unique()->values()->all();
        abort_if($streams === [], 409, 'La operación no tiene movimientos que puedan recalcularse.');

        $movimientos = collect();
        $pares = [];
        $visitados = [];
        while (true) {
            $nuevos = array_values(array_diff($streams, $visitados));
            if ($nuevos === []) {
                break;
            }
            $visitados = [...$visitados, ...$nuevos];
            $condiciones = array_map(fn (string $clave): array => array_map('intval', explode(':', $clave)), $nuevos);
            $consulta = DB::table('movimientos_inventario as movimiento')
                ->join('operaciones_inventario as operacion', function ($join): void {
                    $join->on('operacion.empresa_id', '=', 'movimiento.empresa_id')
                        ->on('operacion.id', '=', 'movimiento.operacion_id');
                })
                ->where('movimiento.empresa_id', $empresa->getKey())
                ->where(function (Builder $q) use ($condiciones): void {
                    foreach ($condiciones as [$almacenId, $productoId]) {
                        $q->orWhere(fn (Builder $stream): Builder => $stream->where('movimiento.almacen_id', $almacenId)->where('movimiento.producto_id', $productoId));
                    }
                })
                ->orderBy('movimiento.id')
                ->get([
                    'movimiento.id', 'movimiento.operacion_id', 'movimiento.almacen_id', 'movimiento.producto_id',
                    'movimiento.tipo', 'movimiento.cantidad', 'movimiento.cantidad_anterior', 'movimiento.cantidad_posterior',
                    'movimiento.costo_unitario', 'movimiento.costo_total', 'movimiento.costo_promedio_anterior',
                    'operacion.fecha_efectiva', 'operacion.created_at as operacion_created_at',
                ]);
            $movimientos = $movimientos->concat($consulta)->unique('id')->values();
            $idsLote = $consulta->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $dependencias = $this->buscarParesDependencia($empresa, $idsLote);
            foreach ($dependencias as $par) {
                $pares[$par['destino_id']] = $par['origen_id'];
                foreach ([$par['origen'], $par['destino']] as $extremo) {
                    $clave = $this->claveStream((int) $extremo->almacen_id, (int) $extremo->producto_id);
                    if (! in_array($clave, $streams, true)) {
                        $streams[] = $clave;
                    }
                }
            }
        }

        $rowsPorId = $movimientos->keyBy(fn (object $fila): int => (int) $fila->id);
        $fechasActivas = $this->fechasEfectivasActivas($empresa, $movimientos->pluck('id')->map(fn ($id): int => (int) $id)->all());
        $idsObjetivo = $movimientos->where('operacion_id', $operacionObjetivo->id)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $fechasObjetivo = collect($idsObjetivo)->map(fn (int $id): string => $this->fechaPersistidaUtc((string) (
            $fechasActivas->get($id)
            ?: $rowsPorId->get($id)->fecha_efectiva
            ?: $rowsPorId->get($id)->operacion_created_at
        ))->format('Y-m-d H:i:s'))->unique();
        abort_unless($fechasObjetivo->count() === 1, 409, 'La operación tiene más de una fecha efectiva vigente entre sus streams; requiere revisión antes de recalcular.');
        $fechaAnteriorObjetivo = $fechasObjetivo->first();
        foreach ($pares as $destinoId => $origenId) {
            $destino = $rowsPorId->get((int) $destinoId);
            if ($destino !== null && $this->requiereCostoEnlazado((string) $destino->tipo)) {
                abort_unless($rowsPorId->has((int) $origenId), 409, 'No se pudo resolver el movimiento de origen de un costo enlazado.');
            }
        }
        foreach ($rowsPorId as $id => $movimiento) {
            if ($this->requiereCostoEnlazado((string) $movimiento->tipo)) {
                abort_unless(isset($pares[(int) $id]), 409, "No se encontró un vínculo de costo trazable para el movimiento {$id}; el replay se bloqueó sin usar un costo obsoleto.");
            }
        }

        $secuencias = [];
        foreach ($movimientos->groupBy(fn (object $fila): string => $this->claveStream((int) $fila->almacen_id, (int) $fila->producto_id)) as $clave => $filas) {
            $secuencias[$clave] = $filas->map(function (object $fila) use ($operacionObjetivo, $fechaNueva, $pares, $fechasActivas): array {
                $fecha = (int) $fila->operacion_id === (int) $operacionObjetivo->id
                    ? $fechaNueva->toIso8601String()
                    : $this->fechaPersistidaUtc((string) ($fechasActivas->get((int) $fila->id) ?: ($fila->fecha_efectiva ?: $fila->operacion_created_at)))->toIso8601String();

                return [
                    'id' => (int) $fila->id,
                    'almacen_id' => (int) $fila->almacen_id,
                    'producto_id' => (int) $fila->producto_id,
                    'tipo' => (string) $fila->tipo,
                    'fecha_efectiva' => (string) $fecha,
                    'cantidad' => (string) $fila->cantidad,
                    'cantidad_anterior' => (string) $fila->cantidad_anterior,
                    'cantidad_posterior' => (string) $fila->cantidad_posterior,
                    'costo_unitario' => (string) $fila->costo_unitario,
                    'costo_total' => (string) $fila->costo_total,
                    'costo_promedio_anterior' => (string) $fila->costo_promedio_anterior,
                    'movimiento_origen_id' => isset($pares[(int) $fila->id]) ? (int) $pares[(int) $fila->id] : null,
                ];
            })->all();
        }

        try {
            $calculado = $this->calculador->calcularMultiples($secuencias);
        } catch (DomainException $exception) {
            abort(409, $exception->getMessage());
        }

        $this->validarAsignacionesFisicas($empresa, $calculado['movimientos'], $secuencias);
        $fechaOriginal = $operacionObjetivo->fecha_efectiva ?: $operacionObjetivo->created_at;
        $this->exigirPeriodosAbiertos($empresa, $calculado['movimientos'], [
            $this->fechaPersistidaUtc((string) $fechaOriginal)->toIso8601String(),
            $this->fechaPersistidaUtc($fechaAnteriorObjetivo)->toIso8601String(),
            $fechaNueva->toIso8601String(),
        ]);
        $movimientoIds = array_keys($calculado['movimientos']);
        $impacto = $this->impactos->identificar($empresa, $movimientoIds);
        $proyecciones = [];
        $saldos = [];
        foreach ($calculado['streams'] as $clave => $stream) {
            [$almacenId, $productoId] = array_map('intval', explode(':', $clave));
            $saldos[] = [
                'stream' => $clave,
                'almacen_id' => $almacenId,
                'producto_id' => $productoId,
                ...$stream['saldo_final'],
            ];
            foreach ($stream['movimientos'] as $movimiento) {
                $proyecciones[] = [
                    ...$movimiento,
                    'almacen_id' => $almacenId,
                    'producto_id' => $productoId,
                ];
            }
        }
        usort($proyecciones, static fn (array $a, array $b): int => $a['movimiento_id'] <=> $b['movimiento_id']);
        $canonico = [
            'saldos_por_stream' => $saldos,
            'movimientos' => $proyecciones,
            'documentos_afectados' => $impacto['documentos'],
            'snapshots' => $impacto['snapshots'],
            'asignaciones_fisicas' => $impacto['asignaciones_fisicas'],
        ];
        $hashProyeccion = hash('sha256', json_encode($canonico, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [
            'fecha_efectiva_anterior' => $fechaAnteriorObjetivo,
            'hash_proyeccion' => $hashProyeccion,
            'movimientos' => $proyecciones,
            'saldos_por_stream' => $saldos,
            'documentos_afectados' => $impacto['documentos'],
            'snapshots' => $impacto['snapshots'],
            'asignaciones_fisicas' => $impacto['asignaciones_fisicas'],
            'impactos_no_automaticos' => $impacto['impactos_no_automaticos'],
        ];
    }

    /** @param list<int> $movimientoIds @return list<array{origen_id:int,destino_id:int,origen:object,destino:object}> */
    private function buscarParesDependencia(Empresa $empresa, array $movimientoIds): array
    {
        if ($movimientoIds === []) {
            return [];
        }

        $pares = [];
        $agregar = function (Builder $consulta) use (&$pares, $movimientoIds): void {
            $consulta->where(function (Builder $q) use ($movimientoIds): void {
                $q->whereIn('origen.id', $movimientoIds)->orWhereIn('destino.id', $movimientoIds);
            });
            foreach ($consulta->get() as $fila) {
                $pares[(int) $fila->destino_id] = [
                    'origen_id' => (int) $fila->origen_id,
                    'destino_id' => (int) $fila->destino_id,
                    'origen' => (object) ['almacen_id' => $fila->origen_almacen_id, 'producto_id' => $fila->origen_producto_id],
                    'destino' => (object) ['almacen_id' => $fila->destino_almacen_id, 'producto_id' => $fila->destino_producto_id],
                ];
            }
        };

        $traslado = DB::table('traslados_inventario as traslado')
            ->join('movimientos_inventario as origen', function ($join): void {
                $join->on('origen.empresa_id', '=', 'traslado.empresa_id')->on('origen.id', '=', 'traslado.movimiento_salida_id');
            })
            ->join('traslados_inventario_recepciones as recepcion', function ($join): void {
                $join->on('recepcion.empresa_id', '=', 'traslado.empresa_id')->on('recepcion.traslado_id', '=', 'traslado.id');
            })
            ->join('movimientos_inventario as destino', function ($join): void {
                $join->on('destino.empresa_id', '=', 'recepcion.empresa_id')->on('destino.id', '=', 'recepcion.movimiento_id');
            })
            ->where('traslado.empresa_id', $empresa->getKey())
            ->selectRaw('origen.id as origen_id, destino.id as destino_id, origen.almacen_id as origen_almacen_id, origen.producto_id as origen_producto_id, destino.almacen_id as destino_almacen_id, destino.producto_id as destino_producto_id');
        $agregar($traslado);

        $operaciones = DB::table('movimientos_inventario as actual')
            ->where('actual.empresa_id', $empresa->getKey())->whereIn('actual.id', $movimientoIds)
            ->pluck('actual.operacion_id')->unique()->values()->all();
        if ($operaciones !== []) {
            $directo = DB::table('movimientos_inventario as origen')
                ->join('movimientos_inventario as destino', function ($join): void {
                    $join->on('destino.empresa_id', '=', 'origen.empresa_id')->on('destino.operacion_id', '=', 'origen.operacion_id')->on('destino.producto_id', '=', 'origen.producto_id');
                })
                ->where('origen.empresa_id', $empresa->getKey())
                ->whereIn('origen.operacion_id', $operaciones)
                ->where('origen.tipo', 'transferencia_salida')
                ->where('destino.tipo', 'transferencia_entrada')
                ->selectRaw('origen.id as origen_id, destino.id as destino_id, origen.almacen_id as origen_almacen_id, origen.producto_id as origen_producto_id, destino.almacen_id as destino_almacen_id, destino.producto_id as destino_producto_id');
            $agregar($directo);
        }

        $devolucionVenta = DB::table('devolucion_venta_detalles as detalle')
            ->join('despacho_venta_detalles as despacho_detalle', function ($join): void {
                $join->on('despacho_detalle.empresa_id', '=', 'detalle.empresa_id')->on('despacho_detalle.id', '=', 'detalle.despacho_venta_detalle_id');
            })
            ->join('despachos_venta as despacho', function ($join): void {
                $join->on('despacho.empresa_id', '=', 'despacho_detalle.empresa_id')->on('despacho.id', '=', 'despacho_detalle.despacho_venta_id');
            })
            ->join('pedido_venta_detalles as pedido_detalle', function ($join): void {
                $join->on('pedido_detalle.empresa_id', '=', 'despacho_detalle.empresa_id')->on('pedido_detalle.id', '=', 'despacho_detalle.pedido_venta_detalle_id');
            })
            ->join('movimientos_inventario as origen', function ($join): void {
                $join->on('origen.empresa_id', '=', 'despacho_detalle.empresa_id')->on('origen.operacion_id', '=', 'despacho_detalle.operacion_inventario_id')->on('origen.almacen_id', '=', 'despacho.almacen_id')->on('origen.producto_id', '=', 'pedido_detalle.producto_id');
            })
            ->join('movimientos_inventario as destino', function ($join): void {
                $join->on('destino.empresa_id', '=', 'detalle.empresa_id')->on('destino.operacion_id', '=', 'detalle.operacion_inventario_id')->on('destino.almacen_id', '=', 'despacho.almacen_id')->on('destino.producto_id', '=', 'pedido_detalle.producto_id');
            })
            ->where('detalle.empresa_id', $empresa->getKey())
            ->selectRaw('origen.id as origen_id, destino.id as destino_id, origen.almacen_id as origen_almacen_id, origen.producto_id as origen_producto_id, destino.almacen_id as destino_almacen_id, destino.producto_id as destino_producto_id');
        $agregar($devolucionVenta);

        $reversionCompra = DB::table('reversion_devolucion_compra_detalles as reversion')
            ->join('devolucion_compra_detalles as devolucion', function ($join): void {
                $join->on('devolucion.empresa_id', '=', 'reversion.empresa_id')->on('devolucion.id', '=', 'reversion.devolucion_compra_detalle_id');
            })
            ->join('recepcion_compra_detalles as recepcion_detalle', function ($join): void {
                $join->on('recepcion_detalle.empresa_id', '=', 'devolucion.empresa_id')->on('recepcion_detalle.id', '=', 'devolucion.recepcion_compra_detalle_id');
            })
            ->join('compra_detalles as compra_detalle', function ($join): void {
                $join->on('compra_detalle.empresa_id', '=', 'recepcion_detalle.empresa_id')->on('compra_detalle.id', '=', 'recepcion_detalle.compra_detalle_id');
            })
            ->join('recepciones_compra as recepcion', function ($join): void {
                $join->on('recepcion.empresa_id', '=', 'recepcion_detalle.empresa_id')->on('recepcion.id', '=', 'recepcion_detalle.recepcion_compra_id');
            })
            ->join('movimientos_inventario as origen', function ($join): void {
                $join->on('origen.empresa_id', '=', 'devolucion.empresa_id')->on('origen.operacion_id', '=', 'devolucion.operacion_inventario_id')->on('origen.almacen_id', '=', 'recepcion.almacen_id')->on('origen.producto_id', '=', 'compra_detalle.producto_id');
            })
            ->join('movimientos_inventario as destino', function ($join): void {
                $join->on('destino.empresa_id', '=', 'reversion.empresa_id')->on('destino.operacion_id', '=', 'reversion.operacion_inventario_id')->on('destino.almacen_id', '=', 'recepcion.almacen_id')->on('destino.producto_id', '=', 'compra_detalle.producto_id');
            })
            ->where('reversion.empresa_id', $empresa->getKey())
            ->selectRaw('origen.id as origen_id, destino.id as destino_id, origen.almacen_id as origen_almacen_id, origen.producto_id as origen_producto_id, destino.almacen_id as destino_almacen_id, destino.producto_id as destino_producto_id');
        $agregar($reversionCompra);

        return array_values($pares);
    }

    /**
     * Valida el kardex físico por cada evento, sin volver a elegir lotes o series.
     * Las asignaciones históricas son evidencia inmutable: si faltan para un
     * producto trazable o producen saldo físico negativo, el replay queda bloqueado.
     *
     * @param  array<int,array<string,mixed>>  $proyecciones
     * @param  array<string,list<array<string,mixed>>>  $secuencias
     */
    private function validarAsignacionesFisicas(Empresa $empresa, array $proyecciones, array $secuencias): void
    {
        $movimientos = collect($secuencias)->flatten(1)->keyBy(fn (array $movimiento): int => (int) $movimiento['id']);
        $ids = $movimientos->keys()->map(fn ($id): int => (int) $id)->all();
        $streamKeys = array_keys($secuencias);
        $streams = array_map(fn (string $clave): array => array_map('intval', explode(':', $clave)), $streamKeys);
        $productoIds = $movimientos->pluck('producto_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();
        $almacenIds = collect($streams)->pluck(0)->unique()->values()->all();

        $productos = DB::table('productos')->where('empresa_id', $empresa->getKey())->whereIn('id', $productoIds)
            ->get(['id', 'controla_lotes', 'controla_series', 'controla_vencimientos'])->keyBy('id');
        $lotesPorMovimiento = DB::table('movimiento_inventario_lotes as asignacion')
            ->join('inventario_lotes as lote', function ($join): void {
                $join->on('lote.empresa_id', '=', 'asignacion.empresa_id')->on('lote.id', '=', 'asignacion.lote_id');
            })
            ->where('asignacion.empresa_id', $empresa->getKey())
            ->whereIn('asignacion.movimiento_id', $ids)
            ->orderBy('asignacion.id')
            ->get([
                'asignacion.movimiento_id', 'asignacion.lote_id', 'asignacion.sentido', 'asignacion.cantidad',
                'lote.fecha_vencimiento',
            ])->groupBy('movimiento_id');
        $seriesPorMovimiento = DB::table('movimiento_inventario_series')->where('empresa_id', $empresa->getKey())
            ->whereIn('movimiento_id', $ids)->orderBy('id')->get(['movimiento_id', 'serie_id', 'sentido'])->groupBy('movimiento_id');

        $eventos = collect($proyecciones);
        $eventos = $eventos->sort(function (array $a, array $b): int {
            $fecha = CarbonImmutable::parse($a['fecha_efectiva'])->utc()->getTimestamp() <=> CarbonImmutable::parse($b['fecha_efectiva'])->utc()->getTimestamp();

            return $fecha !== 0 ? $fecha : ((int) $a['movimiento_id'] <=> (int) $b['movimiento_id']);
        });
        $saldoLotes = [];
        $ubicacionSeries = [];
        foreach ($eventos as $proyeccion) {
            $id = (int) $proyeccion['movimiento_id'];
            $entrada = $proyeccion['sentido'] === 'entrada';
            $filaMovimiento = $movimientos->get($id);
            abort_unless($filaMovimiento !== null, 409, 'No se encontró un movimiento del replay para validar su trazabilidad física.');
            $productoId = (int) $filaMovimiento['producto_id'];
            $almacenId = (int) $filaMovimiento['almacen_id'];
            $producto = $productos->get($productoId);
            abort_unless($producto !== null, 409, 'No se encontró un producto del replay para validar lotes y series.');
            $controlaLotes = (bool) $producto->controla_lotes || (bool) $producto->controla_vencimientos;
            $controlaSeries = (bool) $producto->controla_series;
            $lotes = $lotesPorMovimiento->get($id, collect());
            $series = $seriesPorMovimiento->get($id, collect());
            $cantidad = BigDecimal::of((string) $proyeccion['cantidad'])->toScale(6, RoundingMode::Unnecessary);

            if ($controlaLotes) {
                abort_if($lotes->isEmpty(), 409, "El movimiento {$id} de un producto con lotes no conserva asignaciones históricas; no se inventarán lotes durante el replay.");
            }
            if ($lotes->isNotEmpty()) {
                $asignado = BigDecimal::zero()->toScale(6);
                foreach ($lotes as $asignacion) {
                    abort_unless((string) $asignacion->sentido === ($entrada ? 'entrada' : 'salida'), 409, "El sentido de una asignación de lote no coincide con el movimiento {$id}.");
                    if (! $entrada
                        && in_array((string) $filaMovimiento['tipo'], ['salida', 'consumo_produccion'], true)
                        && $asignacion->fecha_vencimiento !== null) {
                        $fechaEfectiva = CarbonImmutable::parse((string) $proyeccion['fecha_efectiva'], 'UTC')
                            ->setTimezone($empresa->zona_horaria ?: config('app.timezone', 'UTC'))
                            ->toDateString();
                        abort_if(
                            (string) $asignacion->fecha_vencimiento < $fechaEfectiva,
                            409,
                            "El lote {$asignacion->lote_id} estaría vencido para el movimiento {$id}; no se puede proyectar una venta o consumo posterior al vencimiento.",
                        );
                    }
                    $unidades = BigDecimal::of((string) $asignacion->cantidad)->toScale(6, RoundingMode::Unnecessary);
                    $clave = $this->claveStream($almacenId, $productoId).':'.(int) $asignacion->lote_id;
                    $saldo = $saldoLotes[$clave] ?? BigDecimal::zero()->toScale(6);
                    if ($entrada) {
                        $saldo = $saldo->plus($unidades)->toScale(6, RoundingMode::Unnecessary);
                    } else {
                        abort_if($unidades->isGreaterThan($saldo), 409, "La asignación del lote {$asignacion->lote_id} quedaría negativa en el movimiento {$id}.");
                        $saldo = $saldo->minus($unidades)->toScale(6, RoundingMode::Unnecessary);
                    }
                    $saldoLotes[$clave] = $saldo;
                    $asignado = $asignado->plus($unidades)->toScale(6, RoundingMode::Unnecessary);
                }
                abort_unless($asignado->isEqualTo($cantidad), 409, "Las asignaciones de lote del movimiento {$id} no suman su cantidad física.");
            }

            if ($controlaSeries) {
                try {
                    $cantidadEntera = $cantidad->toScale(0, RoundingMode::Unnecessary)->toInt();
                } catch (\Throwable $exception) {
                    abort(409, "El movimiento {$id} usa series y contiene una cantidad no entera.");
                }
                abort_unless($series->count() === $cantidadEntera, 409, "Las series asignadas al movimiento {$id} no cubren su cantidad.");
            }
            foreach ($series as $asignacion) {
                abort_unless((string) $asignacion->sentido === ($entrada ? 'entrada' : 'salida'), 409, "El sentido de una asignación de serie no coincide con el movimiento {$id}.");
                $serieId = (int) $asignacion->serie_id;
                $ubicacion = $ubicacionSeries[$serieId] ?? null;
                if ($entrada) {
                    abort_if($ubicacion !== null, 409, "La serie {$serieId} ya tenía existencia física antes del movimiento {$id}.");
                    $ubicacionSeries[$serieId] = $almacenId;
                } else {
                    abort_unless($ubicacion === $almacenId, 409, "La serie {$serieId} no está disponible en el almacén del movimiento {$id}.");
                    $ubicacionSeries[$serieId] = null;
                }
            }
        }

        $consultaLotes = DB::table('inventario_lotes_saldos')->where('empresa_id', $empresa->getKey())
            ->where(function (Builder $q) use ($streams): void {
                foreach ($streams as [$almacenId, $productoId]) {
                    $q->orWhere(fn (Builder $stream): Builder => $stream->where('almacen_id', $almacenId)->where('producto_id', $productoId));
                }
            })
            ->get(['almacen_id', 'producto_id', 'lote_id', 'cantidad']);
        $actualLotes = [];
        foreach ($consultaLotes as $fila) {
            $actualLotes[$this->claveStream((int) $fila->almacen_id, (int) $fila->producto_id).':'.(int) $fila->lote_id] = BigDecimal::of((string) $fila->cantidad)->toScale(6, RoundingMode::Unnecessary);
        }
        foreach (array_unique([...array_keys($saldoLotes), ...array_keys($actualLotes)]) as $clave) {
            $proyectado = $saldoLotes[$clave] ?? BigDecimal::zero()->toScale(6);
            $actual = $actualLotes[$clave] ?? BigDecimal::zero()->toScale(6);
            abort_unless($proyectado->isEqualTo($actual), 409, 'El saldo actual de lotes no coincide con las asignaciones históricas del replay. Regularice la trazabilidad física antes de recalcular.');
        }

        $seriesActuales = DB::table('inventario_series')->where('empresa_id', $empresa->getKey())
            ->whereIn('producto_id', $productoIds)->whereIn('almacen_id', $almacenIds)
            ->get(['id', 'almacen_id']);
        foreach ($seriesActuales as $serie) {
            abort_unless(($ubicacionSeries[(int) $serie->id] ?? null) === (int) $serie->almacen_id, 409, 'Una serie disponible en un almacén no tiene una trayectoria completa dentro del replay.');
        }
    }

    /** @param array<int,array<string,mixed>> $movimientos */
    private function exigirPeriodosAbiertos(Empresa $empresa, array $movimientos, array $fechasAdicionales = []): void
    {
        $zona = $empresa->zona_horaria ?: config('app.timezone', 'UTC');
        $fechas = collect($movimientos)
            ->pluck('fecha_efectiva')
            ->map(fn (string $fecha): string => CarbonImmutable::parse($fecha)->setTimezone($zona)->toDateString())
            ->merge(collect($fechasAdicionales)->filter()->map(fn (string $fecha): string => CarbonImmutable::parse($fecha)->setTimezone($zona)->toDateString()))
            ->unique()->values();
        $cierres = DB::table('cierres_inventario')
            ->where('empresa_id', $empresa->getKey())
            ->where('estado', 'cerrado')
            ->get(['periodo_inicio', 'periodo_fin']);
        foreach ($cierres as $cierre) {
            if ($fechas->contains(fn (string $fecha): bool => $fecha >= (string) $cierre->periodo_inicio && $fecha <= (string) $cierre->periodo_fin)) {
                abort(409, 'El replay afectaría un periodo de inventario cerrado. Reabra el periodo mediante el procedimiento autorizado antes de recalcular.');
            }
        }
    }

    /** @param array<string,mixed> $datos @param array<string,mixed> $proyeccion @return array<string,mixed> */
    private function respuestaProyeccion(Empresa $empresa, object $operacion, array $datos, array $proyeccion): array
    {
        $fechaAnterior = $proyeccion['fecha_efectiva_anterior'];
        $diferencias = collect($proyeccion['movimientos'])->contains(fn (array $movimiento): bool => (string) $movimiento['diferencia_valorizada'] !== '0.0000000000');
        $documentos = collect($proyeccion['documentos_afectados'])->contains(fn (array $ids): bool => $ids !== []);
        $requiereRegularizacion = $diferencias || $documentos || $proyeccion['snapshots']['consumos_produccion'] !== [] || $proyeccion['snapshots']['mermas_produccion'] !== [];

        return [
            'empresa_id' => (int) $empresa->getKey(),
            'operacion_inventario_id' => (int) $operacion->id,
            'fecha_efectiva_anterior' => $fechaAnterior,
            'fecha_efectiva_nueva' => $this->normalizarFecha($empresa, $datos['fecha_efectiva'])->format('Y-m-d H:i:s'),
            'motivo' => trim($datos['motivo']),
            'corte_at' => now()->utc()->toIso8601String(),
            'alcance_snapshot' => [
                'incluye_movimientos_existentes_al_corte' => true,
                'eventos_posteriores' => 'Los movimientos registrados después del corte no pertenecen a esta versión. Los escritores deben incorporarlos al puntero vigente o exigir una nueva simulación antes de publicar lecturas agregadas.',
            ],
            'hash_solicitud' => $this->hashSolicitud($empresa, $operacion, $datos['fecha_efectiva'], $datos['motivo']),
            'hash_proyeccion' => $proyeccion['hash_proyeccion'],
            'movimientos' => $proyeccion['movimientos'],
            'saldos_por_stream' => $proyeccion['saldos_por_stream'],
            'documentos_afectados' => $proyeccion['documentos_afectados'],
            'snapshots' => $proyeccion['snapshots'],
            'asignaciones_fisicas' => $proyeccion['asignaciones_fisicas'],
            'impactos_no_automaticos' => $proyeccion['impactos_no_automaticos'],
            'requiere_regularizacion' => $requiereRegularizacion,
        ];
    }

    private function hashSolicitud(Empresa $empresa, object $operacion, string $fecha, string $motivo): string
    {
        return hash('sha256', json_encode([
            'empresa_id' => (int) $empresa->getKey(),
            'operacion_inventario_id' => (int) $operacion->id,
            'fecha_efectiva' => $this->normalizarFecha($empresa, $fecha)->toIso8601String(),
            'motivo' => trim($motivo),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function normalizarFecha(Empresa $empresa, string $fecha): CarbonImmutable
    {
        return CarbonImmutable::parse($fecha, $empresa->zona_horaria ?: config('app.timezone', 'UTC'))->utc();
    }

    private function fechaPersistidaUtc(string $fecha): CarbonImmutable
    {
        // MySQL/MariaDB timestamp values are returned without an offset but are stored in UTC.
        return CarbonImmutable::parse($fecha, 'UTC')->utc();
    }

    private function claveStream(int $almacenId, int $productoId): string
    {
        return $almacenId.':'.$productoId;
    }

    /** @param list<int> $movimientoIds @return \Illuminate\Support\Collection<int|string,string> */
    private function fechasEfectivasActivas(Empresa $empresa, array $movimientoIds): Collection
    {
        if ($movimientoIds === []) {
            return collect();
        }

        return DB::table('proyecciones_inventario_actuales as actual')
            ->join('recalculo_inventario_detalles as detalle', function ($join): void {
                $join->on('detalle.empresa_id', '=', 'actual.empresa_id')
                    ->on('detalle.recalculo_id', '=', 'actual.recalculo_id')
                    ->on('detalle.almacen_id', '=', 'actual.almacen_id')
                    ->on('detalle.producto_id', '=', 'actual.producto_id');
            })
            ->where('actual.empresa_id', $empresa->getKey())
            ->whereIn('detalle.movimiento_id', $movimientoIds)
            ->get(['detalle.movimiento_id', 'detalle.fecha_efectiva'])
            ->mapWithKeys(fn (object $fila): array => [(int) $fila->movimiento_id => (string) $fila->fecha_efectiva]);
    }

    private function requiereCostoEnlazado(string $tipo): bool
    {
        return in_array($tipo, [
            'transferencia_entrada',
            'transferencia_en_transito_entrada',
            'devolucion_venta_entrada',
            'reversion_devolucion_compra_entrada',
        ], true);
    }
}
