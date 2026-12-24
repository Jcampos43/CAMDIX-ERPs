<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('politicas_depreciacion_activos', function (Blueprint $table): void {
            $table->decimal('tasa_periodica_porcentaje', 5, 2)->unsigned()->nullable()
                ->after('vida_util_meses');
        });
    }

    public function down(): void
    {
        Schema::table('politicas_depreciacion_activos', function (Blueprint $table): void {
            $table->dropColumn('tasa_periodica_porcentaje');
        });
    }
};
