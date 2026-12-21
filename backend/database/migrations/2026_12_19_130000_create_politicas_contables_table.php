<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('politicas_contables', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedInteger('version');
            $table->string('estado', 24)->default('borrador');
            $table->json('configuracion');
            $table->boolean('contabilizacion_definitiva_habilitada')->default(false);
            $table->unsignedBigInteger('usuario_id');
            $table->unsignedBigInteger('aprobada_por_usuario_id')->nullable();
            $table->timestamp('aprobada_en')->nullable();
            $table->string('referencia_aprobacion', 255)->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'version'], 'politicas_contables_empresa_version_unica');
            $table->index(['empresa_id', 'estado', 'version'], 'politicas_contables_empresa_estado_idx');
            $table->foreign('empresa_id', 'politicas_contables_empresa_fk')
                ->references('id')->on('empresas')->cascadeOnDelete();
            $table->foreign('usuario_id', 'politicas_contables_usuario_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('aprobada_por_usuario_id', 'politicas_contables_aprobador_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('politicas_contables') && DB::table('politicas_contables')->exists()) {
            throw new RuntimeException('No se pueden retirar versiones de politicas contables que conservan historial.');
        }

        Schema::dropIfExists('politicas_contables');
    }
};
