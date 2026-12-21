<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resultados_preliminares_produccion', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('usuario_id');
            $table->decimal('cantidad', 22, 6)->unsigned();
            $table->date('fecha_produccion');
            $table->text('observacion')->nullable();
            $table->string('clave_idempotencia', 90);
            $table->char('hash_solicitud', 64);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['empresa_id', 'id'], 'res_prod_pre_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'res_prod_pre_idem_unq');
            $table->index(['empresa_id', 'orden_produccion_id', 'created_at'], 'res_prod_pre_orden_fecha_idx');
            $table->foreign(['empresa_id', 'orden_produccion_id'], 'res_prod_pre_orden_fk')
                ->references(['empresa_id', 'id'])->on('ordenes_produccion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'res_prod_pre_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('reversiones_resultados_preliminares_produccion', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('resultado_id');
            $table->unsignedBigInteger('usuario_id');
            $table->text('motivo');
            $table->string('clave_idempotencia', 90);
            $table->char('hash_solicitud', 64);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['empresa_id', 'resultado_id'], 'rev_res_prod_pre_resultado_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'rev_res_prod_pre_idem_unq');
            $table->index(['empresa_id', 'created_at'], 'rev_res_prod_pre_fecha_idx');
            $table->foreign(['empresa_id', 'resultado_id'], 'rev_res_prod_pre_resultado_fk')
                ->references(['empresa_id', 'id'])->on('resultados_preliminares_produccion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'rev_res_prod_pre_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['reversiones_resultados_preliminares_produccion', 'resultados_preliminares_produccion'] as $tabla) {
            if (Schema::hasTable($tabla) && DB::table($tabla)->exists()) {
                throw new RuntimeException('No se puede retirar el historial inmutable de resultados preliminares de produccion.');
            }
        }

        Schema::dropIfExists('reversiones_resultados_preliminares_produccion');
        Schema::dropIfExists('resultados_preliminares_produccion');
    }
};
