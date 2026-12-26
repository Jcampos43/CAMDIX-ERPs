<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reaperturas_periodos_contables', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('periodo_contable_id');
            $table->unsignedBigInteger('usuario_id');
            $table->unsignedBigInteger('usuario_cierra_previo_id')->nullable();
            $table->string('motivo', 500);
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->timestamp('cerrado_previo_en')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(
                ['empresa_id', 'periodo_contable_id', 'clave_idempotencia'],
                'reaperturas_periodos_clave_unq',
            );
            $table->index(['empresa_id', 'periodo_contable_id', 'created_at'], 'reaperturas_periodos_hist_idx');
            $table->foreign('empresa_id', 'reaperturas_periodos_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'periodo_contable_id'], 'reaperturas_periodos_periodo_fk')
                ->references(['empresa_id', 'id'])->on('periodos_contables')->restrictOnDelete();
            $table->foreign('usuario_id', 'reaperturas_periodos_usuario_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('usuario_cierra_previo_id', 'reaperturas_periodos_cerrador_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('reaperturas_periodos_contables')
            && DB::table('reaperturas_periodos_contables')->exists()) {
            throw new RuntimeException('No se puede revertir: el historial de reaperturas debe conservarse.');
        }

        Schema::dropIfExists('reaperturas_periodos_contables');
    }
};
