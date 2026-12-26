<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operaciones_inventario', function (Blueprint $table): void {
            $table->dateTime('fecha_efectiva')->nullable()->after('referencia');
            $table->index(['empresa_id', 'fecha_efectiva', 'id'], 'operacion_inv_empresa_fecha_idx');
        });

        DB::table('operaciones_inventario')
            ->whereNull('fecha_efectiva')
            ->update(['fecha_efectiva' => DB::raw('created_at')]);

        Schema::create('recalculos_inventario', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('usuario_id');
            $table->unsignedBigInteger('operacion_inventario_id');
            $table->unsignedBigInteger('version');
            $table->char('clave_idempotencia', 36);
            $table->char('hash_solicitud', 64);
            $table->char('hash_proyeccion', 64);
            $table->dateTime('fecha_efectiva_anterior')->nullable();
            $table->dateTime('fecha_efectiva_nueva');
            $table->string('motivo', 500);
            $table->string('estado', 24)->default('aplicado');
            $table->json('documentos_afectados')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'recalculo_inv_empresa_id_unq');
            $table->unique(['empresa_id', 'version'], 'recalculo_inv_empresa_version_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'recalculo_inv_empresa_idem_unq');
            $table->index(['empresa_id', 'operacion_inventario_id', 'created_at'], 'recalculo_inv_operacion_idx');
            $table->foreign(['empresa_id', 'usuario_id'], 'recalculo_inv_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'operacion_inventario_id'], 'recalculo_inv_operacion_fk')
                ->references(['empresa_id', 'id'])->on('operaciones_inventario')->restrictOnDelete();
        });

        Schema::create('recalculo_inventario_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('recalculo_id');
            $table->unsignedBigInteger('movimiento_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->dateTime('fecha_efectiva');
            $table->string('sentido', 8);
            $table->decimal('cantidad', 22, 6)->unsigned();
            $table->decimal('cantidad_anterior', 22, 6)->unsigned();
            $table->decimal('cantidad_posterior', 22, 6)->unsigned();
            $table->decimal('costo_unitario', 24, 10)->unsigned();
            $table->decimal('costo_total', 40, 10)->unsigned();
            $table->decimal('costo_promedio_anterior', 24, 10)->unsigned();
            $table->decimal('costo_promedio_posterior', 24, 10)->unsigned();
            $table->decimal('diferencia_valorizada', 40, 10);
            $table->timestamps();

            $table->unique(['empresa_id', 'recalculo_id', 'movimiento_id'], 'recalculo_inv_det_mov_unq');
            $table->index(['empresa_id', 'almacen_id', 'producto_id', 'fecha_efectiva', 'movimiento_id'], 'recalculo_inv_det_kardex_idx');
            $table->foreign(['empresa_id', 'recalculo_id'], 'recalculo_inv_det_recalculo_fk')
                ->references(['empresa_id', 'id'])->on('recalculos_inventario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'movimiento_id'], 'recalculo_inv_det_movimiento_fk')
                ->references(['empresa_id', 'id'])->on('movimientos_inventario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'recalculo_inv_det_almacen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'recalculo_inv_det_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
        });

        Schema::create('proyecciones_inventario_actuales', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('recalculo_id');
            $table->unsignedBigInteger('version');
            $table->decimal('cantidad', 22, 6)->unsigned();
            $table->decimal('costo_promedio', 24, 10)->unsigned();
            $table->decimal('valor_total', 40, 10)->unsigned();
            $table->dateTime('updated_at');

            $table->unique(['empresa_id', 'almacen_id', 'producto_id'], 'proyeccion_inv_actual_stream_unq');
            $table->index(['empresa_id', 'recalculo_id'], 'proyeccion_inv_actual_recalculo_idx');
            $table->foreign(['empresa_id', 'almacen_id'], 'proyeccion_inv_actual_almacen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'proyeccion_inv_actual_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'recalculo_id'], 'proyeccion_inv_actual_recalculo_fk')
                ->references(['empresa_id', 'id'])->on('recalculos_inventario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('recalculos_inventario') && DB::table('recalculos_inventario')->exists()) {
            throw new RuntimeException('No se puede revertir el historial de recalculos de inventario.');
        }

        Schema::dropIfExists('proyecciones_inventario_actuales');
        Schema::dropIfExists('recalculo_inventario_detalles');
        Schema::dropIfExists('recalculos_inventario');

        if (Schema::hasColumn('operaciones_inventario', 'fecha_efectiva')) {
            Schema::table('operaciones_inventario', function (Blueprint $table): void {
                $table->dropIndex('operacion_inv_empresa_fecha_idx');
                $table->dropColumn('fecha_efectiva');
            });
        }
    }
};
