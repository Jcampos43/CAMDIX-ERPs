<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventario_reserva_eventos', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'id'], 'inv_reserva_evento_empresa_id_unq');
        });

        Schema::create('inventario_reserva_asignaciones', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('reserva_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('lote_id')->nullable();
            $table->unsignedBigInteger('serie_id')->nullable();
            $table->decimal('cantidad_reservada', 22, 6)->unsigned();
            $table->decimal('cantidad_consumida', 22, 6)->unsigned()->default(0);
            $table->decimal('cantidad_liberada', 22, 6)->unsigned()->default(0);
            $table->boolean('seleccion_manual')->default(false);
            $table->unsignedBigInteger('seleccionado_por')->nullable();
            $table->string('motivo_seleccion', 500)->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'inv_reserva_asig_empresa_id_unq');
            $table->index(['empresa_id', 'reserva_id', 'id'], 'inv_reserva_asig_reserva_idx');
            $table->index(['empresa_id', 'producto_id', 'almacen_id', 'lote_id'], 'inv_reserva_asig_lote_idx');
            $table->index(['empresa_id', 'producto_id', 'almacen_id', 'serie_id'], 'inv_reserva_asig_serie_idx');
            $table->index(['empresa_id', 'seleccionado_por'], 'inv_reserva_asig_usuario_idx');

            $table->foreign(['empresa_id', 'reserva_id'], 'inv_reserva_asig_reserva_fk')
                ->references(['empresa_id', 'id'])->on('inventario_reservas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'inv_reserva_asig_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'inv_reserva_asig_almacen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'lote_id', 'producto_id'], 'inv_reserva_asig_lote_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('inventario_lotes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'serie_id', 'producto_id'], 'inv_reserva_asig_serie_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('inventario_series')->restrictOnDelete();
            $table->foreign(['empresa_id', 'seleccionado_por'], 'inv_reserva_asig_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('inventario_reserva_evento_asignaciones', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('evento_id');
            $table->unsignedBigInteger('asignacion_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('lote_id')->nullable();
            $table->unsignedBigInteger('serie_id')->nullable();
            $table->decimal('cantidad', 22, 6)->unsigned();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['empresa_id', 'evento_id', 'id'], 'inv_reserva_evt_asig_evento_idx');
            $table->index(['empresa_id', 'asignacion_id'], 'inv_reserva_evt_asig_asig_idx');
            $table->foreign(['empresa_id', 'evento_id'], 'inv_reserva_evt_asig_evento_fk')
                ->references(['empresa_id', 'id'])->on('inventario_reserva_eventos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'asignacion_id'], 'inv_reserva_evt_asig_asig_fk')
                ->references(['empresa_id', 'id'])->on('inventario_reserva_asignaciones')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'inv_reserva_evt_asig_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'lote_id', 'producto_id'], 'inv_reserva_evt_asig_lote_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('inventario_lotes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'serie_id', 'producto_id'], 'inv_reserva_evt_asig_serie_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('inventario_series')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_reserva_evento_asignaciones');
        Schema::dropIfExists('inventario_reserva_asignaciones');
        Schema::table('inventario_reserva_eventos', function (Blueprint $table): void {
            $table->dropUnique('inv_reserva_evento_empresa_id_unq');
        });
    }
};
