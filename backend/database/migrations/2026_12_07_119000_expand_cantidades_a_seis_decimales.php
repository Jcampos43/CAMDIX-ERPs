<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Los defaults se declaran explícitamente porque change() reemplaza la definición de la columna.
     * DECIMAL(22,6) conserva los 16 dígitos enteros disponibles en DECIMAL(20,4).
     *
     * @var array<string, array<string, bool>>
     */
    private const COLUMNAS = [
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
        'compra_detalles' => [
            'cantidad' => false,
            'cantidad_recibida' => true,
        ],
        'recepcion_compra_detalles' => ['cantidad' => false],
        'cotizacion_venta_detalles' => ['cantidad' => false],
        'pedido_venta_detalles' => [
            'cantidad' => false,
            'cantidad_despachada' => true,
            'cantidad_atendida' => true,
        ],
        'despacho_venta_detalles' => ['cantidad' => false],
        'entrega_servicio_venta_detalles' => ['cantidad' => false],
        'devolucion_compra_detalles' => ['cantidad' => false],
        'devolucion_venta_detalles' => ['cantidad' => false],
        'reversion_devolucion_compra_detalles' => ['cantidad' => false],
        'reversion_devolucion_venta_detalles' => ['cantidad' => false],
    ];

    public function up(): void
    {
        foreach (self::COLUMNAS as $tabla => $columnas) {
            Schema::table($tabla, function (Blueprint $blueprint) use ($columnas): void {
                $this->cambiarEscala($blueprint, $columnas, 22, 6);
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNAS as $tabla => $columnas) {
            foreach (array_keys($columnas) as $columna) {
                $conValoresNoRepresentables = DB::table($tabla)
                    ->whereRaw('ROUND(`'.$columna.'`, 4) <> `'.$columna.'`')
                    ->exists();

                if ($conValoresNoRepresentables) {
                    throw new RuntimeException("No se puede reducir {$tabla}.{$columna} a cuatro decimales: hay cantidades con mayor precisión.");
                }
            }
        }

        foreach (self::COLUMNAS as $tabla => $columnas) {
            Schema::table($tabla, function (Blueprint $blueprint) use ($columnas): void {
                $this->cambiarEscala($blueprint, $columnas, 20, 4);
            });
        }
    }

    /** @param array<string, bool> $columnas */
    private function cambiarEscala(Blueprint $blueprint, array $columnas, int $precision, int $escala): void
    {
        foreach ($columnas as $columna => $conDefaultCero) {
            $definicion = $blueprint->decimal($columna, $precision, $escala)->unsigned();

            if ($conDefaultCero) {
                $definicion->default(0);
            }

            $definicion->change();
        }
    }
};
