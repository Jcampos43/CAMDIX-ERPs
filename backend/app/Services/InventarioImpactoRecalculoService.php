<?php

namespace App\Services;

use App\Models\Empresa;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Read-only inventory impact discovery for a future versioned recalculation.
 *
 * It deliberately does not update movement, document, accounting, or production
 * snapshots. Callers must treat the result as a list of affected records that
 * require review before an inventory projection is activated.
 */
class InventarioImpactoRecalculoService
{
    /**
     * @param  list<int|string>  $movimientoIds
     * @return array{
     *     empresa_id:int,
     *     movimientos:list<array{id:int, operacion_id:int, almacen_id:int, producto_id:int, tipo:string, cantidad:string, costo_unitario:string, costo_total:string, fecha_efectiva:string|null, creado_at:string|null}>,
     *     operacion_ids:list<int>,
     *     documentos:array<string,list<int>>,
     *     snapshots:array{consumos_produccion:list<array{id:int, orden_produccion_id:int, costo_unitario_snapshot:string, costo_total_snapshot:string}>, mermas_produccion:list<array{id:int, orden_produccion_id:int, costo_unitario_snapshot:string, costo_total_snapshot:string}>},
     *     asignaciones_fisicas:array{lotes:list<array{id:int, movimiento_id:int, movimiento_origen_id:int|null, lote_id:int, codigo_lote:string, fecha_vencimiento:string|null, estado_lote:string, sentido:string, cantidad:string, seleccion_manual:bool, seleccionado_por:int|null, motivo_seleccion:string|null}>, series:list<array{id:int, movimiento_id:int, movimiento_origen_id:int|null, serie_id:int, numero_serie:string, sentido:string}>},
     *     impactos_no_automaticos:list<string>
     * }
     */
    public function identificar(Empresa $empresa, array $movimientoIds): array
    {
        $idsSolicitados = collect($movimientoIds)
            ->filter(fn (mixed $id): bool => (is_int($id) || (is_string($id) && ctype_digit($id))) && (int) $id > 0)
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->sort()
            ->values();

        $movimientos = $idsSolicitados->isEmpty()
            ? collect()
            : DB::table('movimientos_inventario as movimiento')
                ->join('operaciones_inventario as operacion', function ($join): void {
                    $join->on('operacion.empresa_id', '=', 'movimiento.empresa_id')
                        ->on('operacion.id', '=', 'movimiento.operacion_id');
                })
                ->where('movimiento.empresa_id', $empresa->getKey())
                ->whereIn('movimiento.id', $idsSolicitados)
                ->orderBy('movimiento.id')
                ->get([
                    'movimiento.id',
                    'movimiento.operacion_id',
                    'movimiento.almacen_id',
                    'movimiento.producto_id',
                    'movimiento.tipo',
                    'movimiento.cantidad',
                    'movimiento.costo_unitario',
                    'movimiento.costo_total',
                    'operacion.fecha_efectiva',
                    'movimiento.created_at',
                ]);

        $movimientoIdsValidos = $movimientos->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $operacionIds = $movimientos->pluck('operacion_id')->map(fn (mixed $id): int => (int) $id)->unique()->sort()->values()->all();

        if ($movimientoIdsValidos === []) {
            return [
                'empresa_id' => (int) $empresa->getKey(),
                'movimientos' => [],
                'operacion_ids' => [],
                'documentos' => $this->documentosVacios(),
                'snapshots' => ['consumos_produccion' => [], 'mermas_produccion' => []],
                'asignaciones_fisicas' => ['lotes' => [], 'series' => []],
                'impactos_no_automaticos' => $this->impactosNoAutomaticos(),
            ];
        }

        $recepciones = $this->ids(
            DB::table('recepcion_compra_detalles as detalle')
                ->join('recepciones_compra as cabecera', function ($join): void {
                    $join->on('cabecera.empresa_id', '=', 'detalle.empresa_id')
                        ->on('cabecera.id', '=', 'detalle.recepcion_compra_id');
                })
                ->where('detalle.empresa_id', $empresa->getKey())
                ->whereIn('detalle.operacion_inventario_id', $operacionIds),
            'cabecera.id',
        );

        $facturasProveedor = $this->ids(
            DB::table('recepcion_compra_detalles as recepcion_detalle')
                ->join('factura_proveedor_detalles as factura_detalle', function ($join): void {
                    $join->on('factura_detalle.empresa_id', '=', 'recepcion_detalle.empresa_id')
                        ->on('factura_detalle.recepcion_compra_id', '=', 'recepcion_detalle.recepcion_compra_id')
                        ->on('factura_detalle.compra_detalle_id', '=', 'recepcion_detalle.compra_detalle_id');
                })
                ->where('recepcion_detalle.empresa_id', $empresa->getKey())
                ->whereIn('recepcion_detalle.operacion_inventario_id', $operacionIds),
            'factura_detalle.factura_proveedor_id',
        );

        $despachos = $this->ids(
            DB::table('despacho_venta_detalles as detalle')
                ->where('detalle.empresa_id', $empresa->getKey())
                ->whereIn('detalle.operacion_inventario_id', $operacionIds),
            'detalle.despacho_venta_id',
        );

        $pedidos = $this->ids(
            DB::table('despacho_venta_detalles as detalle')
                ->join('despachos_venta as despacho', function ($join): void {
                    $join->on('despacho.empresa_id', '=', 'detalle.empresa_id')
                        ->on('despacho.id', '=', 'detalle.despacho_venta_id');
                })
                ->where('detalle.empresa_id', $empresa->getKey())
                ->whereIn('detalle.operacion_inventario_id', $operacionIds),
            'despacho.pedido_venta_id',
        );

        $devolucionesCompra = $this->ids(
            DB::table('devolucion_compra_detalles as detalle')
                ->where('detalle.empresa_id', $empresa->getKey())
                ->whereIn('detalle.operacion_inventario_id', $operacionIds),
            'detalle.devolucion_compra_id',
        );

        $devolucionesVenta = $this->ids(
            DB::table('devolucion_venta_detalles as detalle')
                ->where('detalle.empresa_id', $empresa->getKey())
                ->whereIn('detalle.operacion_inventario_id', $operacionIds),
            'detalle.devolucion_venta_id',
        );

        $reversionesCompra = $this->ids(
            DB::table('reversion_devolucion_compra_detalles as detalle')
                ->where('detalle.empresa_id', $empresa->getKey())
                ->whereIn('detalle.operacion_inventario_id', $operacionIds),
            'detalle.reversion_devolucion_compra_id',
        );

        $reversionesVenta = $this->ids(
            DB::table('reversion_devolucion_venta_detalles as detalle')
                ->where('detalle.empresa_id', $empresa->getKey())
                ->whereIn('detalle.operacion_inventario_id', $operacionIds),
            'detalle.reversion_devolucion_venta_id',
        );

        $trasladosSalida = $this->ids(
            DB::table('traslados_inventario')
                ->where('empresa_id', $empresa->getKey())
                ->whereIn('movimiento_salida_id', $movimientoIdsValidos),
        );

        $trasladosRecepcion = $this->ids(
            DB::table('traslados_inventario_recepciones')
                ->where('empresa_id', $empresa->getKey())
                ->whereIn('movimiento_id', $movimientoIdsValidos),
            'traslado_id',
        );

        $ajustes = $this->ids(
            DB::table('ajustes_inventario')
                ->where('empresa_id', $empresa->getKey())
                ->whereIn('operacion_id', $operacionIds),
        );

        $traslados = array_values(array_unique([...$trasladosSalida, ...$trasladosRecepcion]));
        sort($traslados, SORT_NUMERIC);

        $consumos = DB::table('consumos_materiales_produccion')
            ->where('empresa_id', $empresa->getKey())
            ->whereIn('movimiento_id', $movimientoIdsValidos)
            ->orderBy('id')
            ->get(['id', 'orden_produccion_id', 'costo_unitario_snapshot', 'costo_total_snapshot'])
            ->map(fn (object $fila): array => [
                'id' => (int) $fila->id,
                'orden_produccion_id' => (int) $fila->orden_produccion_id,
                'costo_unitario_snapshot' => (string) $fila->costo_unitario_snapshot,
                'costo_total_snapshot' => (string) $fila->costo_total_snapshot,
            ])->all();

        $mermas = DB::table('mermas_materiales_produccion')
            ->where('empresa_id', $empresa->getKey())
            ->whereIn('movimiento_id', $movimientoIdsValidos)
            ->orderBy('id')
            ->get(['id', 'orden_produccion_id', 'costo_unitario_snapshot', 'costo_total_snapshot'])
            ->map(fn (object $fila): array => [
                'id' => (int) $fila->id,
                'orden_produccion_id' => (int) $fila->orden_produccion_id,
                'costo_unitario_snapshot' => (string) $fila->costo_unitario_snapshot,
                'costo_total_snapshot' => (string) $fila->costo_total_snapshot,
            ])->all();

        $ordenesProduccion = array_values(array_unique([
            ...array_column($consumos, 'orden_produccion_id'),
            ...array_column($mermas, 'orden_produccion_id'),
        ]));
        sort($ordenesProduccion, SORT_NUMERIC);

        $asignacionesLotes = DB::table('movimiento_inventario_lotes')
            ->join('inventario_lotes', function ($join): void {
                $join->on('inventario_lotes.empresa_id', '=', 'movimiento_inventario_lotes.empresa_id')
                    ->on('inventario_lotes.id', '=', 'movimiento_inventario_lotes.lote_id');
            })
            ->where('movimiento_inventario_lotes.empresa_id', $empresa->getKey())
            ->whereIn('movimiento_inventario_lotes.movimiento_id', $movimientoIdsValidos)
            ->orderBy('movimiento_inventario_lotes.id')
            ->get([
                'movimiento_inventario_lotes.id',
                'movimiento_inventario_lotes.movimiento_id',
                'movimiento_inventario_lotes.movimiento_origen_id',
                'movimiento_inventario_lotes.lote_id',
                'inventario_lotes.codigo_lote',
                'inventario_lotes.fecha_vencimiento',
                'inventario_lotes.estado as estado_lote',
                'movimiento_inventario_lotes.sentido',
                'movimiento_inventario_lotes.cantidad',
                'movimiento_inventario_lotes.seleccion_manual',
                'movimiento_inventario_lotes.seleccionado_por',
                'movimiento_inventario_lotes.motivo_seleccion',
            ])
            ->map(fn (object $fila): array => [
                'id' => (int) $fila->id,
                'movimiento_id' => (int) $fila->movimiento_id,
                'movimiento_origen_id' => $fila->movimiento_origen_id === null ? null : (int) $fila->movimiento_origen_id,
                'lote_id' => (int) $fila->lote_id,
                'codigo_lote' => (string) $fila->codigo_lote,
                'fecha_vencimiento' => $fila->fecha_vencimiento === null ? null : (string) $fila->fecha_vencimiento,
                'estado_lote' => (string) $fila->estado_lote,
                'sentido' => (string) $fila->sentido,
                'cantidad' => (string) $fila->cantidad,
                'seleccion_manual' => (bool) $fila->seleccion_manual,
                'seleccionado_por' => $fila->seleccionado_por === null ? null : (int) $fila->seleccionado_por,
                'motivo_seleccion' => $fila->motivo_seleccion === null ? null : (string) $fila->motivo_seleccion,
            ])->all();

        $asignacionesSeries = DB::table('movimiento_inventario_series')
            ->join('inventario_series', function ($join): void {
                $join->on('inventario_series.empresa_id', '=', 'movimiento_inventario_series.empresa_id')
                    ->on('inventario_series.id', '=', 'movimiento_inventario_series.serie_id');
            })
            ->where('movimiento_inventario_series.empresa_id', $empresa->getKey())
            ->whereIn('movimiento_inventario_series.movimiento_id', $movimientoIdsValidos)
            ->orderBy('movimiento_inventario_series.id')
            ->get([
                'movimiento_inventario_series.id',
                'movimiento_inventario_series.movimiento_id',
                'movimiento_inventario_series.movimiento_origen_id',
                'movimiento_inventario_series.serie_id',
                'inventario_series.numero_serie',
                'movimiento_inventario_series.sentido',
            ])
            ->map(fn (object $fila): array => [
                'id' => (int) $fila->id,
                'movimiento_id' => (int) $fila->movimiento_id,
                'movimiento_origen_id' => $fila->movimiento_origen_id === null ? null : (int) $fila->movimiento_origen_id,
                'serie_id' => (int) $fila->serie_id,
                'numero_serie' => (string) $fila->numero_serie,
                'sentido' => (string) $fila->sentido,
            ])->all();

        return [
            'empresa_id' => (int) $empresa->getKey(),
            'movimientos' => $movimientos->map(fn (object $fila): array => [
                'id' => (int) $fila->id,
                'operacion_id' => (int) $fila->operacion_id,
                'almacen_id' => (int) $fila->almacen_id,
                'producto_id' => (int) $fila->producto_id,
                'tipo' => (string) $fila->tipo,
                'cantidad' => (string) $fila->cantidad,
                'costo_unitario' => (string) $fila->costo_unitario,
                'costo_total' => (string) $fila->costo_total,
                'fecha_efectiva' => $fila->fecha_efectiva === null ? ($fila->created_at === null ? null : (string) $fila->created_at) : (string) $fila->fecha_efectiva,
                'creado_at' => $fila->created_at === null ? null : (string) $fila->created_at,
            ])->all(),
            'operacion_ids' => $operacionIds,
            'documentos' => [
                'recepciones_compra' => $recepciones,
                'facturas_proveedor' => $facturasProveedor,
                'despachos_venta' => $despachos,
                'pedidos_venta' => $pedidos,
                'devoluciones_compra' => $devolucionesCompra,
                'devoluciones_venta' => $devolucionesVenta,
                'reversiones_devolucion_compra' => $reversionesCompra,
                'reversiones_devolucion_venta' => $reversionesVenta,
                'traslados_inventario' => $traslados,
                'ajustes_inventario' => $ajustes,
                'ordenes_produccion' => $ordenesProduccion,
            ],
            'snapshots' => [
                'consumos_produccion' => $consumos,
                'mermas_produccion' => $mermas,
            ],
            'asignaciones_fisicas' => [
                'lotes' => $asignacionesLotes,
                'series' => $asignacionesSeries,
            ],
            'impactos_no_automaticos' => $this->impactosNoAutomaticos(),
        ];
    }

