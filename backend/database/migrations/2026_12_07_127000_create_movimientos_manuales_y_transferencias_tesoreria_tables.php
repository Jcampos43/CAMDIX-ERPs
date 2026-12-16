<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimientos_manuales_tesoreria', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('caja_id')->nullable();
            $table->unsignedBigInteger('sesion_caja_id')->nullable();
            $table->unsignedBigInteger('cuenta_bancaria_id')->nullable();
            $table->unsignedBigInteger('usuario_registra_id');
            $table->string('tipo', 8);
            $table->date('fecha');
            $table->char('moneda', 3);
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->decimal('importe', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->string('descripcion', 250);
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'mov_manual_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'mov_manual_idempotencia_unq');
            $table->index(['empresa_id', 'fecha', 'tipo'], 'mov_manual_fecha_tipo_idx');
            $table->foreign(['empresa_id', 'caja_id', 'sesion_caja_id'], 'mov_manual_sesion_fk')
                ->references(['empresa_id', 'caja_id', 'id'])->on('sesiones_caja')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_bancaria_id'], 'mov_manual_banco_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_bancarias')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'mov_manual_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('transferencias_tesoreria', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('caja_origen_id')->nullable();
            $table->unsignedBigInteger('sesion_caja_origen_id')->nullable();
            $table->unsignedBigInteger('cuenta_bancaria_origen_id')->nullable();
            $table->unsignedBigInteger('caja_destino_id')->nullable();
            $table->unsignedBigInteger('sesion_caja_destino_id')->nullable();
            $table->unsignedBigInteger('cuenta_bancaria_destino_id')->nullable();
            $table->unsignedBigInteger('usuario_registra_id');
            $table->date('fecha');
            $table->char('moneda', 3);
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->decimal('importe', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->string('descripcion', 250)->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'transferencia_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'transferencia_idempotencia_unq');
            $table->index(['empresa_id', 'fecha'], 'transferencia_fecha_idx');
            $table->foreign(['empresa_id', 'caja_origen_id', 'sesion_caja_origen_id'], 'transferencia_sesion_origen_fk')
                ->references(['empresa_id', 'caja_id', 'id'])->on('sesiones_caja')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_bancaria_origen_id'], 'transferencia_banco_origen_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_bancarias')->restrictOnDelete();
            $table->foreign(['empresa_id', 'caja_destino_id', 'sesion_caja_destino_id'], 'transferencia_sesion_destino_fk')
                ->references(['empresa_id', 'caja_id', 'id'])->on('sesiones_caja')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_bancaria_destino_id'], 'transferencia_banco_destino_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_bancarias')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'transferencia_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::table('movimientos_tesoreria', function (Blueprint $table): void {
            $table->unsignedBigInteger('movimiento_manual_id')->nullable()->after('reversion_pago_id');
            $table->unsignedBigInteger('transferencia_id')->nullable()->after('movimiento_manual_id');
            $table->string('transferencia_lado', 8)->nullable()->after('transferencia_id');
            $table->unique(['empresa_id', 'movimiento_manual_id'], 'mov_manual_mov_unq');
            $table->unique(['empresa_id', 'transferencia_id', 'transferencia_lado'], 'transferencia_mov_lado_unq');
            $table->foreign(['empresa_id', 'movimiento_manual_id'], 'mov_tesoreria_manual_fk')
                ->references(['empresa_id', 'id'])->on('movimientos_manuales_tesoreria')->restrictOnDelete();
            $table->foreign(['empresa_id', 'transferencia_id'], 'mov_tesoreria_transferencia_fk')
                ->references(['empresa_id', 'id'])->on('transferencias_tesoreria')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('movimientos_tesoreria', function (Blueprint $table): void {
            $table->dropForeign('mov_tesoreria_transferencia_fk');
            $table->dropForeign('mov_tesoreria_manual_fk');
            $table->dropUnique('transferencia_mov_lado_unq');
            $table->dropUnique('mov_manual_mov_unq');
            $table->dropColumn(['transferencia_lado', 'transferencia_id', 'movimiento_manual_id']);
        });
        Schema::dropIfExists('transferencias_tesoreria');
        Schema::dropIfExists('movimientos_manuales_tesoreria');
    }
};
