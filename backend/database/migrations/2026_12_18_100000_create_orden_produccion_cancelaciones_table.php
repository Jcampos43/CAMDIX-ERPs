<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orden_produccion_cancelaciones', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('motivo', 500);
            $table->timestamp('cancelada_at');

            $table->unique(['empresa_id', 'orden_produccion_id'], 'op_cancel_empresa_orden_uq');
            $table->foreign(['empresa_id', 'orden_produccion_id'], 'op_cancel_orden_fk')
                ->references(['empresa_id', 'id'])->on('ordenes_produccion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'op_cancel_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('orden_produccion_cancelaciones')
            && DB::table('orden_produccion_cancelaciones')->exists()) {
            throw new RuntimeException('No se puede eliminar el historial de cancelaciones de ordenes de produccion.');
        }

        Schema::dropIfExists('orden_produccion_cancelaciones');
    }
};
