<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedido_venta_detalles', function (Blueprint $table): void {
            $table->string('tipo_producto', 20)->default('producto')->after('producto_id');
            $table->decimal('cantidad_atendida', 20, 4)->unsigned()->default(0)->after('cantidad_despachada');
        });

        Schema::table('cotizacion_venta_detalles', function (Blueprint $table): void {
            $table->string('tipo_producto', 20)->default('producto')->after('producto_id');
        });

        Schema::create('entregas_servicio_venta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('pedido_venta_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('numero', 40);
            $table->date('fecha');
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'numero'], 'entrega_servicio_empresa_numero_unq');
            $table->unique(['empresa_id', 'id'], 'entrega_servicio_empresa_id_unq');
            $table->index(['empresa_id', 'pedido_venta_id', 'fecha'], 'entrega_servicio_pedido_fecha_idx');
            $table->foreign(['empresa_id', 'pedido_venta_id'], 'entrega_servicio_pedido_fk')
                ->references(['empresa_id', 'id'])->on('pedidos_venta')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'entrega_servicio_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('entrega_servicio_venta_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('entrega_servicio_venta_id');
            $table->unsignedBigInteger('pedido_venta_detalle_id');
            $table->decimal('cantidad', 20, 4)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'entrega_servicio_venta_id', 'pedido_venta_detalle_id'], 'entrega_servicio_linea_unq');
            $table->index(['empresa_id', 'pedido_venta_detalle_id'], 'entrega_servicio_detalle_pedido_idx');
            $table->foreign(['empresa_id', 'entrega_servicio_venta_id'], 'entrega_servicio_detalle_entrega_fk')
                ->references(['empresa_id', 'id'])->on('entregas_servicio_venta')->cascadeOnDelete();
            $table->foreign(['empresa_id', 'pedido_venta_detalle_id'], 'entrega_servicio_detalle_linea_fk')
                ->references(['empresa_id', 'id'])->on('pedido_venta_detalles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entrega_servicio_venta_detalles');
        Schema::dropIfExists('entregas_servicio_venta');

        Schema::table('cotizacion_venta_detalles', function (Blueprint $table): void {
            $table->dropColumn('tipo_producto');
        });

        Schema::table('pedido_venta_detalles', function (Blueprint $table): void {
            $table->dropColumn(['tipo_producto', 'cantidad_atendida']);
        });
    }
};
