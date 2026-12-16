<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listas_precios', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->string('codigo', 30);
            $table->string('nombre', 150);
            $table->char('moneda', 3);
            $table->date('vigente_desde');
            $table->date('vigente_hasta')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['empresa_id', 'codigo'], 'lista_precio_empresa_codigo_unq');
            $table->unique(['empresa_id', 'id'], 'lista_precio_empresa_id_unq');
            $table->index(['empresa_id', 'activo', 'moneda'], 'lista_precio_empresa_activa_idx');
            $table->foreign('empresa_id', 'lista_precio_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
        });

        Schema::create('lista_precio_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('lista_precio_id');
            $table->unsignedBigInteger('producto_id');
            $table->decimal('precio_unitario', 15, 2)->unsigned();
            $table->timestamps();

            $table->unique(
                ['empresa_id', 'lista_precio_id', 'producto_id'],
                'lista_precio_detalle_producto_unq'
            );
            $table->index(['empresa_id', 'producto_id'], 'lista_precio_detalle_producto_idx');
            $table->foreign(['empresa_id', 'lista_precio_id'], 'lista_precio_detalle_lista_fk')
                ->references(['empresa_id', 'id'])->on('listas_precios')->cascadeOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'lista_precio_detalle_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lista_precio_detalles');
        Schema::dropIfExists('listas_precios');
    }
};
