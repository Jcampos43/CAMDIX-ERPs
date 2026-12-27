<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sucursales', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'id'], 'sucursal_empresa_id_unico');
        });

        Schema::table('almacenes', function (Blueprint $table): void {
            $table->unsignedBigInteger('sucursal_id')->nullable()->after('empresa_id');
            $table->index(['empresa_id', 'sucursal_id'], 'almacen_empresa_sucursal_idx');
            $table->foreign(['empresa_id', 'sucursal_id'], 'almacen_empresa_sucursal_fk')
                ->references(['empresa_id', 'id'])
                ->on('sucursales')
                ->restrictOnDelete();
        });

        Schema::table('despachos_venta', function (Blueprint $table): void {
            $table->unsignedBigInteger('sucursal_id')->nullable()->after('almacen_id');
            $table->index(['empresa_id', 'sucursal_id', 'fecha'], 'despacho_empresa_sucursal_fecha_idx');
            $table->foreign(['empresa_id', 'sucursal_id'], 'despacho_empresa_sucursal_fk')
                ->references(['empresa_id', 'id'])
                ->on('sucursales')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('despachos_venta', function (Blueprint $table): void {
            $table->dropForeign('despacho_empresa_sucursal_fk');
            $table->dropIndex('despacho_empresa_sucursal_fecha_idx');
            $table->dropColumn('sucursal_id');
        });

        Schema::table('almacenes', function (Blueprint $table): void {
            $table->dropForeign('almacen_empresa_sucursal_fk');
            $table->dropIndex('almacen_empresa_sucursal_idx');
            $table->dropColumn('sucursal_id');
        });

        Schema::table('sucursales', function (Blueprint $table): void {
            $table->dropUnique('sucursal_empresa_id_unico');
        });
    }
};
