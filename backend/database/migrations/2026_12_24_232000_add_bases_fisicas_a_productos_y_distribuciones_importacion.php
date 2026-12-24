<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table): void {
            $table->decimal('peso_unitario_kg', 22, 6)->unsigned()->nullable()->after('precio_compra_referencial');
            $table->decimal('volumen_unitario_m3', 22, 6)->unsigned()->nullable()->after('peso_unitario_kg');
        });

        Schema::table('gasto_importacion_distribuciones_preliminares', function (Blueprint $table): void {
            $table->decimal('base_peso_kg', 44, 12)->unsigned()->nullable()->after('base_valor_referencial');
            $table->decimal('base_volumen_m3', 44, 12)->unsigned()->nullable()->after('base_peso_kg');
        });
    }

    public function down(): void
    {
        Schema::table('gasto_importacion_distribuciones_preliminares', function (Blueprint $table): void {
            $table->dropColumn(['base_volumen_m3', 'base_peso_kg']);
        });

        Schema::table('productos', function (Blueprint $table): void {
            $table->dropColumn(['volumen_unitario_m3', 'peso_unitario_kg']);
        });
    }
};
