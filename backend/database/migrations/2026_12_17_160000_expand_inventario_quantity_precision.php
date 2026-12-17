<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('existencias_almacen', function (Blueprint $table): void {
            $table->decimal('cantidad', 22, 6)->unsigned()->default(0)->change();
        });

        Schema::table('movimientos_inventario', function (Blueprint $table): void {
            $table->decimal('cantidad', 22, 6)->unsigned()->change();
            $table->decimal('cantidad_anterior', 22, 6)->unsigned()->change();
            $table->decimal('cantidad_posterior', 22, 6)->unsigned()->change();
        });
    }

    public function down(): void
    {
        foreach ([
            ['existencias_almacen', 'cantidad'],
            ['movimientos_inventario', 'cantidad'],
            ['movimientos_inventario', 'cantidad_anterior'],
            ['movimientos_inventario', 'cantidad_posterior'],
        ] as [$tabla, $columna]) {
            if (Schema::hasTable($tabla)
                && DB::table($tabla)->whereRaw("{$columna} <> ROUND({$columna}, 4)")->exists()) {
                throw new RuntimeException('No se puede reducir la precisión de inventario mientras existan cantidades con más de cuatro decimales.');
            }
        }

        Schema::table('movimientos_inventario', function (Blueprint $table): void {
            $table->decimal('cantidad', 20, 4)->unsigned()->change();
            $table->decimal('cantidad_anterior', 20, 4)->unsigned()->change();
            $table->decimal('cantidad_posterior', 20, 4)->unsigned()->change();
        });

        Schema::table('existencias_almacen', function (Blueprint $table): void {
            $table->decimal('cantidad', 20, 4)->unsigned()->default(0)->change();
        });
    }
};
