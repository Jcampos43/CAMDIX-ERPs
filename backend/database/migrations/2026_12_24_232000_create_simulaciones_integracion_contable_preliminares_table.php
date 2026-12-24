<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simulaciones_integracion_contable_preliminares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('regla_integracion_contable_preliminar_id');
            $table->unsignedInteger('version');
            $table->string('clave_idempotencia', 100);
            $table->char('hash_solicitud', 64);
            $table->char('hash_regla', 64);
            $table->char('hash_cuentas', 64);
            $table->date('fecha_supuesto');
            $table->string('codigo_moneda', 3);
            $table->decimal('importe_referencia', 18, 2);
            $table->string('descripcion_hipotetica', 255)->nullable();
            $table->json('snapshot_regla');
            $table->json('lineas_snapshot');
            $table->unsignedBigInteger('usuario_crea_id');
            $table->timestamps();

            $table->unique(['empresa_id', 'clave_idempotencia'], 'simulaciones_integracion_empresa_idem_unq');
            $table->unique(['empresa_id', 'regla_integracion_contable_preliminar_id', 'version'], 'simulaciones_integracion_version_unq');
            $table->index(['empresa_id', 'regla_integracion_contable_preliminar_id', 'created_at'], 'simulaciones_integracion_regla_fecha_idx');
            $table->foreign('empresa_id', 'simulaciones_integracion_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'regla_integracion_contable_preliminar_id'], 'simulaciones_integracion_regla_fk')
                ->references(['empresa_id', 'id'])->on('reglas_integracion_contable_preliminares')->restrictOnDelete();
            $table->foreign('usuario_crea_id', 'simulaciones_integracion_usuario_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('simulaciones_integracion_contable_preliminares')
            && DB::table('simulaciones_integracion_contable_preliminares')->exists()) {
            throw new RuntimeException('No se pueden retirar simulaciones contables preliminares que conservan historial.');
        }

        Schema::dropIfExists('simulaciones_integracion_contable_preliminares');
    }
};
