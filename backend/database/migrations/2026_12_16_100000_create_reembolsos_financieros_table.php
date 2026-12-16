<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reembolsos_financieros', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->string('operacion_tipo', 8);
            $table->unsignedBigInteger('cobro_id')->nullable();
            $table->unsignedBigInteger('pago_id')->nullable();
            $table->unsignedBigInteger('caja_id')->nullable();
            $table->unsignedBigInteger('sesion_caja_id')->nullable();
            $table->unsignedBigInteger('cuenta_bancaria_id')->nullable();
            $table->unsignedBigInteger('usuario_registra_id');
            $table->date('fecha');
            $table->char('moneda', 3);
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->decimal('importe', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->decimal('diferencia_cambio', 40, 2);
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->string('motivo', 500);
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'reembolso_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'reembolso_idempotencia_unq');
            $table->index(['empresa_id', 'cobro_id', 'fecha'], 'reembolso_cobro_fecha_idx');
            $table->index(['empresa_id', 'pago_id', 'fecha'], 'reembolso_pago_fecha_idx');
            $table->foreign(['empresa_id', 'cobro_id'], 'reembolso_cobro_fk')
                ->references(['empresa_id', 'id'])->on('cobros')->restrictOnDelete();
            $table->foreign(['empresa_id', 'pago_id'], 'reembolso_pago_fk')
                ->references(['empresa_id', 'id'])->on('pagos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'reembolso_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'caja_id', 'sesion_caja_id'], 'reembolso_sesion_fk')
                ->references(['empresa_id', 'caja_id', 'id'])->on('sesiones_caja')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_bancaria_id'], 'reembolso_banco_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_bancarias')->restrictOnDelete();
        });

        Schema::table('movimientos_tesoreria', function (Blueprint $table): void {
            $table->unsignedBigInteger('reembolso_id')->nullable()->after('reversion_pago_id');
            $table->foreign(['empresa_id', 'reembolso_id'], 'mov_tesoreria_reembolso_fk')
                ->references(['empresa_id', 'id'])->on('reembolsos_financieros')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('movimientos_tesoreria', function (Blueprint $table): void {
            $table->dropForeign('mov_tesoreria_reembolso_fk');
            $table->dropColumn('reembolso_id');
        });

        Schema::dropIfExists('reembolsos_financieros');
    }
};
