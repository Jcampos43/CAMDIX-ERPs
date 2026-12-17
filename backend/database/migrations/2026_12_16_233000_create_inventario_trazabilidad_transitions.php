<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventario_lotes_eventos', function (Blueprint $table): void {
            $table->unsignedBigInteger('movimiento_id')->nullable()->after('lote_id');
            $table->index(['empresa_id', 'movimiento_id'], 'inv_lote_evento_mov_idx');
            $table->foreign(['empresa_id', 'movimiento_id'], 'inv_lote_evento_mov_fk')
                ->references(['empresa_id', 'id'])->on('movimientos_inventario')->restrictOnDelete();
        });

        Schema::create('operaciones_inventario_idempotencias', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('operacion_inventario_id');
            $table->string('clave_idempotencia', 100);
            $table->char('hash_solicitud', 64);
            $table->timestamps();

            $table->unique(['empresa_id', 'clave_idempotencia'], 'op_inv_idempotencia_empresa_key_unq');
            $table->unique(['empresa_id', 'operacion_inventario_id'], 'op_inv_idempotencia_operacion_unq');
            $table->foreign(['empresa_id', 'operacion_inventario_id'], 'op_inv_idempotencia_operacion_fk')
                ->references(['empresa_id', 'id'])->on('operaciones_inventario')->restrictOnDelete();
        });

        Schema::create('transiciones_trazabilidad_inventario', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('clave_idempotencia', 100);
            $table->char('hash_solicitud', 64);
            $table->date('fecha');
            $table->decimal('cantidad_total', 22, 6)->unsigned();
            $table->text('motivo');
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'inv_traza_transicion_empresa_id_unq');
            $table->unique(['empresa_id', 'id', 'producto_id'], 'inv_traza_transicion_emp_prod_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'inv_traza_transicion_idem_unq');
            $table->index(['empresa_id', 'producto_id', 'fecha'], 'inv_traza_transicion_producto_idx');
            $table->foreign(['empresa_id', 'producto_id'], 'inv_traza_transicion_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'inv_traza_transicion_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('transiciones_trazabilidad_lotes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('transicion_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('lote_id');
            $table->decimal('cantidad', 22, 6)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'transicion_id', 'almacen_id', 'lote_id'], 'inv_traza_transicion_lote_unq');
            $table->index(['empresa_id', 'transicion_id', 'producto_id'], 'inv_traza_lote_trans_prod_idx');
            $table->index(['empresa_id', 'almacen_id', 'producto_id'], 'inv_traza_transicion_lote_lookup');
            $table->foreign(['empresa_id', 'transicion_id', 'producto_id'], 'inv_traza_lote_transicion_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('transiciones_trazabilidad_inventario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'inv_traza_lote_almacen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'lote_id', 'producto_id'], 'inv_traza_lote_lote_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('inventario_lotes')->restrictOnDelete();
        });

        Schema::create('transiciones_trazabilidad_series', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('transicion_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('serie_id');
            $table->timestamps();

            $table->unique(['empresa_id', 'transicion_id', 'serie_id'], 'inv_traza_transicion_serie_unq');
            $table->index(['empresa_id', 'transicion_id', 'producto_id'], 'inv_traza_serie_trans_prod_idx');
            $table->index(['empresa_id', 'almacen_id', 'producto_id'], 'inv_traza_transicion_serie_lookup');
            $table->foreign(['empresa_id', 'transicion_id', 'producto_id'], 'inv_traza_serie_transicion_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('transiciones_trazabilidad_inventario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'inv_traza_serie_almacen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'serie_id', 'producto_id'], 'inv_traza_transicion_serie_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('inventario_series')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operaciones_inventario_idempotencias');
        Schema::dropIfExists('transiciones_trazabilidad_series');
        Schema::dropIfExists('transiciones_trazabilidad_lotes');
        Schema::dropIfExists('transiciones_trazabilidad_inventario');

        Schema::table('inventario_lotes_eventos', function (Blueprint $table): void {
            $table->dropForeign('inv_lote_evento_mov_fk');
            $table->dropIndex('inv_lote_evento_mov_idx');
            $table->dropColumn('movimiento_id');
        });
    }
};
