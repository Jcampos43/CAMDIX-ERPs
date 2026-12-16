<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recepciones_compra', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'id', 'orden_compra_id'], 'recepcion_compra_empresa_id_orden_unq');
        });

        Schema::table('recepcion_compra_detalles', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'recepcion_compra_id', 'id'], 'recepcion_detalle_empresa_recepcion_id_unq');
        });

        Schema::table('despachos_venta', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'id', 'pedido_venta_id'], 'despacho_venta_empresa_id_pedido_unq');
        });

        Schema::table('despacho_venta_detalles', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'despacho_venta_id', 'id'], 'despacho_detalle_empresa_despacho_id_unq');
        });

        Schema::create('devoluciones_compra', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('orden_compra_id');
            $table->unsignedBigInteger('recepcion_compra_id');
            $table->unsignedBigInteger('serie_documento_id');
            $table->unsignedBigInteger('correlativo');
            $table->unsignedBigInteger('usuario_id');
            $table->string('numero', 40);
            $table->char('clave_idempotencia', 36);
            $table->char('hash_solicitud', 64);
            $table->date('fecha');
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'numero'], 'devolucion_compra_empresa_numero_unq');
            $table->unique(['empresa_id', 'id'], 'devolucion_compra_empresa_id_unq');
            $table->unique(['empresa_id', 'id', 'recepcion_compra_id'], 'devolucion_compra_cabecera_recepcion_unq');
            $table->unique(['empresa_id', 'serie_documento_id', 'correlativo'], 'devolucion_compra_serie_correlativo_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'devolucion_compra_idempotencia_unq');
            $table->index(['empresa_id', 'orden_compra_id', 'fecha'], 'devolucion_compra_orden_fecha_idx');
            $table->foreign(['empresa_id', 'recepcion_compra_id', 'orden_compra_id'], 'devolucion_compra_recepcion_fk')
                ->references(['empresa_id', 'id', 'orden_compra_id'])
                ->on('recepciones_compra')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'serie_documento_id'], 'devolucion_compra_serie_fk')
                ->references(['empresa_id', 'id'])
                ->on('series_documentos')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'devolucion_compra_usuario_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
        });

        Schema::create('devolucion_compra_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('devolucion_compra_id');
            $table->unsignedBigInteger('recepcion_compra_id');
            $table->unsignedBigInteger('recepcion_compra_detalle_id');
            $table->unsignedBigInteger('operacion_inventario_id');
            $table->decimal('cantidad', 20, 4)->unsigned();
            $table->decimal('costo_unitario', 24, 10)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'devolucion_compra_id', 'recepcion_compra_detalle_id'], 'devolucion_compra_detalle_linea_unq');
            $table->index(['empresa_id', 'recepcion_compra_detalle_id'], 'devolucion_compra_origen_idx');
            $table->foreign(['empresa_id', 'devolucion_compra_id', 'recepcion_compra_id'], 'devolucion_compra_detalle_cabecera_fk')
                ->references(['empresa_id', 'id', 'recepcion_compra_id'])
                ->on('devoluciones_compra')
                ->cascadeOnDelete();
            $table->foreign(['empresa_id', 'recepcion_compra_id', 'recepcion_compra_detalle_id'], 'devolucion_compra_detalle_origen_fk')
                ->references(['empresa_id', 'recepcion_compra_id', 'id'])
                ->on('recepcion_compra_detalles')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'operacion_inventario_id'], 'devolucion_compra_detalle_operacion_fk')
                ->references(['empresa_id', 'id'])
                ->on('operaciones_inventario')
                ->restrictOnDelete();
        });

        Schema::create('devoluciones_venta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('pedido_venta_id');
            $table->unsignedBigInteger('despacho_venta_id');
            $table->unsignedBigInteger('serie_documento_id');
            $table->unsignedBigInteger('correlativo');
            $table->unsignedBigInteger('usuario_id');
            $table->string('numero', 40);
            $table->char('clave_idempotencia', 36);
            $table->char('hash_solicitud', 64);
            $table->date('fecha');
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'numero'], 'devolucion_venta_empresa_numero_unq');
            $table->unique(['empresa_id', 'id'], 'devolucion_venta_empresa_id_unq');
            $table->unique(['empresa_id', 'id', 'despacho_venta_id'], 'devolucion_venta_cabecera_despacho_unq');
            $table->unique(['empresa_id', 'serie_documento_id', 'correlativo'], 'devolucion_venta_serie_correlativo_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'devolucion_venta_idempotencia_unq');
            $table->index(['empresa_id', 'pedido_venta_id', 'fecha'], 'devolucion_venta_pedido_fecha_idx');
            $table->foreign(['empresa_id', 'despacho_venta_id', 'pedido_venta_id'], 'devolucion_venta_despacho_fk')
                ->references(['empresa_id', 'id', 'pedido_venta_id'])
                ->on('despachos_venta')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'serie_documento_id'], 'devolucion_venta_serie_fk')
                ->references(['empresa_id', 'id'])
                ->on('series_documentos')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'devolucion_venta_usuario_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
        });

        Schema::create('devolucion_venta_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('devolucion_venta_id');
            $table->unsignedBigInteger('despacho_venta_id');
            $table->unsignedBigInteger('despacho_venta_detalle_id');
            $table->unsignedBigInteger('operacion_inventario_id');
            $table->decimal('cantidad', 20, 4)->unsigned();
            $table->decimal('costo_unitario', 24, 10)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'devolucion_venta_id', 'despacho_venta_detalle_id'], 'devolucion_venta_detalle_linea_unq');
            $table->index(['empresa_id', 'despacho_venta_detalle_id'], 'devolucion_venta_origen_idx');
            $table->foreign(['empresa_id', 'devolucion_venta_id', 'despacho_venta_id'], 'devolucion_venta_detalle_cabecera_fk')
                ->references(['empresa_id', 'id', 'despacho_venta_id'])
                ->on('devoluciones_venta')
                ->cascadeOnDelete();
            $table->foreign(['empresa_id', 'despacho_venta_id', 'despacho_venta_detalle_id'], 'devolucion_venta_detalle_origen_fk')
                ->references(['empresa_id', 'despacho_venta_id', 'id'])
                ->on('despacho_venta_detalles')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'operacion_inventario_id'], 'devolucion_venta_detalle_operacion_fk')
                ->references(['empresa_id', 'id'])
                ->on('operaciones_inventario')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devolucion_venta_detalles');
        Schema::dropIfExists('devoluciones_venta');
        Schema::dropIfExists('devolucion_compra_detalles');
        Schema::dropIfExists('devoluciones_compra');

        Schema::table('despacho_venta_detalles', function (Blueprint $table): void {
            $table->dropUnique('despacho_detalle_empresa_despacho_id_unq');
        });
        Schema::table('despachos_venta', function (Blueprint $table): void {
            $table->dropUnique('despacho_venta_empresa_id_pedido_unq');
        });
        Schema::table('recepcion_compra_detalles', function (Blueprint $table): void {
            $table->dropUnique('recepcion_detalle_empresa_recepcion_id_unq');
        });
        Schema::table('recepciones_compra', function (Blueprint $table): void {
            $table->dropUnique('recepcion_compra_empresa_id_orden_unq');
        });
    }
};
