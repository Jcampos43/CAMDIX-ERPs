<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['cotizaciones_venta', 'pedidos_venta'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->decimal('descuento_documento_porcentaje', 7, 4)->unsigned()->default(0);
                $table->decimal('total_descuento', 40, 10)->unsigned()->default(0);
                $table->decimal('base_imponible', 40, 10)->unsigned()->default(0);
                $table->decimal('total_impuesto', 40, 10)->unsigned()->default(0);
                $table->decimal('total', 40, 10)->unsigned()->default(0);
            });

            DB::table($tabla)->update([
                'base_imponible' => DB::raw('subtotal'),
                'total' => DB::raw('subtotal'),
            ]);
        }

        foreach (['cotizacion_venta_detalles', 'pedido_venta_detalles'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->decimal('porcentaje_descuento', 7, 4)->unsigned()->default(0);
                $table->decimal('descuento', 40, 10)->unsigned()->default(0);
                $table->decimal('descuento_documento', 40, 10)->unsigned()->default(0);
                $table->decimal('base_imponible', 40, 10)->unsigned()->default(0);
                $table->string('nombre_afectacion_tributaria', 100)->nullable();
                $table->decimal('porcentaje_impuesto', 7, 4)->unsigned()->default(0);
                $table->decimal('impuesto', 40, 10)->unsigned()->default(0);
                $table->decimal('total', 40, 10)->unsigned()->default(0);
            });

            DB::table($tabla)->update([
                'base_imponible' => DB::raw('subtotal'),
                'total' => DB::raw('subtotal'),
            ]);
        }

        Schema::table('cotizacion_venta_detalles', function (Blueprint $table): void {
            $table->string('tipo_afectacion_tributaria', 10)->nullable()->after('tipo_producto');
        });

        Schema::table('pedido_venta_detalles', function (Blueprint $table): void {
            $table->string('tipo_afectacion_tributaria', 10)->nullable()->after('tipo_producto');
        });
    }

    public function down(): void
    {
        foreach (['cotizacion_venta_detalles', 'pedido_venta_detalles'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->dropColumn([
                    'tipo_afectacion_tributaria',
                    'porcentaje_descuento',
                    'descuento',
                    'descuento_documento',
                    'base_imponible',
                    'nombre_afectacion_tributaria',
                    'porcentaje_impuesto',
                    'impuesto',
                    'total',
                ]);
            });
        }

        foreach (['cotizaciones_venta', 'pedidos_venta'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->dropColumn([
                    'descuento_documento_porcentaje',
                    'total_descuento',
                    'base_imponible',
                    'total_impuesto',
                    'total',
                ]);
            });
        }
    }
};
