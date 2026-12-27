<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simulaciones_documentos_electronicos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('documento_financiero_venta_id');
            $table->unsignedBigInteger('usuario_id');
            $table->unsignedInteger('version');
            $table->char('clave_idempotencia_hash', 64);
            $table->char('hash_entrada', 64);
            $table->char('hash_firma_prueba', 64);
            $table->char('huella_certificado_prueba', 64);
            $table->string('estado', 40);
            $table->string('referencia_simulada', 40)->nullable();
            $table->unsignedSmallInteger('cantidad_intentos')->default(0);
            $table->boolean('es_simulacion')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'sim_cpe_empresa_id_unq');
            $table->unique(['empresa_id', 'documento_financiero_venta_id', 'version'], 'sim_cpe_documento_version_unq');
            $table->unique(['empresa_id', 'documento_financiero_venta_id', 'clave_idempotencia_hash'], 'sim_cpe_idempotencia_unq');
            $table->index(['empresa_id', 'documento_financiero_venta_id', 'created_at'], 'sim_cpe_documento_fecha_idx');
            $table->foreign('empresa_id', 'sim_cpe_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'documento_financiero_venta_id'], 'sim_cpe_documento_fk')
                ->references(['empresa_id', 'id'])->on('documentos_financieros_venta')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'sim_cpe_membresia_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('intentos_simulacion_documentos_electronicos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('simulacion_documento_electronico_id');
            $table->unsignedBigInteger('usuario_id');
            $table->unsignedSmallInteger('numero_intento');
            $table->char('clave_reintento_hash', 64);
            $table->string('estado', 40);
            $table->string('referencia_simulada', 40);
            $table->string('codigo_simulado', 40);
            $table->string('mensaje_simulado', 180);
            $table->char('hash_respuesta_sintetica', 64);
            $table->boolean('es_simulacion')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'simulacion_documento_electronico_id', 'numero_intento'], 'int_sim_cpe_numero_unq');
            $table->unique(['empresa_id', 'simulacion_documento_electronico_id', 'clave_reintento_hash'], 'int_sim_cpe_idempotencia_unq');
            $table->index(['empresa_id', 'simulacion_documento_electronico_id', 'created_at'], 'int_sim_cpe_fecha_idx');
            $table->foreign(['empresa_id', 'simulacion_documento_electronico_id'], 'int_sim_cpe_simulacion_fk')
                ->references(['empresa_id', 'id'])->on('simulaciones_documentos_electronicos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'int_sim_cpe_membresia_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intentos_simulacion_documentos_electronicos');
        Schema::dropIfExists('simulaciones_documentos_electronicos');
    }
};
