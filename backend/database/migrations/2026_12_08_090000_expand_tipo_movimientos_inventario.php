<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos_inventario', function (Blueprint $table): void {
            $table->string('tipo', 50)->change();
        });
    }

    public function down(): void
    {
        $longitudMaxima = (int) (DB::table('movimientos_inventario')
            ->selectRaw('MAX(LENGTH(tipo)) as longitud_maxima')
            ->value('longitud_maxima') ?? 0);

        if ($longitudMaxima > 32) {
            throw new RuntimeException(
                'No se puede reducir movimientos_inventario.tipo a 32 caracteres: el historial ya contiene tipos más largos.'
            );
        }

        Schema::table('movimientos_inventario', function (Blueprint $table): void {
            $table->string('tipo', 32)->change();
        });
    }
};
