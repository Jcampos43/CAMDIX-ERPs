<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias_productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->unsignedBigInteger('categoria_padre_id')->nullable();
            $table->string('codigo', 30);
            $table->string('nombre', 150);
            $table->text('descripcion')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'codigo'], 'categoria_producto_empresa_codigo_unico');
            $table->unique(['empresa_id', 'id'], 'categoria_producto_empresa_id_unico');
            $table->index(['empresa_id', 'activo'], 'categoria_producto_empresa_activo_idx');
            $table->foreign(['empresa_id', 'categoria_padre_id'], 'categoria_producto_padre_misma_empresa_fk')
                ->references(['empresa_id', 'id'])
                ->on('categorias_productos')
                ->restrictOnDelete();
        });

        Schema::create('unidades_medida', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('codigo', 30);
            $table->string('codigo_sunat', 10)->nullable();
            $table->string('descripcion', 120);
            $table->string('simbolo', 20);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'codigo'], 'unidad_medida_empresa_codigo_unico');
            $table->unique(['empresa_id', 'codigo_sunat'], 'unidad_medida_empresa_sunat_unico');
            $table->unique(['empresa_id', 'id'], 'unidad_medida_empresa_id_unico');
            $table->index(['empresa_id', 'activo'], 'unidad_medida_empresa_activo_idx');
        });

        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->unsignedBigInteger('categoria_id')->nullable();
            $table->unsignedBigInteger('unidad_medida_id');
            $table->string('codigo', 50);
            $table->string('codigo_barras', 64)->nullable();
            $table->string('codigo_catalogo_sunat', 30)->nullable();
            $table->string('nombre', 200);
            $table->text('descripcion')->nullable();
            $table->string('tipo', 20);
            $table->decimal('precio_venta', 15, 2)->default(0);
            $table->decimal('precio_compra_referencial', 15, 2)->nullable();
            $table->string('tipo_afectacion_tributaria', 10)->nullable();
            $table->boolean('controla_existencias')->default(true);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['empresa_id', 'codigo'], 'producto_empresa_codigo_unico');
            $table->unique(['empresa_id', 'codigo_barras'], 'producto_empresa_barras_unico');
            $table->unique(['empresa_id', 'id'], 'producto_empresa_id_unico');
            $table->index(['empresa_id', 'tipo', 'activo'], 'producto_empresa_tipo_activo_idx');
            $table->foreign(['empresa_id', 'categoria_id'], 'producto_categoria_misma_empresa_fk')
                ->references(['empresa_id', 'id'])
                ->on('categorias_productos')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'unidad_medida_id'], 'producto_unidad_misma_empresa_fk')
                ->references(['empresa_id', 'id'])
                ->on('unidades_medida')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('productos');
        Schema::dropIfExists('unidades_medida');
        Schema::dropIfExists('categorias_productos');
    }
};
