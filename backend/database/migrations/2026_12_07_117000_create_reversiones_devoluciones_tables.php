<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devolucion_compra_detalles', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'devolucion_compra_id', 'id'], 'devolucion_compra_detalle_empresa_id_unq');
        });

        Schema::table('devolucion_venta_detalles', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'devolucion_venta_id', 'id'], 'devolucion_venta_detalle_empresa_id_unq');
        });

        Schema::create('reversiones_devolucion_compra', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('devolucion_compra_id');
            $table->unsignedBigInteger('serie_documento_id');
            $table->unsignedBigInteger('correlativo');
            $table->unsignedBigInteger('usuario_id');
            $table->string('numero', 40);
            $table->char('clave_idempotencia', 36);
            $table->char('hash_solicitud', 64);
            $table->date('fecha');
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'devolucion_compra_id'], 'reversion_compra_devolucion_unq');
            $table->unique(['empresa_id', 'id'], 'reversion_compra_empresa_id_unq');
            $table->unique(['empresa_id', 'id', 'devolucion_compra_id'], 'reversion_compra_empresa_id_devolucion_unq');
            $table->unique(['empresa_id', 'numero'], 'reversion_compra_empresa_numero_unq');
            $table->unique(['empresa_id', 'serie_documento_id', 'correlativo'], 'reversion_compra_serie_correlativo_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'reversion_compra_idempotencia_unq');

            $table->foreign(['empresa_id', 'devolucion_compra_id'], 'reversion_compra_devolucion_fk')
                ->references(['empresa_id', 'id'])
                ->on('devoluciones_compra')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'serie_documento_id'], 'reversion_compra_serie_fk')
                ->references(['empresa_id', 'id'])
                ->on('series_documentos')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'reversion_compra_usuario_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
        });

        Schema::create('reversion_devolucion_compra_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('reversion_devolucion_compra_id');
            $table->unsignedBigInteger('devolucion_compra_id');
            $table->unsignedBigInteger('devolucion_compra_detalle_id');
            $table->unsignedBigInteger('operacion_inventario_id');
            $table->decimal('cantidad', 20, 4)->unsigned();
            $table->decimal('costo_unitario', 24, 10)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'reversion_devolucion_compra_id', 'devolucion_compra_detalle_id'], 'reversion_compra_detalle_linea_unq');
            $table->foreign(['empresa_id', 'reversion_devolucion_compra_id', 'devolucion_compra_id'], 'reversion_compra_detalle_cabecera_fk')
                ->references(['empresa_id', 'id', 'devolucion_compra_id'])
                ->on('reversiones_devolucion_compra')
                ->cascadeOnDelete();
            $table->foreign(['empresa_id', 'devolucion_compra_id', 'devolucion_compra_detalle_id'], 'reversion_compra_detalle_origen_fk')
                ->references(['empresa_id', 'devolucion_compra_id', 'id'])
                ->on('devolucion_compra_detalles')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'operacion_inventario_id'], 'reversion_compra_detalle_operacion_fk')
                ->references(['empresa_id', 'id'])
                ->on('operaciones_inventario')
                ->restrictOnDelete();
        });

        Schema::create('reversiones_devolucion_venta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('devolucion_venta_id');
            $table->unsignedBigInteger('serie_documento_id');
            $table->unsignedBigInteger('correlativo');
            $table->unsignedBigInteger('usuario_id');
            $table->string('numero', 40);
            $table->char('clave_idempotencia', 36);
            $table->char('hash_solicitud', 64);
            $table->date('fecha');
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'devolucion_venta_id'], 'reversion_venta_devolucion_unq');
            $table->unique(['empresa_id', 'id'], 'reversion_venta_empresa_id_unq');
            $table->unique(['empresa_id', 'id', 'devolucion_venta_id'], 'reversion_venta_empresa_id_devolucion_unq');
            $table->unique(['empresa_id', 'numero'], 'reversion_venta_empresa_numero_unq');
            $table->unique(['empresa_id', 'serie_documento_id', 'correlativo'], 'reversion_venta_serie_correlativo_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'reversion_venta_idempotencia_unq');

            $table->foreign(['empresa_id', 'devolucion_venta_id'], 'reversion_venta_devolucion_fk')
                ->references(['empresa_id', 'id'])
                ->on('devoluciones_venta')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'serie_documento_id'], 'reversion_venta_serie_fk')
                ->references(['empresa_id', 'id'])
                ->on('series_documentos')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'reversion_venta_usuario_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
        });

        Schema::create('reversion_devolucion_venta_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('reversion_devolucion_venta_id');
            $table->unsignedBigInteger('devolucion_venta_id');
            $table->unsignedBigInteger('devolucion_venta_detalle_id');
            $table->unsignedBigInteger('operacion_inventario_id');
            $table->decimal('cantidad', 20, 4)->unsigned();
            $table->decimal('costo_unitario', 24, 10)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'reversion_devolucion_venta_id', 'devolucion_venta_detalle_id'], 'reversion_venta_detalle_linea_unq');
            $table->foreign(['empresa_id', 'reversion_devolucion_venta_id', 'devolucion_venta_id'], 'reversion_venta_detalle_cabecera_fk')
                ->references(['empresa_id', 'id', 'devolucion_venta_id'])
                ->on('reversiones_devolucion_venta')
                ->cascadeOnDelete();
            $table->foreign(['empresa_id', 'devolucion_venta_id', 'devolucion_venta_detalle_id'], 'reversion_venta_detalle_origen_fk')
                ->references(['empresa_id', 'devolucion_venta_id', 'id'])
                ->on('devolucion_venta_detalles')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'operacion_inventario_id'], 'reversion_venta_detalle_operacion_fk')
                ->references(['empresa_id', 'id'])
                ->on('operaciones_inventario')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reversion_devolucion_venta_detalles');
        Schema::dropIfExists('reversiones_devolucion_venta');
        Schema::dropIfExists('reversion_devolucion_compra_detalles');
        Schema::dropIfExists('reversiones_devolucion_compra');

        Schema::table('devolucion_venta_detalles', function (Blueprint $table): void {
            $table->dropUnique('devolucion_venta_detalle_empresa_id_unq');
        });
        Schema::table('devolucion_compra_detalles', function (Blueprint $table): void {
            $table->dropUnique('devolucion_compra_detalle_empresa_id_unq');
        });
    }
};
