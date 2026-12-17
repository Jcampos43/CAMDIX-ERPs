<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table): void {
            $table->boolean('controla_lotes')->default(false)->after('controla_existencias');
            $table->boolean('controla_vencimientos')->default(false)->after('controla_lotes');
            $table->boolean('controla_series')->default(false)->after('controla_vencimientos');
        });

        Schema::table('movimientos_inventario', function (Blueprint $table): void {
            $table->unique(
                ['empresa_id', 'id', 'almacen_id', 'producto_id'],
                'mov_inv_traza_ref_unq'
            );
            $table->unique(['empresa_id', 'id'], 'mov_inv_empresa_id_unq');
        });

        Schema::create('inventario_lotes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('producto_id');
            $table->string('codigo_lote', 100);
            $table->date('fecha_ingreso');
            $table->date('fecha_vencimiento')->nullable();
            $table->string('estado', 20)->default('disponible');
            $table->timestamps();

            $table->unique(['empresa_id', 'id', 'producto_id'], 'inv_lote_empresa_id_prod_unq');
            $table->unique(['empresa_id', 'id'], 'inv_lote_empresa_id_unq');
            $table->unique(['empresa_id', 'producto_id', 'codigo_lote'], 'inv_lote_empresa_prod_codigo_unq');
            $table->index(['empresa_id', 'producto_id', 'fecha_vencimiento', 'fecha_ingreso'], 'inv_lote_fefo_fifo_idx');
            $table->foreign(['empresa_id', 'producto_id'], 'inv_lote_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
        });

        Schema::create('inventario_lotes_saldos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('lote_id');
            $table->decimal('cantidad', 22, 6)->unsigned()->default(0);
            $table->timestamps();

            $table->unique(['empresa_id', 'almacen_id', 'producto_id', 'lote_id'], 'inv_lote_saldo_empresa_key_unq');
            $table->index(['empresa_id', 'producto_id', 'almacen_id'], 'inv_lote_saldo_lookup_idx');
            $table->foreign(['empresa_id', 'almacen_id'], 'inv_lote_saldo_almacen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'inv_lote_saldo_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'lote_id', 'producto_id'], 'inv_lote_saldo_lote_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('inventario_lotes')->restrictOnDelete();
        });

        Schema::create('inventario_series', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('lote_id')->nullable();
            $table->unsignedBigInteger('almacen_id')->nullable();
            $table->string('numero_serie', 120);
            $table->string('estado', 20)->default('disponible');
            $table->timestamps();

            $table->unique(['empresa_id', 'id', 'producto_id'], 'inv_serie_empresa_id_prod_unq');
            $table->unique(['empresa_id', 'producto_id', 'numero_serie'], 'inv_serie_empresa_prod_num_unq');
            $table->index(['empresa_id', 'producto_id', 'almacen_id', 'estado'], 'inv_serie_saldo_lookup_idx');
            $table->foreign(['empresa_id', 'producto_id'], 'inv_serie_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'lote_id', 'producto_id'], 'inv_serie_lote_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('inventario_lotes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'inv_serie_almacen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
        });

        Schema::create('movimiento_inventario_lotes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('movimiento_id');
            $table->unsignedBigInteger('movimiento_origen_id')->nullable();
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('lote_id');
            $table->string('sentido', 12);
            $table->decimal('cantidad', 22, 6)->unsigned();
            $table->boolean('seleccion_manual')->default(false);
            $table->unsignedBigInteger('seleccionado_por')->nullable();
            $table->string('motivo_seleccion', 500)->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'movimiento_id', 'lote_id', 'sentido'], 'mov_lote_mov_lote_sentido_unq');
            $table->index(['empresa_id', 'lote_id', 'created_at'], 'mov_lote_historial_idx');
            $table->foreign(['empresa_id', 'movimiento_id', 'almacen_id', 'producto_id'], 'mov_lote_movimiento_fk')
                ->references(['empresa_id', 'id', 'almacen_id', 'producto_id'])
                ->on('movimientos_inventario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'movimiento_origen_id'], 'mov_lote_origen_fk')
                ->references(['empresa_id', 'id'])->on('movimientos_inventario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'lote_id', 'producto_id'], 'mov_lote_lote_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('inventario_lotes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'seleccionado_por'], 'mov_lote_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('movimiento_inventario_series', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('movimiento_id');
            $table->unsignedBigInteger('movimiento_origen_id')->nullable();
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('serie_id');
            $table->string('sentido', 12);
            $table->timestamps();

            $table->unique(['empresa_id', 'movimiento_id', 'serie_id', 'sentido'], 'mov_serie_mov_serie_sentido_unq');
            $table->index(['empresa_id', 'serie_id', 'created_at'], 'mov_serie_historial_idx');
            $table->foreign(['empresa_id', 'movimiento_id', 'almacen_id', 'producto_id'], 'mov_serie_movimiento_fk')
                ->references(['empresa_id', 'id', 'almacen_id', 'producto_id'])
                ->on('movimientos_inventario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'movimiento_origen_id'], 'mov_serie_origen_fk')
                ->references(['empresa_id', 'id'])->on('movimientos_inventario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'serie_id', 'producto_id'], 'mov_serie_serie_fk')
                ->references(['empresa_id', 'id', 'producto_id'])->on('inventario_series')->restrictOnDelete();
        });

        Schema::create('inventario_lotes_eventos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('lote_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('tipo', 24);
            $table->string('estado_anterior', 20)->nullable();
            $table->string('estado_posterior', 20)->nullable();
            $table->text('motivo');
            $table->timestamps();

            $table->index(['empresa_id', 'lote_id', 'created_at'], 'inv_lote_evento_historial_idx');
            $table->foreign(['empresa_id', 'lote_id'], 'inv_lote_evento_lote_fk')
                ->references(['empresa_id', 'id'])->on('inventario_lotes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'inv_lote_evento_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('inventario_alertas_vencimiento', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedSmallInteger('dias_anticipacion');
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'dias_anticipacion'], 'inv_alerta_empresa_dias_unq');
            $table->foreign('empresa_id', 'inv_alerta_empresa_fk')
                ->references('id')->on('empresas')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_lotes_eventos');
        Schema::dropIfExists('inventario_alertas_vencimiento');
        Schema::dropIfExists('movimiento_inventario_series');
        Schema::dropIfExists('movimiento_inventario_lotes');
        Schema::dropIfExists('inventario_series');
        Schema::dropIfExists('inventario_lotes_saldos');
        Schema::dropIfExists('inventario_lotes');

        Schema::table('movimientos_inventario', function (Blueprint $table): void {
            $table->dropUnique('mov_inv_traza_ref_unq');
            $table->dropUnique('mov_inv_empresa_id_unq');
        });

        Schema::table('productos', function (Blueprint $table): void {
            $table->dropColumn(['controla_lotes', 'controla_vencimientos', 'controla_series']);
        });
    }
};
