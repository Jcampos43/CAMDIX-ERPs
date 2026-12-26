<?php

namespace App\Services;

use App\Models\Empresa;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Provee lecturas coherentes del Kardex con la versión activa del recálculo.
 * Los movimientos físicos originales permanecen inmutables; los detalles versionados
 * sustituyen sus valores calculados solamente en consultas de lectura.
 */
class VersionKardexInventarioQuery
{
    /**
     * Añade los campos efectivos del Kardex a una consulta que ya contiene los alias
     * de movimiento y operación. Los movimientos posteriores a la última versión usan
     * sus valores originales hasta que se publique una nueva proyección.
     */
    public function agregarVersionActual(
        Builder|EloquentBuilder $consulta,
        string $aliasMovimiento = 'mi',
        string $aliasOperacion = 'oi',
        string $prefijo = 'version_kardex',
    ): Builder {
        if ($consulta instanceof EloquentBuilder) {
            $consulta = $consulta->getQuery();
        }

        $this->validarAlias($aliasMovimiento);
        $this->validarAlias($aliasOperacion);
        $this->validarAlias($prefijo);

        $fechaOriginal = Schema::hasColumn('operaciones_inventario', 'fecha_efectiva')
            ? "COALESCE({$aliasOperacion}.fecha_efectiva, {$aliasOperacion}.created_at)"
            : "{$aliasOperacion}.created_at";

        if (! Schema::hasTable('proyecciones_inventario_actuales')
            || ! Schema::hasTable('recalculo_inventario_detalles')) {
            return $consulta->selectRaw("{$fechaOriginal} AS {$prefijo}_fecha_efectiva")
                ->addSelect([
                    "{$aliasMovimiento}.cantidad_anterior AS {$prefijo}_cantidad_anterior",
                    "{$aliasMovimiento}.cantidad_posterior AS {$prefijo}_cantidad_posterior",
                    "{$aliasMovimiento}.costo_unitario AS {$prefijo}_costo_unitario",
                    "{$aliasMovimiento}.costo_total AS {$prefijo}_costo_total",
                    "{$aliasMovimiento}.costo_promedio_anterior AS {$prefijo}_costo_promedio_anterior",
                    "{$aliasMovimiento}.costo_promedio_posterior AS {$prefijo}_costo_promedio_posterior",
                ]);
        }

        $aliasProyeccion = "{$prefijo}_actual";
        $aliasDetalle = "{$prefijo}_detalle";

        $consulta->leftJoin("proyecciones_inventario_actuales as {$aliasProyeccion}", function ($join) use ($aliasMovimiento, $aliasProyeccion): void {
            $join->on("{$aliasProyeccion}.empresa_id", '=', "{$aliasMovimiento}.empresa_id")
                ->on("{$aliasProyeccion}.almacen_id", '=', "{$aliasMovimiento}.almacen_id")
                ->on("{$aliasProyeccion}.producto_id", '=', "{$aliasMovimiento}.producto_id");
        });

        $consulta->leftJoin("recalculo_inventario_detalles as {$aliasDetalle}", function ($join) use ($aliasMovimiento, $aliasProyeccion, $aliasDetalle): void {
            $join->on("{$aliasDetalle}.empresa_id", '=', "{$aliasMovimiento}.empresa_id")
                ->on("{$aliasDetalle}.recalculo_id", '=', "{$aliasProyeccion}.recalculo_id")
                ->on("{$aliasDetalle}.movimiento_id", '=', "{$aliasMovimiento}.id");
        });

        return $consulta
            ->selectRaw("COALESCE({$aliasDetalle}.fecha_efectiva, {$fechaOriginal}) AS {$prefijo}_fecha_efectiva")
            ->selectRaw("COALESCE({$aliasDetalle}.cantidad_anterior, {$aliasMovimiento}.cantidad_anterior) AS {$prefijo}_cantidad_anterior")
            ->selectRaw("COALESCE({$aliasDetalle}.cantidad_posterior, {$aliasMovimiento}.cantidad_posterior) AS {$prefijo}_cantidad_posterior")
            ->selectRaw("COALESCE({$aliasDetalle}.costo_unitario, {$aliasMovimiento}.costo_unitario) AS {$prefijo}_costo_unitario")
            ->selectRaw("COALESCE({$aliasDetalle}.costo_total, {$aliasMovimiento}.costo_total) AS {$prefijo}_costo_total")
            ->selectRaw("COALESCE({$aliasDetalle}.costo_promedio_anterior, {$aliasMovimiento}.costo_promedio_anterior) AS {$prefijo}_costo_promedio_anterior")
            ->selectRaw("COALESCE({$aliasDetalle}.costo_promedio_posterior, {$aliasMovimiento}.costo_promedio_posterior) AS {$prefijo}_costo_promedio_posterior");
    }

    /**
     * Toma el último saldo de cada stream al corte, usando fecha efectiva y un
     * desempate estable por id. Compatible con MariaDB 10.4 y SQLite de PHPUnit.
     */
    public function ultimosMovimientosAlCorte(Empresa $empresa, string $corteUtc): Builder
    {
        $base = DB::table('movimientos_inventario as mi')
            ->join('operaciones_inventario as oi', function ($join): void {
                $join->on('oi.empresa_id', '=', 'mi.empresa_id')->on('oi.id', '=', 'mi.operacion_id');
            })
            ->where('mi.empresa_id', $empresa->getKey())
            ->select([
                'mi.id', 'mi.empresa_id', 'mi.almacen_id', 'mi.producto_id',
                'mi.cantidad_posterior', 'mi.costo_promedio_posterior',
            ]);

        $this->agregarVersionActual($base, 'mi', 'oi', 'snapshot_kardex');
        $hastaCorte = DB::query()->fromSub($base, 'movimientos_versionados')
            ->where('movimientos_versionados.snapshot_kardex_fecha_efectiva', '<=', $corteUtc);

        $ordenados = DB::query()->fromSub($hastaCorte, 'movimiento_efectivo')
            ->select('movimiento_efectivo.*')
            ->selectRaw(
                'ROW_NUMBER() OVER (PARTITION BY movimiento_efectivo.empresa_id, movimiento_efectivo.almacen_id, movimiento_efectivo.producto_id ORDER BY movimiento_efectivo.snapshot_kardex_fecha_efectiva DESC, movimiento_efectivo.id DESC) AS numero_fila'
            );

        return DB::query()->fromSub($ordenados, 'ultimo_movimiento')
            ->where('ultimo_movimiento.numero_fila', 1)
            ->select([
                'ultimo_movimiento.empresa_id', 'ultimo_movimiento.almacen_id', 'ultimo_movimiento.producto_id',
                'ultimo_movimiento.snapshot_kardex_cantidad_posterior as cantidad',
                'ultimo_movimiento.snapshot_kardex_costo_promedio_posterior as costo_promedio',
            ])
            ->orderBy('ultimo_movimiento.almacen_id')
            ->orderBy('ultimo_movimiento.producto_id');
    }

    private function validarAlias(string $alias): void
    {
        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $alias)) {
            throw new \InvalidArgumentException('Alias SQL de Kardex inválido.');
        }
    }
}
