<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventario_reservas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('pedido_venta_id');
            $table->unsignedBigInteger('pedido_venta_detalle_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('usuario_id');
            $table->decimal('cantidad_reservada', 22, 6)->unsigned();
            $table->decimal('cantidad_consumida', 22, 6)->unsigned()->default(0);
            $table->decimal('cantidad_liberada', 22, 6)->unsigned()->default(0);
            $table->string('estado', 20)->default('activa');
            $table->string('clave_idempotencia', 100);
            $table->char('hash_solicitud', 64);
            $table->timestamps();

            $table->unique(['empresa_id', 'clave_idempotencia'], 'inv_reserva_empresa_idem_unq');
            $table->unique(['empresa_id', 'id'], 'inv_reserva_empresa_id_unq');
            $table->index(['empresa_id', 'pedido_venta_id', 'id'], 'inv_reserva_pedido_idx');
            $table->index(['empresa_id', 'almacen_id', 'producto_id', 'estado'], 'inv_reserva_disponible_idx');
            $table->index(['empresa_id', 'pedido_venta_detalle_id', 'estado'], 'inv_reserva_detalle_estado_idx');
            $table->index(['empresa_id', 'usuario_id'], 'inv_reserva_usuario_idx');
            $table->foreign('empresa_id', 'inv_reserva_empresa_fk')->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'pedido_venta_id'], 'inv_reserva_pedido_fk')
                ->references(['empresa_id', 'id'])->on('pedidos_venta')->restrictOnDelete();
            $table->foreign(['empresa_id', 'pedido_venta_detalle_id'], 'inv_reserva_detalle_fk')
                ->references(['empresa_id', 'id'])->on('pedido_venta_detalles')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'inv_reserva_almacen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'inv_reserva_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'inv_reserva_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('inventario_reserva_eventos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('reserva_id');
            $table->unsignedBigInteger('operacion_inventario_id')->nullable();
            $table->unsignedBigInteger('usuario_id');
            $table->string('tipo', 20);
            $table->decimal('cantidad', 22, 6)->unsigned();
            $table->string('clave_idempotencia', 120);
            $table->char('hash_solicitud', 64);
            $table->text('motivo')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['empresa_id', 'clave_idempotencia'], 'inv_reserva_evento_idem_unq');
            $table->index(['empresa_id', 'reserva_id', 'created_at'], 'inv_reserva_evento_historial_idx');
            $table->index(['empresa_id', 'operacion_inventario_id'], 'inv_reserva_evento_operacion_idx');
            $table->index(['empresa_id', 'usuario_id'], 'inv_reserva_evento_usuario_idx');
            $table->foreign('empresa_id', 'inv_reserva_evento_empresa_fk')->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'reserva_id'], 'inv_reserva_evento_reserva_fk')
                ->references(['empresa_id', 'id'])->on('inventario_reservas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'operacion_inventario_id'], 'inv_reserva_evento_operacion_fk')
                ->references(['empresa_id', 'id'])->on('operaciones_inventario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'inv_reserva_evento_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_reserva_eventos');
        Schema::dropIfExists('inventario_reservas');
    }
};
