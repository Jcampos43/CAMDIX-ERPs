<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('terceros', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'id'], 'tercero_empresa_id_unq');
        });

        Schema::create('ordenes_compra', function (Blueprint $table): void {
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

            $table->unique(['empresa_id', 'numero'], 'orden_compra_empresa_numero_unq');
            $table->unique(['empresa_id', 'id'], 'orden_compra_empresa_id_unq');
            $table->index(['empresa_id', 'estado', 'fecha'], 'orden_compra_empresa_estado_idx');
            $table->index(['empresa_id', 'tercero_id', 'fecha'], 'orden_compra_empresa_proveedor_idx');
            $table->foreign(['empresa_id', 'tercero_id'], 'orden_compra_proveedor_empresa_fk')
                ->references(['empresa_id', 'id'])
                ->on('terceros')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_solicita_id'], 'orden_compra_solicitante_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_aprueba_id'], 'orden_compra_aprobador_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
        });

        Schema::create('compra_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('orden_compra_id');
            $table->unsignedBigInteger('producto_id');
            $table->string('codigo_producto', 50);
            $table->string('nombre_producto', 200);
            $table->string('simbolo_unidad', 20);
            $table->decimal('cantidad', 20, 4)->unsigned();
            $table->decimal('cantidad_recibida', 20, 4)->unsigned()->default(0);
            $table->decimal('precio_unitario', 24, 10)->unsigned();
            $table->decimal('subtotal', 40, 10)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'compra_detalle_empresa_id_unq');
            $table->unique(['empresa_id', 'orden_compra_id', 'producto_id'], 'compra_detalle_producto_unq');
            $table->index(['empresa_id', 'producto_id'], 'compra_detalle_empresa_producto_idx');
            $table->foreign(['empresa_id', 'orden_compra_id'], 'compra_detalle_orden_empresa_fk')
                ->references(['empresa_id', 'id'])
                ->on('ordenes_compra')
                ->cascadeOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'compra_detalle_producto_empresa_fk')
                ->references(['empresa_id', 'id'])
                ->on('productos')
                ->restrictOnDelete();
        });

        Schema::create('recepciones_compra', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('orden_compra_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('numero', 40);
            $table->date('fecha');
            $table->string('documento_tipo_proveedor', 2)->nullable();
            $table->string('documento_serie_proveedor', 20)->nullable();
            $table->string('documento_numero_proveedor', 30)->nullable();
            $table->date('fecha_documento_proveedor')->nullable();
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'numero'], 'recepcion_compra_empresa_numero_unq');
            $table->unique(['empresa_id', 'id'], 'recepcion_compra_empresa_id_unq');
            $table->index(['empresa_id', 'orden_compra_id', 'fecha'], 'recepcion_compra_orden_fecha_idx');
            $table->foreign(['empresa_id', 'orden_compra_id'], 'recepcion_compra_orden_empresa_fk')
                ->references(['empresa_id', 'id'])
                ->on('ordenes_compra')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'recepcion_compra_almacen_empresa_fk')
                ->references(['empresa_id', 'id'])
                ->on('almacenes')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'recepcion_compra_usuario_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
        });

        Schema::create('recepcion_compra_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('recepcion_compra_id');
            $table->unsignedBigInteger('compra_detalle_id');
            $table->unsignedBigInteger('operacion_inventario_id');
            $table->decimal('cantidad', 20, 4)->unsigned();
            $table->decimal('costo_unitario', 24, 10)->unsigned();
            $table->decimal('costo_total', 40, 10)->unsigned();
            $table->timestamps();

            $table->index(['empresa_id', 'compra_detalle_id'], 'recepcion_detalle_compra_detalle_idx');
            $table->index(['empresa_id', 'operacion_inventario_id'], 'recepcion_detalle_operacion_idx');
            $table->unique(['empresa_id', 'recepcion_compra_id', 'compra_detalle_id'], 'recepcion_detalle_linea_unq');
            $table->foreign(['empresa_id', 'recepcion_compra_id'], 'recepcion_detalle_recepcion_fk')
                ->references(['empresa_id', 'id'])
                ->on('recepciones_compra')
                ->cascadeOnDelete();
            $table->foreign(['empresa_id', 'compra_detalle_id'], 'recepcion_detalle_compra_linea_fk')
                ->references(['empresa_id', 'id'])
                ->on('compra_detalles')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'operacion_inventario_id'], 'recepcion_detalle_operacion_fk')
                ->references(['empresa_id', 'id'])
                ->on('operaciones_inventario')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recepcion_compra_detalles');
        Schema::dropIfExists('recepciones_compra');
        Schema::dropIfExists('compra_detalles');
        Schema::dropIfExists('ordenes_compra');

        Schema::table('terceros', function (Blueprint $table): void {
            $table->dropUnique('tercero_empresa_id_unq');
        });
    }
};