    /** @return list<int> */
    private function ids(Builder $query, string $columna = 'id'): array
    {
        return $query
            ->select($columna)
            ->distinct()
            ->orderBy($columna)
            ->pluck($columna)
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    /** @return array<string,list<int>> */
    private function documentosVacios(): array
    {
        return [
            'recepciones_compra' => [],
            'facturas_proveedor' => [],
            'despachos_venta' => [],
            'pedidos_venta' => [],
            'devoluciones_compra' => [],
            'devoluciones_venta' => [],
            'reversiones_devolucion_compra' => [],
            'reversiones_devolucion_venta' => [],
            'traslados_inventario' => [],
            'ajustes_inventario' => [],
            'ordenes_produccion' => [],
        ];
    }

    /** @return list<string> */
    private function impactosNoAutomaticos(): array
    {
        return [
            'Los snapshots de consumo y merma de fabricación se identifican, pero no se reescriben ni recalculan automáticamente.',
            'Asientos y vouchers contables definitivos no se modifican; cualquier diferencia requiere regularización profesional independiente.',
            'Documentos financieros y obligaciones conservan sus importes confirmados; el impacto de costo no cambia deuda ni tesorería.',
            'La disponibilidad y el estado histórico de lotes y series deben validarse en el replay físico; este analizador solo identifica sus movimientos origen.',
        ];
    }
}
