<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reglas_integracion_contable_preliminares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->string('codigo', 60);
            $table->string('nombre', 160);
            $table->string('descripcion', 500)->nullable();
            $table->string('modulo_origen', 40);
            $table->string('evento_origen', 100);
            $table->unsignedBigInteger('cuenta_debe_id');
            $table->unsignedBigInteger('cuenta_haber_id');
            $table->string('estado_revision', 50)->default('pendiente_validacion_profesional');
            $table->unsignedBigInteger('usuario_crea_id');
            $table->unsignedBigInteger('usuario_actualiza_id')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'reglas_integracion_empresa_id_unq');
            $table->unique(['empresa_id', 'codigo'], 'reglas_integracion_empresa_codigo_unq');
            $table->index(['empresa_id', 'modulo_origen', 'evento_origen'], 'reglas_integracion_empresa_evento_idx');
            $table->index(['empresa_id', 'cuenta_debe_id'], 'reglas_integracion_debe_idx');
            $table->index(['empresa_id', 'cuenta_haber_id'], 'reglas_integracion_haber_idx');
            $table->foreign('empresa_id', 'reglas_integracion_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_debe_id'], 'reglas_integracion_debe_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_contables')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_haber_id'], 'reglas_integracion_haber_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_contables')->restrictOnDelete();
            $table->foreign('usuario_crea_id', 'reglas_integracion_creador_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('usuario_actualiza_id', 'reglas_integracion_actualizador_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('reglas_integracion_contable_preliminares')
            && DB::table('reglas_integracion_contable_preliminares')->exists()) {
            throw new RuntimeException('No se pueden retirar reglas de integracion preliminares que ya contienen historial.');
        }

        Schema::dropIfExists('reglas_integracion_contable_preliminares');
    }
};
