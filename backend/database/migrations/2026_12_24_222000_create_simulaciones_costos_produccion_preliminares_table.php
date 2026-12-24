<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simulaciones_costos_produccion_preliminares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('usuario_id');
            $table->unsignedInteger('version');
            $table->unsignedInteger('politica_version')->nullable();
            $table->string('estado', 40)->default('preliminar_no_contabilizado');
            $table->string('clave_idempotencia', 90);
            $table->char('hash_solicitud', 64);
            $table->char('hash_snapshot', 64);
            $table->json('snapshot');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['empresa_id', 'id'], 'sim_cost_prod_pre_empresa_id_unq');
            $table->unique(
                ['empresa_id', 'orden_produccion_id', 'version'],
                'sim_cost_prod_pre_orden_version_unq'
            );
            $table->unique(['empresa_id', 'clave_idempotencia'], 'sim_cost_prod_pre_idem_unq');
            $table->index(
                ['empresa_id', 'orden_produccion_id', 'created_at'],
                'sim_cost_prod_pre_orden_fecha_idx'
            );
            $table->foreign(['empresa_id', 'orden_produccion_id'], 'sim_cost_prod_pre_orden_fk')
                ->references(['empresa_id', 'id'])->on('ordenes_produccion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'sim_cost_prod_pre_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('simulaciones_costos_produccion_preliminares')
            && DB::table('simulaciones_costos_produccion_preliminares')->exists()) {
            throw new RuntimeException('No se puede eliminar el historial inmutable de simulaciones preliminares de costos de produccion.');
        }

        Schema::dropIfExists('simulaciones_costos_produccion_preliminares');
    }
};
