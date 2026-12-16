<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reversiones_movimientos_manuales', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('movimiento_manual_id');
            $table->unsignedBigInteger('caja_id')->nullable();
            $table->unsignedBigInteger('sesion_caja_id')->nullable();
            $table->unsignedBigInteger('cuenta_bancaria_id')->nullable();
            $table->unsignedBigInteger('usuario_registra_id');
            $table->date('fecha');
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->decimal('importe', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->dateTime('revertido_at');
            $table->string('motivo', 500);
            $table->timestamps();

            $table->unique(['empresa_id', 'movimiento_manual_id'], 'reversion_manual_unica_unq');
            $table->unique(['empresa_id', 'id'], 'reversion_manual_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'reversion_manual_idempotencia_unq');
            $table->foreign(['empresa_id', 'movimiento_manual_id'], 'reversion_manual_origen_fk')
                ->references(['empresa_id', 'id'])->on('movimientos_manuales_tesoreria')->restrictOnDelete();
            $table->foreign(['empresa_id', 'caja_id', 'sesion_caja_id'], 'reversion_manual_sesion_fk')
                ->references(['empresa_id', 'caja_id', 'id'])->on('sesiones_caja')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_bancaria_id'], 'reversion_manual_banco_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_bancarias')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'reversion_manual_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('reversiones_transferencias_tesoreria', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('transferencia_id');
            $table->unsignedBigInteger('caja_origen_id')->nullable();
            $table->unsignedBigInteger('sesion_caja_origen_id')->nullable();
            $table->unsignedBigInteger('cuenta_bancaria_origen_id')->nullable();
            $table->unsignedBigInteger('caja_destino_id')->nullable();
            $table->unsignedBigInteger('sesion_caja_destino_id')->nullable();
            $table->unsignedBigInteger('cuenta_bancaria_destino_id')->nullable();
            $table->unsignedBigInteger('usuario_registra_id');
            $table->date('fecha');
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->decimal('importe', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->dateTime('revertido_at');
            $table->string('motivo', 500);
            $table->timestamps();

            $table->unique(['empresa_id', 'transferencia_id'], 'reversion_transfer_unica_unq');
            $table->unique(['empresa_id', 'id'], 'reversion_transfer_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'reversion_transfer_idempotencia_unq');
            $table->foreign(['empresa_id', 'transferencia_id'], 'reversion_transfer_origen_fk')
                ->references(['empresa_id', 'id'])->on('transferencias_tesoreria')->restrictOnDelete();
            $table->foreign(['empresa_id', 'caja_origen_id', 'sesion_caja_origen_id'], 'reversion_transfer_sesion_origen_fk')
                ->references(['empresa_id', 'caja_id', 'id'])->on('sesiones_caja')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_bancaria_origen_id'], 'reversion_transfer_banco_origen_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_bancarias')->restrictOnDelete();
            $table->foreign(['empresa_id', 'caja_destino_id', 'sesion_caja_destino_id'], 'reversion_transfer_sesion_destino_fk')
                ->references(['empresa_id', 'caja_id', 'id'])->on('sesiones_caja')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_bancaria_destino_id'], 'reversion_transfer_banco_destino_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_bancarias')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'reversion_transfer_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::table('movimientos_tesoreria', function (Blueprint $table): void {
            $table->unsignedBigInteger('reversion_movimiento_manual_id')->nullable();
            $table->unsignedBigInteger('reversion_transferencia_id')->nullable();
            $table->unique(['empresa_id', 'reversion_movimiento_manual_id'], 'reversion_manual_mov_unq');
            $table->unique(['empresa_id', 'reversion_transferencia_id', 'transferencia_lado'], 'reversion_transfer_mov_lado_unq');
            $table->foreign(['empresa_id', 'reversion_movimiento_manual_id'], 'mov_tesoreria_reversion_manual_fk')
                ->references(['empresa_id', 'id'])->on('reversiones_movimientos_manuales')->restrictOnDelete();
            $table->foreign(['empresa_id', 'reversion_transferencia_id'], 'mov_tesoreria_reversion_transfer_fk')
                ->references(['empresa_id', 'id'])->on('reversiones_transferencias_tesoreria')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('movimientos_tesoreria', function (Blueprint $table): void {
            $table->dropForeign('mov_tesoreria_reversion_transfer_fk');
            $table->dropForeign('mov_tesoreria_reversion_manual_fk');
            $table->dropUnique('reversion_transfer_mov_lado_unq');
            $table->dropUnique('reversion_manual_mov_unq');
            $table->dropColumn(['reversion_transferencia_id', 'reversion_movimiento_manual_id']);
        });
        Schema::dropIfExists('reversiones_transferencias_tesoreria');
        Schema::dropIfExists('reversiones_movimientos_manuales');
    }
};
