<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos_venta', function (Blueprint $table): void {
            $table->unsignedBigInteger('lista_precio_id')->nullable()->after('empresa_id');
            $table->decimal('tipo_cambio', 20, 6)->unsigned()->nullable()->after('moneda');
            $table->index(['empresa_id', 'lista_precio_id'], 'pedido_venta_lista_precio_idx');
            $table->foreign(['empresa_id', 'lista_precio_id'], 'pedido_venta_lista_precio_fk')
                ->references(['empresa_id', 'id'])->on('listas_precios')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pedidos_venta', function (Blueprint $table): void {
            $table->dropForeign('pedido_venta_lista_precio_fk');
            $table->dropIndex('pedido_venta_lista_precio_idx');
            $table->dropColumn(['lista_precio_id', 'tipo_cambio']);
        });
    }
};
