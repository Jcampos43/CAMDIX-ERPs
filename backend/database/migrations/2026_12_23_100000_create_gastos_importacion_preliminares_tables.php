<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gastos_importacion_preliminares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('seguimiento_importacion_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('concepto', 200);
            $table->string('referencia_documental', 120)->nullable();
            $table->date('fecha_referencia');
            $table->char('moneda', 3);
            $table->decimal('importe_referencial', 40, 2)->unsigned();
            $table->char('clave_idempotencia', 36);
            $table->char('solicitud_hash', 64);
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'gasto_imp_preliminar_empresa_id_unq');
            $table->unique(['empresa_id', 'seguimiento_importacion_id', 'clave_idempotencia'], 'gasto_imp_preliminar_idem_unq');
            $table->index(['empresa_id', 'seguimiento_importacion_id', 'fecha_referencia'], 'gasto_imp_preliminar_fecha_idx');
            $table->foreign('empresa_id', 'gasto_imp_preliminar_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'seguimiento_importacion_id'], 'gasto_imp_preliminar_seguimiento_fk')
                ->references(['empresa_id', 'id'])->on('seguimientos_importacion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'gasto_imp_preliminar_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('gasto_importacion_distribuciones_preliminares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('gasto_importacion_preliminar_id');
            $table->unsignedBigInteger('recepcion_compra_id');
            $table->unsignedBigInteger('compra_detalle_id');
            $table->decimal('base_cantidad', 20, 4)->unsigned();
            $table->decimal('importe_referencial_distribuido', 40, 2)->unsigned();
            $table->timestamps();

            $table->unique(
                ['empresa_id', 'gasto_importacion_preliminar_id', 'recepcion_compra_id', 'compra_detalle_id'],
                'gasto_imp_distribucion_linea_unq'
            );
            $table->index(['empresa_id', 'recepcion_compra_id', 'compra_detalle_id'], 'gasto_imp_distribucion_recepcion_idx');
            $table->foreign(['empresa_id', 'gasto_importacion_preliminar_id'], 'gasto_imp_distribucion_gasto_fk')
                ->references(['empresa_id', 'id'])->on('gastos_importacion_preliminares')->restrictOnDelete();
            $table->foreign(['empresa_id', 'recepcion_compra_id', 'compra_detalle_id'], 'gasto_imp_distribucion_linea_recepcion_fk')
                ->references(['empresa_id', 'recepcion_compra_id', 'compra_detalle_id'])
                ->on('recepcion_compra_detalles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gasto_importacion_distribuciones_preliminares');
        Schema::dropIfExists('gastos_importacion_preliminares');
    }
};
