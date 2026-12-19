<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservas_materiales_produccion', function (Blueprint $table): void {
            $table->decimal('cantidad_mermada', 22, 6)->unsigned()->default(0)->after('cantidad_consumida');
        });

        Schema::create('mermas_materiales_produccion', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('orden_produccion_id');
            $table->unsignedBigInteger('componente_id');
            $table->unsignedBigInteger('reserva_material_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('almacen_id');
            $table->unsignedBigInteger('usuario_id');
            $table->unsignedBigInteger('movimiento_id');
            $table->decimal('cantidad', 22, 6)->unsigned();
            $table->decimal('costo_unitario_snapshot', 24, 10)->unsigned();
            $table->decimal('costo_total_snapshot', 40, 10)->unsigned();
            $table->text('motivo');
            $table->string('clave_idempotencia', 90);
            $table->char('hash_solicitud', 64);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['empresa_id', 'id'], 'merma_prod_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'merma_prod_idem_unq');
            $table->index(['empresa_id', 'orden_produccion_id', 'created_at'], 'merma_prod_orden_idx');
            $table->index(['empresa_id', 'reserva_material_id', 'created_at'], 'merma_prod_reserva_idx');
            $table->foreign(['empresa_id', 'orden_produccion_id'], 'merma_prod_orden_fk')
                ->references(['empresa_id', 'id'])->on('ordenes_produccion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'orden_produccion_id', 'componente_id', 'producto_id'], 'merma_prod_componente_fk')
                ->references(['empresa_id', 'orden_produccion_id', 'id', 'producto_id'])
                ->on('orden_produccion_componentes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'reserva_material_id'], 'merma_prod_reserva_fk')
                ->references(['empresa_id', 'id'])->on('reservas_materiales_produccion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'producto_id'], 'merma_prod_producto_fk')
                ->references(['empresa_id', 'id'])->on('productos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'merma_prod_almacen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'merma_prod_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'movimiento_id'], 'merma_prod_movimiento_fk')
                ->references(['empresa_id', 'id'])->on('movimientos_inventario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('mermas_materiales_produccion') && DB::table('mermas_materiales_produccion')->exists()) {
            throw new RuntimeException('No se puede retirar el historial de mermas de produccion.');
        }

        if (Schema::hasTable('reservas_materiales_produccion')
            && DB::table('reservas_materiales_produccion')->where('cantidad_mermada', '>', 0)->exists()) {
            throw new RuntimeException('No se puede retirar la merma ya registrada en reservas de produccion.');
        }

        Schema::dropIfExists('mermas_materiales_produccion');
        Schema::table('reservas_materiales_produccion', function (Blueprint $table): void {
            $table->dropColumn('cantidad_mermada');
        });
    }
};
