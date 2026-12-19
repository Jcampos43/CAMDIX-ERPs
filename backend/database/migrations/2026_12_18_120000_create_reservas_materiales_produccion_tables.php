<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('orden_produccion_componentes', 'orden_prod_comp_reserva_fk_unq', 'unique')) {
            Schema::table('orden_produccion_componentes', function (Blueprint $table): void {
                $table->unique(
                    ['empresa_id', 'orden_produccion_id', 'id', 'producto_id'],
                    'orden_prod_comp_reserva_fk_unq',
                );
            });
        }

        Schema::create('reservas_materiales_produccion', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('componente_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('usuario_id');
            $table->decimal('cantidad_reservada', 22, 6)->unsigned();
            $table->decimal('cantidad_liberada', 22, 6)->unsigned()->default(0);
            $table->string('estado', 20)->default('activa');
            $table->string('clave_idempotencia', 100);
            $table->char('hash_solicitud', 64);
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'res_mat_prod_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'res_mat_prod_idem_unq');
            $table->index(['empresa_id', 'orden_produccion_id', 'componente_id', 'estado'], 'res_mat_prod_orden_componente_idx');
            $table->index(['empresa_id', 'almacen_id', 'producto_id', 'estado'], 'res_mat_prod_stock_idx');
            $table->foreign(
                ['empresa_id', 'orden_produccion_id', 'componente_id', 'producto_id'],
                'res_mat_prod_componente_orden_producto_fk',
            )
                ->references(['empresa_id', 'orden_produccion_id', 'id', 'producto_id'])
                ->on('orden_produccion_componentes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'res_mat_prod_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'res_mat_prod_almacen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'res_mat_prod_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('reservas_materiales_produccion_eventos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('reserva_material_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('tipo', 20);
            $table->decimal('cantidad', 22, 6)->unsigned();
            $table->string('clave_idempotencia', 100);
            $table->char('hash_solicitud', 64);
            $table->text('motivo')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['empresa_id', 'clave_idempotencia'], 'res_mat_prod_evt_idem_unq');
            $table->index(['empresa_id', 'reserva_material_id', 'created_at'], 'res_mat_prod_evt_historial_idx');
            $table->foreign(['empresa_id', 'reserva_material_id'], 'res_mat_prod_evt_reserva_fk')
                ->references(['empresa_id', 'id'])->on('reservas_materiales_produccion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'res_mat_prod_evt_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['reservas_materiales_produccion_eventos', 'reservas_materiales_produccion'] as $tabla) {
            if (Schema::hasTable($tabla) && DB::table($tabla)->exists()) {
                throw new RuntimeException('No se pueden retirar reservas de materiales que forman parte del historial de produccion.');
            }
        }

        Schema::dropIfExists('reservas_materiales_produccion_eventos');
        Schema::dropIfExists('reservas_materiales_produccion');

        if (Schema::hasTable('orden_produccion_componentes')
            && Schema::hasIndex('orden_produccion_componentes', 'orden_prod_comp_reserva_fk_unq', 'unique')) {
            Schema::table('orden_produccion_componentes', function (Blueprint $table): void {
                $table->dropUnique('orden_prod_comp_reserva_fk_unq');
            });
        }
    }
};
