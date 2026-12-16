<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cuentas_por_cobrar_cuotas', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'cuenta_por_cobrar_id', 'id'], 'cxc_cuota_empresa_cuenta_id_unq');
        });
        Schema::table('cuenta_por_pagar_cuotas', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'cuenta_por_pagar_id', 'id'], 'cxp_cuota_empresa_cuenta_id_unq');
        });

        Schema::create('sesiones_caja', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('caja_id');
            $table->unsignedBigInteger('usuario_apertura_id');
            $table->unsignedBigInteger('usuario_cierre_id')->nullable();
            $table->string('estado', 12)->default('abierta');
            $table->dateTime('abierta_at');
            $table->dateTime('cerrada_at')->nullable();
            $table->decimal('tipo_cambio_apertura', 20, 10)->unsigned();
            $table->decimal('importe_apertura', 40, 2)->unsigned();
            $table->decimal('importe_apertura_moneda_base', 40, 2)->unsigned();
            $table->decimal('importe_esperado_cierre', 40, 2)->unsigned()->nullable();
            $table->decimal('importe_declarado_cierre', 40, 2)->unsigned()->nullable();
            $table->decimal('diferencia_cierre', 40, 2)->nullable();
            $table->decimal('tipo_cambio_cierre', 20, 10)->unsigned()->nullable();
            $table->decimal('importe_esperado_cierre_moneda_base', 40, 2)->unsigned()->nullable();
            $table->decimal('importe_declarado_cierre_moneda_base', 40, 2)->unsigned()->nullable();
            $table->decimal('diferencia_cierre_moneda_base', 40, 2)->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'sesion_caja_empresa_id_unq');
            $table->unique(['empresa_id', 'caja_id', 'id'], 'sesion_caja_empresa_caja_id_unq');
            $table->index(['empresa_id', 'caja_id', 'estado'], 'sesion_caja_estado_idx');
            $table->foreign(['empresa_id', 'caja_id'], 'sesion_caja_caja_fk')
                ->references(['empresa_id', 'id'])->on('cajas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_apertura_id'], 'sesion_caja_apertura_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_cierre_id'], 'sesion_caja_cierre_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('cobros', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('cliente_id');
            $table->unsignedBigInteger('caja_id')->nullable();
            $table->unsignedBigInteger('sesion_caja_id')->nullable();
            $table->unsignedBigInteger('cuenta_bancaria_id')->nullable();
            $table->unsignedBigInteger('medio_pago_id');
            $table->unsignedBigInteger('usuario_registra_id');
            $table->date('fecha');
            $table->char('moneda', 3);
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->decimal('importe_total', 40, 2)->unsigned();
            $table->decimal('importe_total_moneda_base', 40, 2)->unsigned();
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'cobro_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'cobro_idempotencia_unq');
            $table->index(['empresa_id', 'cliente_id', 'fecha'], 'cobro_cliente_fecha_idx');
            $table->foreign(['empresa_id', 'cliente_id'], 'cobro_cliente_fk')
                ->references(['empresa_id', 'id'])->on('terceros')->restrictOnDelete();
            $table->foreign(['empresa_id', 'caja_id'], 'cobro_caja_fk')
                ->references(['empresa_id', 'id'])->on('cajas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'caja_id', 'sesion_caja_id'], 'cobro_sesion_fk')
                ->references(['empresa_id', 'caja_id', 'id'])->on('sesiones_caja')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_bancaria_id'], 'cobro_banco_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_bancarias')->restrictOnDelete();
            $table->foreign(['empresa_id', 'medio_pago_id'], 'cobro_medio_pago_fk')
                ->references(['empresa_id', 'id'])->on('medios_pago')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'cobro_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('cobro_aplicaciones', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('cobro_id');
            $table->unsignedBigInteger('cuenta_por_cobrar_id');
            $table->unsignedBigInteger('cuenta_por_cobrar_cuota_id');
            $table->decimal('importe_operacion', 40, 2)->unsigned();
            $table->decimal('importe_cuenta', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->decimal('diferencia_cambio', 40, 2);
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'cobro_aplicacion_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'cobro_aplicacion_idempotencia_unq');
            $table->index(['empresa_id', 'cuenta_por_cobrar_id', 'cuenta_por_cobrar_cuota_id'], 'cobro_aplicacion_cuenta_cuota_idx');
            $table->foreign(['empresa_id', 'cobro_id'], 'cobro_aplicacion_cobro_fk')
                ->references(['empresa_id', 'id'])->on('cobros')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_por_cobrar_id'], 'cobro_aplicacion_cuenta_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_por_cobrar')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_por_cobrar_id', 'cuenta_por_cobrar_cuota_id'], 'cobro_aplicacion_cuota_fk')
                ->references(['empresa_id', 'cuenta_por_cobrar_id', 'id'])->on('cuentas_por_cobrar_cuotas')->restrictOnDelete();
        });

        Schema::create('reversiones_cobros', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('cobro_id');
            $table->unsignedBigInteger('caja_id')->nullable();
            $table->unsignedBigInteger('sesion_caja_id')->nullable();
            $table->unsignedBigInteger('cuenta_bancaria_id')->nullable();
            $table->unsignedBigInteger('usuario_registra_id');
            $table->date('fecha');
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->decimal('importe', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->decimal('diferencia_cambio', 40, 2);
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->dateTime('revertido_at');
            $table->string('motivo', 500);
            $table->timestamps();

            $table->unique(['empresa_id', 'cobro_id'], 'reversion_cobro_unica_unq');
            $table->unique(['empresa_id', 'id'], 'reversion_cobro_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'reversion_cobro_idempotencia_unq');
            $table->foreign(['empresa_id', 'cobro_id'], 'reversion_cobro_origen_fk')
                ->references(['empresa_id', 'id'])->on('cobros')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'reversion_cobro_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'caja_id', 'sesion_caja_id'], 'reversion_cobro_sesion_fk')
                ->references(['empresa_id', 'caja_id', 'id'])->on('sesiones_caja')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_bancaria_id'], 'reversion_cobro_banco_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_bancarias')->restrictOnDelete();
        });

        Schema::create('pagos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('proveedor_id');
            $table->unsignedBigInteger('caja_id')->nullable();
            $table->unsignedBigInteger('sesion_caja_id')->nullable();
            $table->unsignedBigInteger('cuenta_bancaria_id')->nullable();
            $table->unsignedBigInteger('medio_pago_id');
            $table->unsignedBigInteger('usuario_registra_id');
            $table->date('fecha');
            $table->char('moneda', 3);
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->decimal('importe_total', 40, 2)->unsigned();
            $table->decimal('importe_total_moneda_base', 40, 2)->unsigned();
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'pago_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'pago_idempotencia_unq');
            $table->index(['empresa_id', 'proveedor_id', 'fecha'], 'pago_proveedor_fecha_idx');
            $table->foreign(['empresa_id', 'proveedor_id'], 'pago_proveedor_fk')
                ->references(['empresa_id', 'id'])->on('terceros')->restrictOnDelete();
            $table->foreign(['empresa_id', 'caja_id'], 'pago_caja_fk')
                ->references(['empresa_id', 'id'])->on('cajas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'caja_id', 'sesion_caja_id'], 'pago_sesion_fk')
                ->references(['empresa_id', 'caja_id', 'id'])->on('sesiones_caja')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_bancaria_id'], 'pago_banco_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_bancarias')->restrictOnDelete();
            $table->foreign(['empresa_id', 'medio_pago_id'], 'pago_medio_pago_fk')
                ->references(['empresa_id', 'id'])->on('medios_pago')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'pago_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('pago_aplicaciones', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('pago_id');
            $table->unsignedBigInteger('cuenta_por_pagar_id');
            $table->unsignedBigInteger('cuenta_por_pagar_cuota_id');
            $table->decimal('importe_operacion', 40, 2)->unsigned();
            $table->decimal('importe_cuenta', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->decimal('diferencia_cambio', 40, 2);
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'pago_aplicacion_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'pago_aplicacion_idempotencia_unq');
            $table->index(['empresa_id', 'cuenta_por_pagar_id', 'cuenta_por_pagar_cuota_id'], 'pago_aplicacion_cuenta_cuota_idx');
            $table->foreign(['empresa_id', 'pago_id'], 'pago_aplicacion_pago_fk')
                ->references(['empresa_id', 'id'])->on('pagos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_por_pagar_id'], 'pago_aplicacion_cuenta_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_por_pagar')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_por_pagar_id', 'cuenta_por_pagar_cuota_id'], 'pago_aplicacion_cuota_fk')
                ->references(['empresa_id', 'cuenta_por_pagar_id', 'id'])->on('cuenta_por_pagar_cuotas')->restrictOnDelete();
        });

        Schema::create('reversiones_pagos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('pago_id');
            $table->unsignedBigInteger('caja_id')->nullable();
            $table->unsignedBigInteger('sesion_caja_id')->nullable();
            $table->unsignedBigInteger('cuenta_bancaria_id')->nullable();
            $table->unsignedBigInteger('usuario_registra_id');
            $table->date('fecha');
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->decimal('importe', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->decimal('diferencia_cambio', 40, 2);
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->dateTime('revertido_at');
            $table->string('motivo', 500);
            $table->timestamps();

            $table->unique(['empresa_id', 'pago_id'], 'reversion_pago_unica_unq');
            $table->unique(['empresa_id', 'id'], 'reversion_pago_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'reversion_pago_idempotencia_unq');
            $table->foreign(['empresa_id', 'pago_id'], 'reversion_pago_origen_fk')
                ->references(['empresa_id', 'id'])->on('pagos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'reversion_pago_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'caja_id', 'sesion_caja_id'], 'reversion_pago_sesion_fk')
                ->references(['empresa_id', 'caja_id', 'id'])->on('sesiones_caja')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_bancaria_id'], 'reversion_pago_banco_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_bancarias')->restrictOnDelete();
        });

        Schema::create('movimientos_tesoreria', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('caja_id')->nullable();
            $table->unsignedBigInteger('sesion_caja_id')->nullable();
            $table->unsignedBigInteger('cuenta_bancaria_id')->nullable();
            $table->unsignedBigInteger('cobro_id')->nullable();
            $table->unsignedBigInteger('pago_id')->nullable();
            $table->unsignedBigInteger('reversion_cobro_id')->nullable();
            $table->unsignedBigInteger('reversion_pago_id')->nullable();
            $table->unsignedBigInteger('usuario_registra_id');
            $table->string('tipo', 24);
            $table->string('sentido', 8);
            $table->dateTime('fecha');
            $table->char('moneda', 3);
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->decimal('importe', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->string('descripcion', 250)->nullable();
            $table->string('clave_idempotencia', 100);
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'mov_tesoreria_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'mov_tesoreria_idempotencia_unq');
            $table->index(['empresa_id', 'caja_id', 'fecha'], 'mov_tesoreria_caja_fecha_idx');
            $table->index(['empresa_id', 'cuenta_bancaria_id', 'fecha'], 'mov_tesoreria_banco_fecha_idx');
            $table->foreign(['empresa_id', 'caja_id', 'sesion_caja_id'], 'mov_tesoreria_sesion_fk')
                ->references(['empresa_id', 'caja_id', 'id'])->on('sesiones_caja')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_bancaria_id'], 'mov_tesoreria_banco_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_bancarias')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cobro_id'], 'mov_tesoreria_cobro_fk')
                ->references(['empresa_id', 'id'])->on('cobros')->restrictOnDelete();
            $table->foreign(['empresa_id', 'pago_id'], 'mov_tesoreria_pago_fk')
                ->references(['empresa_id', 'id'])->on('pagos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'reversion_cobro_id'], 'mov_tesoreria_reversion_cobro_fk')
                ->references(['empresa_id', 'id'])->on('reversiones_cobros')->restrictOnDelete();
            $table->foreign(['empresa_id', 'reversion_pago_id'], 'mov_tesoreria_reversion_pago_fk')
                ->references(['empresa_id', 'id'])->on('reversiones_pagos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'mov_tesoreria_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movimientos_tesoreria');
        Schema::dropIfExists('reversiones_pagos');
        Schema::dropIfExists('pago_aplicaciones');
        Schema::dropIfExists('pagos');
        Schema::dropIfExists('reversiones_cobros');
        Schema::dropIfExists('cobro_aplicaciones');
        Schema::dropIfExists('cobros');
        Schema::dropIfExists('sesiones_caja');
        Schema::table('cuenta_por_pagar_cuotas', function (Blueprint $table): void {
            $table->dropUnique('cxp_cuota_empresa_cuenta_id_unq');
        });
        Schema::table('cuentas_por_cobrar_cuotas', function (Blueprint $table): void {
            $table->dropUnique('cxc_cuota_empresa_cuenta_id_unq');
        });
    }
};
