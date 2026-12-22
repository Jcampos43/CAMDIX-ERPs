<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimiento_inventario_series', function (Blueprint $table): void {
            $table->boolean('seleccion_manual')->default(false)->after('sentido');
            $table->unsignedBigInteger('seleccionado_por')->nullable()->after('seleccion_manual');
            $table->string('motivo_seleccion', 500)->nullable()->after('seleccionado_por');
            $table->foreign(['empresa_id', 'seleccionado_por'], 'mov_serie_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('movimiento_inventario_series', function (Blueprint $table): void {
            $table->dropForeign('mov_serie_usuario_fk');
            $table->dropColumn(['seleccion_manual', 'seleccionado_por', 'motivo_seleccion']);
        });
    }
};
