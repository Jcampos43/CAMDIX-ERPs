<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_cambio_oficiales', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha');
            $table->char('moneda_origen', 3);
            $table->char('moneda_destino', 3);
            $table->decimal('tasa_compra', 20, 10)->unsigned();
            $table->decimal('tasa_venta', 20, 10)->unsigned();
            $table->string('fuente', 40);
            $table->string('url_fuente', 255);
            $table->string('serie_compra', 20);
            $table->string('serie_venta', 20);
            $table->dateTime('fecha_actualizacion');
            $table->timestamps();

            $table->unique(
                ['fecha', 'moneda_origen', 'moneda_destino', 'fuente'],
                'tipos_cambio_oficiales_fecha_moneda_fuente_unq'
            );
            $table->index(['moneda_origen', 'moneda_destino', 'fecha'], 'tipos_cambio_oficiales_moneda_fecha_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_cambio_oficiales');
    }
};
