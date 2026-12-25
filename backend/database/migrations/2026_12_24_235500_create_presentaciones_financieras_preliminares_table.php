<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presentaciones_financieras_preliminares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedInteger('version');
            $table->json('configuracion');
            $table->char('hash_configuracion', 64);
            $table->string('clave_idempotencia', 100);
            $table->char('hash_solicitud', 64);
            $table->unsignedBigInteger('usuario_crea_id');
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'presentaciones_financieras_empresa_id_unq');
            $table->unique(['empresa_id', 'version'], 'presentaciones_financieras_version_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'presentaciones_financieras_idem_unq');
            $table->index(['empresa_id', 'created_at'], 'presentaciones_financieras_empresa_fecha_idx');
            $table->foreign('empresa_id', 'presentaciones_financieras_empresa_fk')->references('id')->on('empresas')->cascadeOnDelete();
            $table->foreign('usuario_crea_id', 'presentaciones_financieras_usuario_fk')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('presentaciones_financieras_preliminares') && DB::table('presentaciones_financieras_preliminares')->exists()) {
            throw new RuntimeException('No se puede retirar una presentación preliminar que ya tenga versiones guardadas.');
        }

        Schema::dropIfExists('presentaciones_financieras_preliminares');
    }
};
