<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suscripciones_empresa', function (Blueprint $table): void {
            $table->string('estado', 32)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('suscripciones_empresa')->whereRaw('LENGTH(estado) > 20')->exists()) {
            throw new RuntimeException('No se puede reducir estado: ya existen estados de cancelación que requieren más de 20 caracteres.');
        }

        Schema::table('suscripciones_empresa', function (Blueprint $table): void {
            $table->string('estado', 20)->change();
        });
    }
};
