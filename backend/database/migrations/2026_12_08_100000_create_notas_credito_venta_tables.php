<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documento_financiero_venta_detalles', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'documento_financiero_venta_id', 'id'], 'doc_fin_venta_det_empresa_doc_id_unq');
        });
        Schema::table('devolucion_venta_detalles', function (Blueprint $table): void {
            $table->decimal('cantidad_facturada_disponible', 22, 6)->unsigned()->default(0)->after('cantidad');
        });

        Schema::create('notas_credito_venta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('devolucion_venta_id');
            $table->unsignedBigInteger('tercero_id');
            $table->unsignedBigInteger('serie_documento_id');
            $table->unsignedBigInteger('correlativo');
            $table->unsignedBigInteger('usuario_registra_id');
            $table->string('naturaleza', 32)->default('comercial_no_fiscal');
            $table->string('numero', 40);
            $table->date('fecha');
            $table->char('moneda', 3);
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->decimal('importe_total', 40, 2)->unsigned();
            $table->decimal('importe_total_moneda_base', 40, 2)->unsigned();
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->timestamp('confirmado_at');
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'nota_credito_venta_empresa_id_unq');
            $table->unique(['empresa_id', 'id', 'devolucion_venta_id'], 'nota_credito_venta_devolucion_id_unq');
            $table->unique(['empresa_id', 'devolucion_venta_id'], 'nota_credito_venta_devolucion_unq');
            $table->unique(['empresa_id', 'numero'], 'nota_credito_venta_numero_unq');
            $table->unique(['empresa_id', 'serie_documento_id', 'correlativo'], 'nota_credito_venta_serie_corr_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'nota_credito_venta_idempotencia_unq');
            $table->index(['empresa_id', 'tercero_id', 'fecha'], 'nota_credito_venta_cliente_fecha_idx');
            $table->foreign(['empresa_id', 'devolucion_venta_id'], 'nota_credito_venta_devolucion_fk')
                ->references(['empresa_id', 'id'])->on('devoluciones_venta')->restrictOnDelete();
            $table->foreign(['empresa_id', 'tercero_id'], 'nota_credito_venta_cliente_fk')
                ->references(['empresa_id', 'id'])->on('terceros')->restrictOnDelete();
            $table->foreign(['empresa_id', 'serie_documento_id'], 'nota_credito_venta_serie_fk')
                ->references(['empresa_id', 'id'])->on('series_documentos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'nota_credito_venta_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('nota_credito_venta_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('nota_credito_venta_id');
            $table->unsignedBigInteger('devolucion_venta_id');
            $table->unsignedBigInteger('devolucion_venta_detalle_id');
            $table->unsignedBigInteger('documento_financiero_venta_id');
            $table->unsignedBigInteger('documento_financiero_venta_detalle_id');
            $table->unsignedBigInteger('cuenta_por_cobrar_id');
            $table->string('codigo_producto', 50);
            $table->string('nombre_producto', 200);
            $table->decimal('cantidad', 22, 6)->unsigned();
            $table->decimal('importe_total', 40, 2)->unsigned();
            $table->decimal('importe_total_moneda_base', 40, 2)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'nota_credito_venta_det_empresa_id_unq');
            $table->unique([
                'empresa_id', 'nota_credito_venta_id', 'devolucion_venta_detalle_id', 'documento_financiero_venta_detalle_id',
            ], 'nota_credito_venta_det_origen_unq');
            $table->index(['empresa_id', 'documento_financiero_venta_id'], 'nota_credito_venta_det_doc_idx');
            $table->foreign(['empresa_id', 'nota_credito_venta_id', 'devolucion_venta_id'], 'nota_credito_venta_det_cabecera_fk')
                ->references(['empresa_id', 'id', 'devolucion_venta_id'])->on('notas_credito_venta')->restrictOnDelete();
            $table->foreign(['empresa_id', 'devolucion_venta_id', 'devolucion_venta_detalle_id'], 'nota_credito_venta_det_devolucion_fk')
                ->references(['empresa_id', 'devolucion_venta_id', 'id'])->on('devolucion_venta_detalles')->restrictOnDelete();
            $table->foreign(['empresa_id', 'documento_financiero_venta_id', 'documento_financiero_venta_detalle_id'], 'nota_credito_venta_det_doc_det_fk')
                ->references(['empresa_id', 'documento_financiero_venta_id', 'id'])->on('documento_financiero_venta_detalles')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_por_cobrar_id'], 'nota_credito_venta_det_cxc_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_por_cobrar')->restrictOnDelete();
        });

        Schema::create('nota_credito_venta_aplicaciones', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('nota_credito_venta_id');
            $table->unsignedBigInteger('cuenta_por_cobrar_id');
            $table->unsignedBigInteger('cuenta_por_cobrar_cuota_id');
            $table->decimal('importe_cuenta', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->decimal('diferencia_cambio', 40, 2);
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->timestamps();

            $table->unique(['empresa_id', 'clave_idempotencia'], 'nota_credito_venta_aplicacion_idemp_unq');
            $table->index(['empresa_id', 'cuenta_por_cobrar_id', 'cuenta_por_cobrar_cuota_id'], 'nota_credito_venta_aplicacion_cuota_idx');
            $table->foreign(['empresa_id', 'nota_credito_venta_id'], 'nota_credito_venta_aplicacion_nota_fk')
                ->references(['empresa_id', 'id'])->on('notas_credito_venta')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_por_cobrar_id'], 'nota_credito_venta_aplicacion_cuenta_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_por_cobrar')->restrictOnDelete();
            $table->foreign(['empresa_id', 'cuenta_por_cobrar_id', 'cuenta_por_cobrar_cuota_id'], 'nota_credito_venta_aplicacion_cuota_fk')
                ->references(['empresa_id', 'cuenta_por_cobrar_id', 'id'])->on('cuentas_por_cobrar_cuotas')->restrictOnDelete();
        });

        Schema::create('reversiones_notas_credito_venta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('nota_credito_venta_id');
            $table->unsignedBigInteger('usuario_registra_id');
            $table->date('fecha');
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->dateTime('revertido_at');
            $table->string('motivo', 500);
            $table->timestamps();

            $table->unique(['empresa_id', 'nota_credito_venta_id'], 'reversion_nota_credito_unica_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'reversion_nota_credito_idemp_unq');
            $table->foreign(['empresa_id', 'nota_credito_venta_id'], 'reversion_nota_credito_nota_fk')
                ->references(['empresa_id', 'id'])->on('notas_credito_venta')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'reversion_nota_credito_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reversiones_notas_credito_venta');
        Schema::dropIfExists('nota_credito_venta_aplicaciones');
        Schema::dropIfExists('nota_credito_venta_detalles');
        Schema::dropIfExists('notas_credito_venta');
        Schema::table('devolucion_venta_detalles', function (Blueprint $table): void {
            $table->dropColumn('cantidad_facturada_disponible');
        });
        Schema::table('documento_financiero_venta_detalles', function (Blueprint $table): void {
            $table->dropUnique('doc_fin_venta_det_empresa_doc_id_unq');
        });
    }
};
