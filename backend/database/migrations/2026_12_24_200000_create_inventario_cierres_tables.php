<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cierres_inventario', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->date('periodo_inicio');
            $table->date('periodo_fin');
            $table->unsignedInteger('version')->default(1);
            $table->string('estado', 16)->default('cerrado');
            $table->timestamp('cerrado_at');
            $table->char('snapshot_sha256', 64);
            $table->timestamps();

            $table->unique(
                ['empresa_id', 'periodo_inicio', 'periodo_fin', 'version'],
                'cierre_inventario_empresa_periodo_version_unq'
            );
            $table->unique(['empresa_id', 'id'], 'cierre_inventario_empresa_id_unq');
            $table->index(['empresa_id', 'periodo_fin', 'estado'], 'cierre_inventario_empresa_fin_estado_idx');
            $table->foreign('empresa_id', 'cierre_inventario_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
        });

        Schema::create('cierres_inventario_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('cierre_id');
            $table->unsignedInteger('version');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('producto_id');
            $table->string('almacen_codigo', 30);
            $table->string('almacen_nombre', 150);
            $table->string('producto_codigo', 50);
            $table->string('producto_nombre', 200);
            $table->decimal('cantidad', 20, 4)->unsigned();
            $table->decimal('costo_promedio', 24, 10)->unsigned();
            $table->decimal('costo_total', 40, 10)->unsigned();
            $table->timestamps();

            $table->unique(
                ['empresa_id', 'cierre_id', 'version', 'almacen_id', 'producto_id'],
                'cierre_inventario_detalle_producto_unq'
            );
            $table->index(['empresa_id', 'cierre_id', 'version'], 'cierre_inventario_detalle_version_idx');
            $table->foreign(['empresa_id', 'cierre_id'], 'cierre_inventario_detalle_cierre_fk')
                ->references(['empresa_id', 'id'])->on('cierres_inventario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'cierre_inventario_detalle_almacen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'cierre_inventario_detalle_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
        });

        Schema::create('cierres_inventario_eventos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('cierre_id');
            $table->unsignedInteger('version');
            $table->unsignedBigInteger('usuario_id');
            $table->string('evento', 16);
            $table->text('motivo')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['empresa_id', 'cierre_id', 'id'], 'cierre_inventario_eventos_historial_idx');
            $table->foreign(['empresa_id', 'cierre_id'], 'cierre_inventario_evento_cierre_fk')
                ->references(['empresa_id', 'id'])->on('cierres_inventario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'cierre_inventario_evento_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cierres_inventario_eventos');
        Schema::dropIfExists('cierres_inventario_detalles');
        Schema::dropIfExists('cierres_inventario');
    }
};
