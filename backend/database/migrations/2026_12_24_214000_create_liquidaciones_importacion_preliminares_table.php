<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('liquidaciones_importacion_preliminares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('seguimiento_importacion_id');
            $table->unsignedBigInteger('usuario_id');
            $table->unsignedInteger('version');
            $table->char('clave_idempotencia', 36);
            $table->char('solicitud_hash', 64);
            $table->string('estado', 24);
            $table->json('snapshot');
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'liq_imp_pre_empresa_id_unq');
            $table->unique(['empresa_id', 'seguimiento_importacion_id', 'version'], 'liq_imp_pre_version_unq');
            $table->unique(['empresa_id', 'seguimiento_importacion_id', 'clave_idempotencia'], 'liq_imp_pre_idem_unq');
            $table->index(['empresa_id', 'seguimiento_importacion_id', 'created_at'], 'liq_imp_pre_fecha_idx');
            $table->foreign('empresa_id', 'liq_imp_pre_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'seguimiento_importacion_id'], 'liq_imp_pre_seguimiento_fk')
                ->references(['empresa_id', 'id'])->on('seguimientos_importacion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'liq_imp_pre_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('liquidaciones_importacion_preliminares');
    }
};
