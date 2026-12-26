<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documentos_seguimientos_importacion', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('seguimiento_importacion_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('tipo_documento', 50);
            $table->string('nombre_original', 200);
            $table->string('tipo_mime', 100);
            $table->unsignedBigInteger('tamano_bytes');
            $table->char('sha256', 64);
            $table->string('ruta_privada', 500);
            $table->timestamps();

            $table->unique(['empresa_id', 'seguimiento_importacion_id', 'sha256'], 'doc_seg_imp_empresa_hash_unq');
            $table->index(['empresa_id', 'seguimiento_importacion_id', 'id'], 'doc_seg_imp_empresa_seg_idx');
            $table->foreign('empresa_id', 'doc_seg_imp_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'seguimiento_importacion_id'], 'doc_seg_imp_seguimiento_fk')
                ->references(['empresa_id', 'id'])->on('seguimientos_importacion')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'doc_seg_imp_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('documentos_seguimientos_importacion')
            && DB::table('documentos_seguimientos_importacion')->exists()) {
            throw new RuntimeException('No se pueden eliminar documentos de importación mediante rollback; archiva el contenido y solicita un procedimiento explícito.');
        }

        Schema::dropIfExists('documentos_seguimientos_importacion');
    }
};
