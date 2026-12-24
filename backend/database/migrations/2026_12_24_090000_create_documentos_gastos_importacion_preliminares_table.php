<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documentos_gastos_importacion_preliminares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('gasto_importacion_preliminar_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('nombre_original', 200);
            $table->string('tipo_mime', 100);
            $table->unsignedBigInteger('tamano_bytes');
            $table->char('sha256', 64);
            $table->string('ruta_privada', 500);
            $table->timestamps();

            $table->unique(['empresa_id', 'gasto_importacion_preliminar_id', 'sha256'], 'doc_gasto_imp_empresa_hash_unq');
            $table->index(['empresa_id', 'gasto_importacion_preliminar_id', 'id'], 'doc_gasto_imp_empresa_gasto_idx');
            $table->foreign('empresa_id', 'doc_gasto_imp_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'gasto_importacion_preliminar_id'], 'doc_gasto_imp_gasto_fk')
                ->references(['empresa_id', 'id'])->on('gastos_importacion_preliminares')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'doc_gasto_imp_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documentos_gastos_importacion_preliminares');
    }
};
