<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedidos_venta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('tercero_id');
            $table->unsignedBigInteger('usuario_solicita_id');
            $table->unsignedBigInteger('usuario_aprueba_id')->nullable();
            $table->string('numero', 40);
            $table->date('fecha');
            $table->char('moneda', 3);
            $table->string('estado', 24)->default('borrador');
            $table->decimal('subtotal', 40, 10)->unsigned()->default(0);
            $table->text('observacion')->nullable();
            $table->timestamp('aprobado_at')->nullable();
            $table->timestamp('anulado_at')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'numero'], 'pedido_venta_empresa_numero_unq');
            $table->unique(['empresa_id', 'id'], 'pedido_venta_empresa_id_unq');
            $table->index(['empresa_id', 'estado', 'fecha'], 'pedido_venta_empresa_estado_idx');
            $table->index(['empresa_id', 'tercero_id', 'fecha'], 'pedido_venta_empresa_cliente_idx');
            $table->foreign(['empresa_id', 'tercero_id'], 'pedido_venta_cliente_empresa_fk')
                ->references(['empresa_id', 'id'])
                ->on('terceros')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_solicita_id'], 'pedido_venta_solicitante_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_aprueba_id'], 'pedido_venta_aprobador_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
        });

        Schema::create('pedido_venta_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('pedido_venta_id');
            $table->unsignedBigInteger('producto_id');
            $table->string('codigo_producto', 50);
            $table->string('nombre_producto', 200);
            $table->string('simbolo_unidad', 20);
            $table->decimal('cantidad', 20, 4)->unsigned();
            $table->decimal('cantidad_despachada', 20, 4)->unsigned()->default(0);
            $table->decimal('precio_unitario', 24, 10)->unsigned();
            $table->decimal('subtotal', 40, 10)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'pedido_venta_detalle_empresa_id_unq');
            $table->unique(['empresa_id', 'pedido_venta_id', 'producto_id'], 'pedido_venta_detalle_producto_unq');
            $table->index(['empresa_id', 'producto_id'], 'pedido_venta_detalle_producto_idx');
            $table->foreign(['empresa_id', 'pedido_venta_id'], 'pedido_venta_detalle_pedido_fk')
                ->references(['empresa_id', 'id'])
                ->on('pedidos_venta')
                ->cascadeOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'pedido_venta_detalle_producto_fk')
                ->references(['empresa_id', 'id'])
                ->on('productos')
                ->restrictOnDelete();
        });

        Schema::create('despachos_venta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('pedido_venta_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('numero', 40);
            $table->date('fecha');
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'numero'], 'despacho_venta_empresa_numero_unq');
            $table->unique(['empresa_id', 'id'], 'despacho_venta_empresa_id_unq');
            $table->index(['empresa_id', 'pedido_venta_id', 'fecha'], 'despacho_venta_pedido_fecha_idx');
            $table->foreign(['empresa_id', 'pedido_venta_id'], 'despacho_venta_pedido_fk')
                ->references(['empresa_id', 'id'])
                ->on('pedidos_venta')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'despacho_venta_almacen_fk')
                ->references(['empresa_id', 'id'])
                ->on('almacenes')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'despacho_venta_usuario_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
        });

        Schema::create('despacho_venta_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('despacho_venta_id');
            $table->unsignedBigInteger('pedido_venta_detalle_id');
            $table->unsignedBigInteger('operacion_inventario_id');
            $table->decimal('cantidad', 20, 4)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'despacho_venta_id', 'pedido_venta_detalle_id'], 'despacho_venta_detalle_linea_unq');
            $table->index(['empresa_id', 'pedido_venta_detalle_id'], 'despacho_venta_detalle_pedido_idx');
            $table->index(['empresa_id', 'operacion_inventario_id'], 'despacho_venta_detalle_operacion_idx');
            $table->foreign(['empresa_id', 'despacho_venta_id'], 'despacho_venta_detalle_despacho_fk')
                ->references(['empresa_id', 'id'])
                ->on('despachos_venta')
                ->cascadeOnDelete();
            $table->foreign(['empresa_id', 'pedido_venta_detalle_id'], 'despacho_venta_detalle_pedido_fk')
                ->references(['empresa_id', 'id'])
                ->on('pedido_venta_detalles')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'operacion_inventario_id'], 'despacho_venta_detalle_operacion_fk')
                ->references(['empresa_id', 'id'])
                ->on('operaciones_inventario')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('despacho_venta_detalles');
        Schema::dropIfExists('despachos_venta');
        Schema::dropIfExists('pedido_venta_detalles');
        Schema::dropIfExists('pedidos_venta');
    }
};
