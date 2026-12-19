<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes_compra', function (Blueprint $table): void {
            $table->unsignedBigInteger('usuario_anula_id')->nullable();
            $table->text('motivo_anulacion')->nullable();
            $table->index(['empresa_id', 'usuario_anula_id'], 'orden_compra_anulador_idx');
            $table->foreign(['empresa_id', 'usuario_anula_id'], 'orden_compra_anulador_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('ordenes_compra')
            && Schema::hasColumn('ordenes_compra', 'usuario_anula_id')
            && Schema::hasColumn('ordenes_compra', 'motivo_anulacion')
            && DB::table('ordenes_compra')->where(fn ($consulta) => $consulta
                ->whereNotNull('usuario_anula_id')
                ->orWhereNotNull('motivo_anulacion'))->exists()) {
            throw new RuntimeException('No se puede retirar la auditoria de anulaciones de compras ya registrada.');
        }

        Schema::table('ordenes_compra', function (Blueprint $table): void {
            $table->dropForeign('orden_compra_anulador_fk');
            $table->dropIndex('orden_compra_anulador_idx');
            $table->dropColumn(['usuario_anula_id', 'motivo_anulacion']);
        });
    }
};
