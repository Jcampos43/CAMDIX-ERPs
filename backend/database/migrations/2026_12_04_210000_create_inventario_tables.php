<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operaciones_inventario', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('tipo', 30);
            $table->string('referencia', 100)->nullable();
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'operacion_inventario_empresa_id_unq');
            $table->index(['empresa_id', 'tipo', 'created_at'], 'operacion_inventario_empresa_tipo_idx');
            $table->index(['empresa_id', 'usuario_id'], 'operacion_inventario_empresa_usuario_idx');
            $table->foreign(['empresa_id', 'usuario_id'], 'operacion_inventario_empresa_usuario_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
        });

        Schema::create('existencias_almacen', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->decimal('cantidad', 20, 4)->unsigned()->default(0);
            $table->decimal('costo_promedio', 24, 10)->unsigned()->default(0);
            $table->timestamps();

            $table->unique(['empresa_id', 'almacen_id', 'producto_id'], 'existencia_empresa_almacen_producto_unq');
            $table->index(['empresa_id', 'producto_id'], 'existencia_empresa_producto_idx');
            $table->foreign(['empresa_id', 'almacen_id'], 'existencia_almacen_empresa_fk')
                ->references(['empresa_id', 'id'])
                ->on('almacenes')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'existencia_producto_empresa_fk')
                ->references(['empresa_id', 'id'])
                ->on('productos')
                ->restrictOnDelete();
        });

        Schema::create('movimientos_inventario', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('operacion_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->string('tipo', 32);
            $table->decimal('cantidad', 20, 4)->unsigned();
            $table->decimal('costo_unitario', 24, 10)->unsigned();
            $table->decimal('costo_total', 40, 10)->unsigned();
            $table->decimal('cantidad_anterior', 20, 4)->unsigned();
            $table->decimal('cantidad_posterior', 20, 4)->unsigned();
            $table->decimal('costo_promedio_anterior', 24, 10)->unsigned();
            $table->decimal('costo_promedio_posterior', 24, 10)->unsigned();
            $table->timestamps();

            $table->index(['empresa_id', 'almacen_id', 'producto_id', 'id'], 'movimiento_inventario_kardex_idx');
            $table->index(['empresa_id', 'operacion_id'], 'movimiento_inventario_operacion_idx');
            $table->index(['empresa_id', 'producto_id'], 'movimiento_inventario_empresa_producto_idx');
            $table->foreign(['empresa_id', 'operacion_id'], 'movimiento_inventario_operacion_fk')
                ->references(['empresa_id', 'id'])
                ->on('operaciones_inventario')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'movimiento_inventario_almacen_fk')
                ->references(['empresa_id', 'id'])
                ->on('almacenes')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'movimiento_inventario_producto_fk')
                ->references(['empresa_id', 'id'])
                ->on('productos')
                ->restrictOnDelete();
        });

        Schema::create('ajustes_inventario', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('solicitado_por');
            $table->unsignedBigInteger('aprobado_por')->nullable();
            $table->unsignedBigInteger('rechazado_por')->nullable();
            $table->decimal('cantidad_sistema', 20, 4)->unsigned();
            $table->decimal('cantidad_contada', 20, 4)->unsigned();
            $table->decimal('costo_unitario', 24, 10)->unsigned()->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->text('observacion')->nullable();
            $table->text('motivo_rechazo')->nullable();
            $table->timestamp('aprobado_at')->nullable();
            $table->timestamp('rechazado_at')->nullable();
            $table->timestamps();

            $table->index(['empresa_id', 'estado', 'created_at'], 'ajuste_inventario_empresa_estado_idx');
            $table->index(['empresa_id', 'almacen_id', 'producto_id', 'estado'], 'ajuste_inventario_producto_estado_idx');
            $table->index(['empresa_id', 'solicitado_por'], 'ajuste_inventario_solicitante_idx');
            $table->index(['empresa_id', 'aprobado_por'], 'ajuste_inventario_aprobador_idx');
            $table->index(['empresa_id', 'rechazado_por'], 'ajuste_inventario_rechazador_idx');
            $table->foreign(['empresa_id', 'almacen_id'], 'ajuste_inventario_almacen_fk')
                ->references(['empresa_id', 'id'])
                ->on('almacenes')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'ajuste_inventario_producto_fk')
                ->references(['empresa_id', 'id'])
                ->on('productos')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'solicitado_por'], 'ajuste_inventario_solicitante_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'aprobado_por'], 'ajuste_inventario_aprobador_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
            $table->foreign(['empresa_id', 'rechazado_por'], 'ajuste_inventario_rechazador_fk')
                ->references(['empresa_id', 'user_id'])
                ->on('empresa_usuario')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ajustes_inventario');
        Schema::dropIfExists('movimientos_inventario');
        Schema::dropIfExists('existencias_almacen');
        Schema::dropIfExists('operaciones_inventario');
    }
};
