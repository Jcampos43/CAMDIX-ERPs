<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cotizaciones_venta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('tercero_id');
            $table->unsignedBigInteger('lista_precio_id')->nullable();
            $table->unsignedBigInteger('usuario_solicita_id');
            $table->unsignedBigInteger('usuario_acepta_id')->nullable();
            $table->string('numero', 40);
            $table->date('fecha');
            $table->date('vigente_hasta');
            $table->char('moneda', 3);
            $table->decimal('tipo_cambio', 20, 6)->unsigned()->nullable();
            $table->string('estado', 24)->default('borrador');
            $table->decimal('subtotal', 40, 10)->unsigned()->default(0);
            $table->text('observacion')->nullable();
            $table->timestamp('aceptada_at')->nullable();
            $table->timestamp('rechazada_at')->nullable();
            $table->timestamp('anulada_at')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'numero'], 'cotizacion_venta_empresa_numero_unq');
            $table->unique(['empresa_id', 'id'], 'cotizacion_venta_empresa_id_unq');
            $table->index(['empresa_id', 'estado', 'fecha'], 'cotizacion_venta_empresa_estado_idx');
            $table->foreign('empresa_id', 'cotizacion_venta_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'tercero_id'], 'cotizacion_venta_cliente_fk')
                ->references(['empresa_id', 'id'])->on('terceros')->restrictOnDelete();
            $table->foreign(['empresa_id', 'lista_precio_id'], 'cotizacion_venta_lista_precio_fk')
                ->references(['empresa_id', 'id'])->on('listas_precios')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_solicita_id'], 'cotizacion_venta_solicitante_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_acepta_id'], 'cotizacion_venta_aceptante_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('cotizacion_venta_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('cotizacion_venta_id');
            $table->unsignedBigInteger('producto_id');
            $table->string('codigo_producto', 50);
            $table->string('nombre_producto', 200);
            $table->string('simbolo_unidad', 20);
            $table->decimal('cantidad', 20, 4)->unsigned();
            $table->decimal('precio_unitario', 24, 10)->unsigned();
            $table->decimal('subtotal', 40, 10)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'cotizacion_venta_detalle_empresa_id_unq');
            $table->unique(['empresa_id', 'cotizacion_venta_id', 'producto_id'], 'cotizacion_venta_detalle_producto_unq');
            $table->foreign(['empresa_id', 'cotizacion_venta_id'], 'cotizacion_venta_detalle_cotizacion_fk')
                ->references(['empresa_id', 'id'])->on('cotizaciones_venta')->cascadeOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'cotizacion_venta_detalle_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
        });

        Schema::table('pedidos_venta', function (Blueprint $table): void {
            $table->unsignedBigInteger('cotizacion_venta_id')->nullable()->after('empresa_id');
            $table->unique(['empresa_id', 'cotizacion_venta_id'], 'pedido_venta_cotizacion_unq');
            $table->foreign(['empresa_id', 'cotizacion_venta_id'], 'pedido_venta_cotizacion_fk')
                ->references(['empresa_id', 'id'])->on('cotizaciones_venta')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pedidos_venta', function (Blueprint $table): void {
            $table->dropForeign('pedido_venta_cotizacion_fk');
            $table->dropUnique('pedido_venta_cotizacion_unq');
            $table->dropColumn('cotizacion_venta_id');
        });

        Schema::dropIfExists('cotizacion_venta_detalles');
        Schema::dropIfExists('cotizaciones_venta');
    }
};
