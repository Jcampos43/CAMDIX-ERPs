<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suscripciones_empresa', function (Blueprint $table): void {
            $table->string('cancelacion_modo', 20)->nullable()->after('fecha_fin');
            $table->dateTime('cancelacion_solicitada_en')->nullable()->after('cancelacion_modo');
            $table->dateTime('cancelacion_efectiva_en')->nullable()->after('cancelacion_solicitada_en');
            $table->index(['estado', 'cancelacion_efectiva_en'], 'suscripcion_cancelacion_efectiva_idx');
        });

        Schema::create('eventos_pasarela_saas_prueba', function (Blueprint $table): void {
            $table->id();
            $table->string('proveedor', 40);
            $table->string('evento_id', 100);
            $table->string('tipo_evento', 40);
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('suscripcion_empresa_id')->nullable()
                ->constrained('suscripciones_empresa')->restrictOnDelete();
            $table->foreignId('administrador_plataforma_id')->constrained('administradores_plataforma')->restrictOnDelete();
            $table->char('hash_payload', 64);
            $table->json('resultado');
            $table->dateTime('procesado_en');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['proveedor', 'evento_id'], 'evento_pasarela_proveedor_evento_unico');
            $table->index(['empresa_id', 'created_at'], 'evento_pasarela_empresa_fecha_idx');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('eventos_pasarela_saas_prueba') && DB::table('eventos_pasarela_saas_prueba')->exists()) {
            throw new RuntimeException('El historial append-only del simulador no puede eliminarse mediante rollback.');
        }

        Schema::dropIfExists('eventos_pasarela_saas_prueba');
        Schema::table('suscripciones_empresa', function (Blueprint $table): void {
            $table->dropIndex('suscripcion_cancelacion_efectiva_idx');
            $table->dropColumn(['cancelacion_modo', 'cancelacion_solicitada_en', 'cancelacion_efectiva_en']);
        });
    }
};
