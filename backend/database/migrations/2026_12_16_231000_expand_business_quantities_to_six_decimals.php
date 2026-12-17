<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Expand quantity columns without changing their existing values or integer capacity.
     * The prior 20,4 schema contradicted the API's six-decimal contract and could truncate
     * accepted quantities on MariaDB. Moving-average costs and monetary columns are unchanged.
     */
    public function up(): void
    {
        $columns = [
            'existencias_almacen' => ['cantidad' => true],
            'movimientos_inventario' => [
                'cantidad' => false,
                'cantidad_anterior' => false,
                'cantidad_posterior' => false,
            ],
            'ajustes_inventario' => [
                'cantidad_sistema' => false,
                'cantidad_contada' => false,
            ],
            'compra_detalles' => ['cantidad' => false, 'cantidad_recibida' => true],
            'recepcion_compra_detalles' => ['cantidad' => false],
            'pedido_venta_detalles' => [
                'cantidad' => false,
                'cantidad_despachada' => true,
                'cantidad_atendida' => true,
            ],
            'despacho_venta_detalles' => ['cantidad' => false],
            'cotizacion_venta_detalles' => ['cantidad' => false],
            'entrega_servicio_venta_detalles' => ['cantidad' => false],
            'devolucion_compra_detalles' => ['cantidad' => false],
            'devolucion_venta_detalles' => ['cantidad' => false],
            'reversion_devolucion_compra_detalles' => ['cantidad' => false],
            'reversion_devolucion_venta_detalles' => ['cantidad' => false],
        ];

        foreach ($columns as $tableName => $tableColumns) {
            Schema::table($tableName, function (Blueprint $table) use ($tableColumns): void {
                foreach ($tableColumns as $columnName => $hasZeroDefault) {
                    $column = $table->decimal($columnName, 22, 6)->unsigned();

                    if ($hasZeroDefault) {
                        $column->default(0);
                    }

                    $column->change();
                }
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Reducir cantidades a cuatro decimales puede truncar datos; restaure un respaldo verificado o use una migración correctiva revisada.'
        );
    }
};
