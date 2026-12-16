<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terceros', function (Blueprint $table) {
            $table->id();

            $table->foreignId('empresa_id')
                ->constrained('empresas')
                ->cascadeOnDelete();

            $table->string('tipo_documento', 2)->nullable();
            $table->string('numero_documento', 20)->nullable();
            $table->string('razon_social', 200);
            $table->string('nombre_comercial', 200)->nullable();
            $table->string('correo')->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('direccion')->nullable();
            $table->boolean('es_cliente')->default(false);
            $table->boolean('es_proveedor')->default(false);
            $table->boolean('activo')->default(true);

            $table->timestamps();
            $table->softDeletes();

            $table->unique(
                ['empresa_id', 'tipo_documento', 'numero_documento'],
                'tercero_empresa_documento_unico'
            );
            $table->index(['empresa_id', 'activo'], 'tercero_empresa_activo_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terceros');
    }
};
