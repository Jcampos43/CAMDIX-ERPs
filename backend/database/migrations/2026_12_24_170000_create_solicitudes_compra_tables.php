<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes_compra', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->unsignedBigInteger('usuario_solicita_id');
            $table->unsignedBigInteger('usuario_aprueba_id')->nullable();
            $table->unsignedBigInteger('usuario_rechaza_id')->nullable();
            $table->unsignedBigInteger('orden_compra_id')->nullable();
            $table->string('estado', 24)->default('borrador');
            $table->text('motivo');
            $table->text('motivo_rechazo')->nullable();
            $table->timestamp('enviado_at')->nullable();
            $table->timestamp('aprobado_at')->nullable();
            $table->timestamp('rechazado_at')->nullable();
            $table->timestamp('convertido_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['empresa_id', 'id'], 'sol_compra_empresa_id_unq');
            $table->unique(['empresa_id', 'orden_compra_id'], 'sol_compra_orden_empresa_unq');
            $table->index(['empresa_id', 'estado', 'created_at'], 'sol_compra_empresa_estado_idx');
            $table->foreign(['empresa_id', 'usuario_solicita_id'], 'sol_compra_solicitante_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_aprueba_id'], 'sol_compra_aprobador_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_rechaza_id'], 'sol_compra_rechazador_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'orden_compra_id'], 'sol_compra_orden_fk')
                ->references(['empresa_id', 'id'])->on('ordenes_compra')->restrictOnDelete();
        });

        Schema::create('solicitudes_compra_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('solicitud_compra_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('unidad_medida_id');
            $table->decimal('cantidad_requerida', 22, 6)->unsigned();
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'sol_compra_det_empresa_id_unq');
            $table->unique(['empresa_id', 'solicitud_compra_id', 'producto_id'], 'sol_compra_det_producto_unq');
            $table->index(['empresa_id', 'producto_id'], 'sol_compra_det_producto_idx');
            $table->foreign(['empresa_id', 'solicitud_compra_id'], 'sol_compra_det_solicitud_fk')
                ->references(['empresa_id', 'id'])->on('solicitudes_compra')->cascadeOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'sol_compra_det_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'unidad_medida_id'], 'sol_compra_det_unidad_fk')
                ->references(['empresa_id', 'id'])->on('unidades_medida')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_compra_detalles');
        Schema::dropIfExists('solicitudes_compra');
    }
};
