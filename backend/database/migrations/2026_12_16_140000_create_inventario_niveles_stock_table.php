<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventario_niveles_stock', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->decimal('cantidad_minima', 22, 6)->unsigned()->nullable();
            $table->decimal('cantidad_maxima', 22, 6)->unsigned()->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'almacen_id', 'producto_id'], 'inventario_nivel_stock_empresa_almacen_producto_unq');
            $table->foreign(['empresa_id', 'almacen_id'], 'inventario_nivel_stock_almacen_empresa_fk')
                ->references(['empresa_id', 'id'])
                ->on('almacenes')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'inventario_nivel_stock_producto_empresa_fk')
                ->references(['empresa_id', 'id'])
                ->on('productos')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_niveles_stock');
    }
};
