<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cuentas_por_cobrar', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'documento_financiero_venta_id', 'id'], 'cxc_doc_cuenta_id_unq');
        });

        Schema::create('notas_debito_venta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('documento_financiero_venta_id');
            $table->unsignedBigInteger('cuenta_por_cobrar_id');
            $table->unsignedBigInteger('serie_documento_id');
            $table->unsignedBigInteger('correlativo');
            $table->unsignedBigInteger('usuario_registra_id');
            $table->string('naturaleza', 32)->default('comercial_no_fiscal');
            $table->string('numero', 40);
            $table->date('fecha');
            $table->char('moneda', 3);
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->string('motivo', 500);
            $table->decimal('importe_total', 40, 2)->unsigned();
            $table->decimal('importe_total_moneda_base', 40, 2)->unsigned();
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->timestamp('confirmado_at');
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'nota_debito_empresa_id_unq');
            $table->unique(['empresa_id', 'numero'], 'nota_debito_numero_unq');
            $table->unique(['empresa_id', 'serie_documento_id', 'correlativo'], 'nota_debito_serie_corr_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'nota_debito_idempotencia_unq');
            $table->index(['empresa_id', 'documento_financiero_venta_id', 'fecha'], 'nota_debito_doc_fecha_idx');
            $table->foreign('empresa_id', 'nota_debito_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'documento_financiero_venta_id'], 'nota_debito_documento_fk')
                ->references(['empresa_id', 'id'])->on('documentos_financieros_venta')->restrictOnDelete();
            $table->foreign(['empresa_id', 'documento_financiero_venta_id', 'cuenta_por_cobrar_id'], 'nota_debito_cuenta_documento_fk')
                ->references(['empresa_id', 'documento_financiero_venta_id', 'id'])->on('cuentas_por_cobrar')->restrictOnDelete();
            $table->foreign(['empresa_id', 'serie_documento_id'], 'nota_debito_serie_fk')
                ->references(['empresa_id', 'id'])->on('series_documentos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'nota_debito_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::table('cuentas_por_cobrar_cuotas', function (Blueprint $table): void {
            $table->unsignedBigInteger('nota_debito_venta_id')->nullable()->after('cuenta_por_cobrar_id');
            $table->unique(['empresa_id', 'nota_debito_venta_id'], 'cxc_cuota_nota_debito_unq');
            $table->foreign(['empresa_id', 'nota_debito_venta_id'], 'cxc_cuota_nota_debito_fk')
                ->references(['empresa_id', 'id'])->on('notas_debito_venta')->restrictOnDelete();
        });

        Schema::create('reversiones_notas_debito_venta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('nota_debito_venta_id');
            $table->unsignedBigInteger('usuario_registra_id');
            $table->date('fecha');
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->dateTime('revertido_at');
            $table->string('motivo', 500);
            $table->timestamps();

            $table->unique(['empresa_id', 'nota_debito_venta_id'], 'reversion_nota_debito_unica_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'reversion_nota_debito_idemp_unq');
            $table->foreign(['empresa_id', 'nota_debito_venta_id'], 'reversion_nota_debito_nota_fk')
                ->references(['empresa_id', 'id'])->on('notas_debito_venta')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'reversion_nota_debito_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reversiones_notas_debito_venta');
        Schema::table('cuentas_por_cobrar_cuotas', function (Blueprint $table): void {
            $table->dropForeign('cxc_cuota_nota_debito_fk');
            $table->dropUnique('cxc_cuota_nota_debito_unq');
            $table->dropColumn('nota_debito_venta_id');
        });
        Schema::dropIfExists('notas_debito_venta');
        Schema::table('cuentas_por_cobrar', function (Blueprint $table): void {
            $table->dropUnique('cxc_doc_cuenta_id_unq');
        });
    }
};
