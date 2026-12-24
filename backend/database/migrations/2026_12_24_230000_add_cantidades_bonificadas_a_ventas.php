<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cotizacion_venta_detalles', function (Blueprint $table): void {
            $table->decimal('cantidad_bonificada', 22, 6)->unsigned()->default(0)->after('cantidad');
        });

        Schema::table('pedido_venta_detalles', function (Blueprint $table): void {
            $table->decimal('cantidad_bonificada', 22, 6)->unsigned()->default(0)->after('cantidad');
            $table->decimal('cantidad_cobrable_despachada', 22, 6)->unsigned()->default(0)->after('cantidad_despachada');
            $table->decimal('cantidad_bonificada_despachada', 22, 6)->unsigned()->default(0)->after('cantidad_cobrable_despachada');
            $table->decimal('cantidad_cobrable_atendida', 22, 6)->unsigned()->default(0)->after('cantidad_atendida');
            $table->decimal('cantidad_bonificada_atendida', 22, 6)->unsigned()->default(0)->after('cantidad_cobrable_atendida');
        });

        Schema::table('despacho_venta_detalles', function (Blueprint $table): void {
            $table->decimal('cantidad_cobrable', 22, 6)->unsigned()->default(0)->after('cantidad');
            $table->decimal('cantidad_bonificada', 22, 6)->unsigned()->default(0)->after('cantidad_cobrable');
        });

        Schema::table('entrega_servicio_venta_detalles', function (Blueprint $table): void {
            $table->decimal('cantidad_cobrable', 22, 6)->unsigned()->default(0)->after('cantidad');
            $table->decimal('cantidad_bonificada', 22, 6)->unsigned()->default(0)->after('cantidad_cobrable');
        });

        Schema::table('devolucion_venta_detalles', function (Blueprint $table): void {
            $table->decimal('cantidad_bonificada', 22, 6)->unsigned()->default(0)->after('cantidad');
        });

        Schema::table('reversion_devolucion_venta_detalles', function (Blueprint $table): void {
            $table->decimal('cantidad_bonificada', 22, 6)->unsigned()->default(0)->after('cantidad');
        });

        // Historical sales had no bonus concept: preserve their previous fully billable semantics.
        DB::table('pedido_venta_detalles')->update([
            'cantidad_cobrable_despachada' => DB::raw('cantidad_despachada'),
            'cantidad_cobrable_atendida' => DB::raw('cantidad_atendida'),
        ]);
        DB::table('despacho_venta_detalles')->update(['cantidad_cobrable' => DB::raw('cantidad')]);
        DB::table('entrega_servicio_venta_detalles')->update(['cantidad_cobrable' => DB::raw('cantidad')]);

        DB::table('reversion_devolucion_venta_detalles')
            ->select(['id', 'devolucion_venta_detalle_id'])
            ->orderBy('id')
            ->chunkById(500, function ($filas): void {
                foreach ($filas as $fila) {
                    $cantidadBonificada = DB::table('devolucion_venta_detalles')
                        ->where('id', $fila->devolucion_venta_detalle_id)
                        ->value('cantidad_bonificada');

                    DB::table('reversion_devolucion_venta_detalles')
                        ->where('id', $fila->id)
                        ->update(['cantidad_bonificada' => $cantidadBonificada ?? '0']);
                }
            });
    }

    public function down(): void
    {
        Schema::table('reversion_devolucion_venta_detalles', function (Blueprint $table): void {
            $table->dropColumn('cantidad_bonificada');
        });
        Schema::table('devolucion_venta_detalles', function (Blueprint $table): void {
            $table->dropColumn('cantidad_bonificada');
        });
        Schema::table('entrega_servicio_venta_detalles', function (Blueprint $table): void {
            $table->dropColumn(['cantidad_cobrable', 'cantidad_bonificada']);
        });
        Schema::table('despacho_venta_detalles', function (Blueprint $table): void {
            $table->dropColumn(['cantidad_cobrable', 'cantidad_bonificada']);
        });
        Schema::table('pedido_venta_detalles', function (Blueprint $table): void {
            $table->dropColumn([
                'cantidad_bonificada',
                'cantidad_cobrable_despachada',
                'cantidad_bonificada_despachada',
                'cantidad_cobrable_atendida',
                'cantidad_bonificada_atendida',
            ]);
        });
        Schema::table('cotizacion_venta_detalles', function (Blueprint $table): void {
            $table->dropColumn('cantidad_bonificada');
        });
    }
};
