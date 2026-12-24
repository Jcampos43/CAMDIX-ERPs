<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('centros_costo_preliminares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->string('codigo', 50);
            $table->string('nombre', 160);
            $table->text('descripcion')->nullable();
            $table->boolean('activo')->default(true);
            $table->unsignedBigInteger('usuario_crea_id');
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'centros_costo_empresa_id_unq');
            $table->unique(['empresa_id', 'codigo'], 'centros_costo_empresa_codigo_unq');
            $table->index(['empresa_id', 'activo', 'codigo'], 'centros_costo_empresa_activo_idx');
            $table->foreign('empresa_id', 'centros_costo_empresa_fk')->references('id')->on('empresas')->cascadeOnDelete();
            $table->foreign('usuario_crea_id', 'centros_costo_usuario_fk')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('comprobante_contable_borrador_lineas', function (Blueprint $table): void {
            $table->unsignedBigInteger('centro_costo_id')->nullable();
            $table->string('centro_costo_codigo', 50)->nullable();
            $table->string('centro_costo_nombre', 160)->nullable();
            $table->index(['empresa_id', 'centro_costo_id'], 'borrador_linea_centro_costo_idx');
            $table->foreign(['empresa_id', 'centro_costo_id'], 'borrador_linea_centro_costo_fk')
                ->references(['empresa_id', 'id'])->on('centros_costo_preliminares')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('comprobante_contable_borrador_lineas')
            && DB::table('comprobante_contable_borrador_lineas')->whereNotNull('centro_costo_id')->exists()) {
            throw new RuntimeException('No se pueden retirar centros de costo que estén vinculados a comprobantes preliminares.');
        }
        if (Schema::hasTable('centros_costo_preliminares') && DB::table('centros_costo_preliminares')->exists()) {
            throw new RuntimeException('No se pueden retirar centros de costo preliminares que ya contienen historial.');
        }

        Schema::table('comprobante_contable_borrador_lineas', function (Blueprint $table): void {
            $table->dropForeign('borrador_linea_centro_costo_fk');
            $table->dropIndex('borrador_linea_centro_costo_idx');
            $table->dropColumn(['centro_costo_id', 'centro_costo_codigo', 'centro_costo_nombre']);
        });
        Schema::dropIfExists('centros_costo_preliminares');
    }
};
