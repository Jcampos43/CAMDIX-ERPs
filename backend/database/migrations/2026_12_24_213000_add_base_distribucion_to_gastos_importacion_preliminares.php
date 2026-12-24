<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gastos_importacion_preliminares', function (Blueprint $table): void {
            $table->string('base_distribucion', 16)->default('cantidad');
            $table->char('base_valor_moneda', 3)->nullable();
        });

        Schema::table('gasto_importacion_distribuciones_preliminares', function (Blueprint $table): void {
            $table->decimal('base_valor_referencial', 40, 10)->unsigned()->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gasto_importacion_distribuciones_preliminares', function (Blueprint $table): void {
            $table->dropColumn('base_valor_referencial');
        });

        Schema::table('gastos_importacion_preliminares', function (Blueprint $table): void {
            $table->dropColumn(['base_distribucion', 'base_valor_moneda']);
        });
    }
};
