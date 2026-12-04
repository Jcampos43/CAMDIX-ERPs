<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresa_configuraciones', function (Blueprint $table) {
            $table->id();

            $table->foreignId('empresa_id')
                ->constrained('empresas')
                ->cascadeOnDelete();

            $table->string('clave', 100);
            $table->longText('valor')->nullable();
            $table->string('tipo', 30)->default('texto');

            $table->timestamps();

            $table->unique(
                ['empresa_id', 'clave'],
                'empresa_configuracion_clave_unica'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empresa_configuraciones');
    }
};
