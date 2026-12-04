<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresas', function (Blueprint $table) {
            $table->id();

            $table->string('razon_social', 200);
            $table->string('nombre_comercial', 200)->nullable();

            $table->string('tipo_documento', 2)->default('06');
            $table->string('numero_documento', 20)->unique();

            $table->string('correo')->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('direccion')->nullable();

            $table->string('codigo_pais', 2)->default('PE');
            $table->string('codigo_moneda', 3)->default('PEN');
            $table->string('zona_horaria', 60)->default('America/Lima');

            $table->boolean('activo')->default(true);

            $table->timestamps();
            $table->softDeletes();

            $table->index('razon_social');
            $table->index('activo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empresas');
    }
};
