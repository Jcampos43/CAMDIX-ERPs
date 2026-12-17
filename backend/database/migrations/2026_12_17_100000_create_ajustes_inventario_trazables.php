<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ajustes_inventario', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'id'], 'ajuste_inventario_empresa_id_unq');
            $table->unsignedBigInteger('operacion_id')->nullable();
            $table->unique(['empresa_id', 'operacion_id'], 'ajuste_inventario_operacion_unq');
            $table->foreign(['empresa_id', 'operacion_id'], 'ajuste_inventario_operacion_fk')
                ->references(['empresa_id', 'id'])->on('operaciones_inventario')->restrictOnDelete();
        });

        Schema::create('ajustes_inventario_lotes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('ajuste_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('lote_id')->nullable();
            $table->string('codigo_lote', 100);
            $table->date('fecha_ingreso');
            $table->date('fecha_vencimiento')->nullable();
            $table->string('estado_sistema', 20)->nullable();
            $table->decimal('cantidad_sistema', 22, 6)->unsigned();
            $table->decimal('cantidad_contada', 22, 6)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'ajuste_id', 'codigo_lote'], 'ajuste_inv_lote_codigo_unq');
            $table->index(['empresa_id', 'ajuste_id', 'lote_id'], 'ajuste_inv_lote_snapshot_idx');
            $table->foreign(['empresa_id', 'ajuste_id'], 'ajuste_inv_lote_ajuste_fk')
                ->references(['empresa_id', 'id'])->on('ajustes_inventario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'ajuste_inv_lote_almacen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'ajuste_inv_lote_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'lote_id', 'producto_id'], 'ajuste_inv_lote_lote_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('inventario_lotes')->restrictOnDelete();
        });

        Schema::create('ajustes_inventario_series', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('ajuste_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('serie_id')->nullable();
            $table->unsignedBigInteger('almacen_sistema_id')->nullable();
            $table->unsignedBigInteger('lote_sistema_id')->nullable();
            $table->string('numero_serie', 120);
            $table->string('estado_sistema', 20)->nullable();
            $table->string('codigo_lote_contado', 100)->nullable();
            $table->boolean('contada')->default(false);
            $table->timestamps();

            $table->unique(['empresa_id', 'ajuste_id', 'numero_serie'], 'ajuste_inv_serie_numero_unq');
            $table->index(['empresa_id', 'ajuste_id', 'serie_id'], 'ajuste_inv_serie_snapshot_idx');
            $table->foreign(['empresa_id', 'ajuste_id'], 'ajuste_inv_serie_ajuste_fk')
                ->references(['empresa_id', 'id'])->on('ajustes_inventario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'ajuste_inv_serie_almacen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'ajuste_inv_serie_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'serie_id', 'producto_id'], 'ajuste_inv_serie_serie_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('inventario_series')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_sistema_id'], 'ajuste_inv_serie_almacen_sys_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'lote_sistema_id', 'producto_id'], 'ajuste_inv_serie_lote_sys_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('inventario_lotes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ajustes_inventario_series');
        Schema::dropIfExists('ajustes_inventario_lotes');

        Schema::table('ajustes_inventario', function (Blueprint $table): void {
            $table->dropForeign('ajuste_inventario_operacion_fk');
            $table->dropUnique('ajuste_inventario_operacion_unq');
            $table->dropColumn('operacion_id');
            $table->dropUnique('ajuste_inventario_empresa_id_unq');
        });
    }
};
