<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('formulas_produccion', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('producto_id');
            $table->string('codigo', 50);
            $table->string('nombre', 150);
            $table->text('descripcion')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['empresa_id', 'id'], 'formula_prod_empresa_id_unq');
            $table->unique(['empresa_id', 'codigo'], 'formula_prod_empresa_codigo_unq');
            $table->index(['empresa_id', 'activo', 'nombre'], 'formula_prod_empresa_activo_idx');
            $table->foreign(['empresa_id', 'producto_id'], 'formula_prod_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
        });

        Schema::create('formulas_produccion_versiones', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('formula_id');
            $table->unsignedSmallInteger('numero_version');
            $table->decimal('rendimiento', 22, 6)->unsigned();
            $table->unsignedBigInteger('unidad_medida_id');
            $table->string('estado', 16)->default('borrador');
            $table->text('observacion')->nullable();
            $table->timestamp('publicada_at')->nullable();
            $table->unsignedBigInteger('publicada_por')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'formula_version_empresa_id_unq');
            $table->unique(['empresa_id', 'formula_id', 'numero_version'], 'formula_version_secuencia_unq');
            $table->index(['empresa_id', 'formula_id', 'estado', 'numero_version'], 'formula_version_actual_idx');
            $table->foreign(['empresa_id', 'formula_id'], 'formula_version_formula_fk')
                ->references(['empresa_id', 'id'])->on('formulas_produccion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'unidad_medida_id'], 'formula_version_unidad_fk')
                ->references(['empresa_id', 'id'])->on('unidades_medida')->restrictOnDelete();
            $table->foreign(['empresa_id', 'publicada_por'], 'formula_version_publicada_por_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('formulas_produccion_componentes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('version_id');
            $table->unsignedSmallInteger('numero_linea');
            $table->unsignedBigInteger('producto_id');
            $table->decimal('cantidad', 22, 6)->unsigned();
            $table->decimal('merma_porcentaje', 7, 4)->unsigned()->default(0);
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'formula_componente_empresa_id_unq');
            $table->unique(['empresa_id', 'version_id', 'numero_linea'], 'formula_componente_linea_unq');
            $table->index(['empresa_id', 'producto_id'], 'formula_componente_producto_idx');
            $table->foreign(['empresa_id', 'version_id'], 'formula_componente_version_fk')
                ->references(['empresa_id', 'id'])->on('formulas_produccion_versiones')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'formula_componente_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['formulas_produccion_componentes', 'formulas_produccion_versiones', 'formulas_produccion'] as $tabla) {
            if (Schema::hasTable($tabla) && DB::table($tabla)->exists()) {
                throw new RuntimeException('No se pueden retirar formulas versionadas que podrian estar referenciadas por operaciones de produccion.');
            }
        }

        Schema::dropIfExists('formulas_produccion_componentes');
        Schema::dropIfExists('formulas_produccion_versiones');
        Schema::dropIfExists('formulas_produccion');
    }
};
