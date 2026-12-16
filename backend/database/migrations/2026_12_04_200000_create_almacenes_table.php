<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('almacenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('codigo', 30);
            $table->string('nombre', 150);
            $table->string('direccion')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['empresa_id', 'codigo'], 'almacen_empresa_codigo_unico');
            $table->unique(['empresa_id', 'id'], 'almacen_empresa_id_unico');
            $table->index(['empresa_id', 'activo'], 'almacen_empresa_activo_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('almacenes');
    }
};
