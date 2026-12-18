<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ordenes_produccion', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('formula_produccion_id');
            $table->unsignedBigInteger('formula_version_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('unidad_medida_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('codigo', 50);
            $table->string('estado', 20)->default('planificada');
            $table->decimal('cantidad_objetivo', 22, 6)->unsigned();
            $table->date('fecha_programada')->nullable();
            $table->string('formula_codigo_snapshot', 50);
            $table->string('formula_nombre_snapshot', 150);
            $table->unsignedSmallInteger('version_numero_snapshot');
            $table->decimal('version_rendimiento_snapshot', 22, 6)->unsigned();
            $table->string('producto_codigo_snapshot', 50);
            $table->string('producto_nombre_snapshot', 150);
            $table->string('unidad_codigo_snapshot', 30);
            $table->string('unidad_simbolo_snapshot', 20)->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'orden_prod_empresa_id_unq');
            $table->unique(['empresa_id', 'codigo'], 'orden_prod_empresa_codigo_unq');
            $table->index(['empresa_id', 'estado', 'created_at'], 'orden_prod_empresa_estado_idx');
            $table->index(['empresa_id', 'fecha_programada'], 'orden_prod_fecha_idx');
            $table->foreign(['empresa_id', 'formula_produccion_id'], 'orden_prod_formula_fk')
                ->references(['empresa_id', 'id'])->on('formulas_produccion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'formula_version_id'], 'orden_prod_version_fk')
                ->references(['empresa_id', 'id'])->on('formulas_produccion_versiones')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'orden_prod_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'unidad_medida_id'], 'orden_prod_unidad_fk')
                ->references(['empresa_id', 'id'])->on('unidades_medida')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'orden_prod_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('orden_produccion_componentes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('formula_componente_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('unidad_medida_id');
            $table->unsignedSmallInteger('numero_linea');
            $table->string('producto_codigo_snapshot', 50);
            $table->string('producto_nombre_snapshot', 150);
            $table->string('unidad_codigo_snapshot', 30);
            $table->string('unidad_simbolo_snapshot', 20)->nullable();
            $table->decimal('cantidad_base', 22, 6)->unsigned();
            $table->decimal('merma_porcentaje', 7, 4)->unsigned();
            $table->decimal('cantidad_requerida', 22, 6)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'orden_prod_comp_empresa_id_unq');
            $table->unique(['empresa_id', 'orden_produccion_id', 'numero_linea'], 'orden_prod_comp_linea_unq');
            $table->foreign(['empresa_id', 'orden_produccion_id'], 'orden_prod_comp_orden_fk')
                ->references(['empresa_id', 'id'])->on('ordenes_produccion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'formula_componente_id'], 'orden_prod_comp_origen_fk')
                ->references(['empresa_id', 'id'])->on('formulas_produccion_componentes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'orden_prod_comp_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'unidad_medida_id'], 'orden_prod_comp_unidad_fk')
                ->references(['empresa_id', 'id'])->on('unidades_medida')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['orden_produccion_componentes', 'ordenes_produccion'] as $tabla) {
            if (Schema::hasTable($tabla) && DB::table($tabla)->exists()) {
                throw new RuntimeException('No se pueden eliminar snapshots de ordenes de produccion.');
            }
        }

        Schema::dropIfExists('orden_produccion_componentes');
        Schema::dropIfExists('ordenes_produccion');
    }
};
