<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notas_venta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('pedido_venta_id');
            $table->unsignedBigInteger('serie_documento_id');
            $table->unsignedBigInteger('correlativo');
            $table->string('numero', 40);
            $table->timestamp('emitida_at');
            $table->unsignedBigInteger('usuario_emite_id');
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'nota_venta_empresa_id_unq');
            $table->unique(['empresa_id', 'pedido_venta_id'], 'nota_venta_pedido_unq');
            $table->unique(['empresa_id', 'numero'], 'nota_venta_empresa_numero_unq');
            $table->unique(['empresa_id', 'serie_documento_id', 'correlativo'], 'nota_venta_correlativo_unq');
            $table->index(['empresa_id', 'emitida_at'], 'nota_venta_empresa_fecha_idx');
            $table->foreign('empresa_id', 'nota_venta_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'pedido_venta_id'], 'nota_venta_pedido_fk')
                ->references(['empresa_id', 'id'])->on('pedidos_venta')->restrictOnDelete();
            $table->foreign(['empresa_id', 'serie_documento_id'], 'nota_venta_serie_fk')
                ->references(['empresa_id', 'id'])->on('series_documentos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_emite_id'], 'nota_venta_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notas_venta');
    }
};
