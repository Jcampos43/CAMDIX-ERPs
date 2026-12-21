<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seguimientos_importacion', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('proveedor_id');
            $table->unsignedBigInteger('usuario_crea_id');
            $table->string('referencia_transporte', 100);
            $table->string('transportista', 150)->nullable();
            $table->date('fecha_estimada_arribo')->nullable();
            $table->string('estado_actual', 24)->default('planificado');
            $table->char('clave_idempotencia', 36);
            $table->char('solicitud_hash', 64);
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'seg_import_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'seg_import_idem_unq');
            $table->index(['empresa_id', 'proveedor_id', 'estado_actual'], 'seg_import_prov_estado_idx');
            $table->foreign('empresa_id', 'seg_import_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'proveedor_id'], 'seg_import_proveedor_fk')
                ->references(['empresa_id', 'id'])->on('terceros')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_crea_id'], 'seg_import_creador_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('seguimiento_importacion_ordenes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('seguimiento_importacion_id');
            $table->unsignedBigInteger('orden_compra_id');
            $table->timestamps();

            $table->unique(['empresa_id', 'seguimiento_importacion_id', 'orden_compra_id'], 'seg_import_orden_unq');
            $table->index(['empresa_id', 'orden_compra_id'], 'seg_import_orden_compra_idx');
            $table->foreign(['empresa_id', 'seguimiento_importacion_id'], 'seg_import_orden_seguimiento_fk')
                ->references(['empresa_id', 'id'])->on('seguimientos_importacion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'orden_compra_id'], 'seg_import_orden_orden_fk')
                ->references(['empresa_id', 'id'])->on('ordenes_compra')->restrictOnDelete();
        });

        Schema::create('seguimiento_importacion_recepciones', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('seguimiento_importacion_id');
            $table->unsignedBigInteger('recepcion_compra_id');
            $table->timestamps();

            $table->unique(['empresa_id', 'seguimiento_importacion_id', 'recepcion_compra_id'], 'seg_import_recepcion_unq');
            $table->unique(['empresa_id', 'recepcion_compra_id'], 'seg_import_recepcion_unica');
            $table->foreign(['empresa_id', 'seguimiento_importacion_id'], 'seg_import_recepcion_seguimiento_fk')
                ->references(['empresa_id', 'id'])->on('seguimientos_importacion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'recepcion_compra_id'], 'seg_import_recepcion_recepcion_fk')
                ->references(['empresa_id', 'id'])->on('recepciones_compra')->restrictOnDelete();
        });

        Schema::create('seguimiento_importacion_eventos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('seguimiento_importacion_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('estado', 24)->nullable();
            $table->text('nota')->nullable();
            $table->char('clave_idempotencia', 36);
            $table->char('solicitud_hash', 64);
            $table->timestamps();

            $table->unique(['empresa_id', 'seguimiento_importacion_id', 'clave_idempotencia'], 'seg_import_evento_idem_unq');
            $table->index(['empresa_id', 'seguimiento_importacion_id', 'created_at'], 'seg_import_evento_fecha_idx');
            $table->foreign(['empresa_id', 'seguimiento_importacion_id'], 'seg_import_evento_seguimiento_fk')
                ->references(['empresa_id', 'id'])->on('seguimientos_importacion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'seg_import_evento_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seguimiento_importacion_eventos');
        Schema::dropIfExists('seguimiento_importacion_recepciones');
        Schema::dropIfExists('seguimiento_importacion_ordenes');
        Schema::dropIfExists('seguimientos_importacion');
    }
};
