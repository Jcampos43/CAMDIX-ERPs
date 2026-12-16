<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documentos_financieros_venta', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('pedido_venta_id');
            $table->unsignedBigInteger('tercero_id');
            $table->unsignedBigInteger('serie_documento_id');
            $table->unsignedBigInteger('correlativo');
            $table->unsignedBigInteger('usuario_confirma_id');
            $table->string('naturaleza', 32)->default('comercial_no_fiscal');
            $table->string('numero', 40);
            $table->date('fecha');
            $table->string('condicion_pago', 10);
            $table->char('moneda', 3);
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->decimal('subtotal', 40, 2)->unsigned();
            $table->decimal('total_descuento', 40, 2)->unsigned();
            $table->decimal('base_imponible', 40, 2)->unsigned();
            $table->decimal('total_impuesto', 40, 2)->unsigned();
            $table->decimal('total', 40, 2)->unsigned();
            $table->string('idempotency_key', 100)->nullable();
            $table->char('solicitud_hash', 64);
            $table->timestamp('confirmado_at');
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'doc_fin_venta_empresa_id_unq');
            $table->unique(['empresa_id', 'numero'], 'doc_fin_venta_empresa_numero_unq');
            $table->unique(['empresa_id', 'serie_documento_id', 'correlativo'], 'doc_fin_venta_serie_corr_unq');
            $table->unique(['empresa_id', 'idempotency_key'], 'doc_fin_venta_idempotencia_unq');
            $table->index(['empresa_id', 'tercero_id', 'fecha'], 'doc_fin_venta_cliente_fecha_idx');
            $table->index(['empresa_id', 'pedido_venta_id'], 'doc_fin_venta_pedido_idx');
            $table->foreign('empresa_id', 'doc_fin_venta_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'pedido_venta_id'], 'doc_fin_venta_pedido_fk')
                ->references(['empresa_id', 'id'])->on('pedidos_venta')->restrictOnDelete();
            $table->foreign(['empresa_id', 'tercero_id'], 'doc_fin_venta_tercero_fk')
                ->references(['empresa_id', 'id'])->on('terceros')->restrictOnDelete();
            $table->foreign(['empresa_id', 'serie_documento_id'], 'doc_fin_venta_serie_fk')
                ->references(['empresa_id', 'id'])->on('series_documentos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_confirma_id'], 'doc_fin_venta_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('documento_financiero_venta_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('documento_financiero_venta_id');
            $table->unsignedBigInteger('pedido_venta_detalle_id');
            $table->string('codigo_producto', 50);
            $table->string('nombre_producto', 200);
            $table->string('simbolo_unidad', 20);
            $table->decimal('cantidad', 22, 6)->unsigned();
            $table->decimal('precio_unitario', 24, 10)->unsigned();
            $table->decimal('subtotal', 40, 2)->unsigned();
            $table->decimal('descuento', 40, 2)->unsigned();
            $table->decimal('descuento_documento', 40, 2)->unsigned();
            $table->decimal('base_imponible', 40, 2)->unsigned();
            $table->string('tipo_afectacion_tributaria', 10)->nullable();
            $table->string('nombre_afectacion_tributaria', 100)->nullable();
            $table->decimal('porcentaje_impuesto', 7, 4)->unsigned();
            $table->decimal('impuesto', 40, 2)->unsigned();
            $table->decimal('total', 40, 2)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'documento_financiero_venta_id', 'pedido_venta_detalle_id'], 'doc_fin_venta_det_linea_unq');
            $table->index(['empresa_id', 'pedido_venta_detalle_id'], 'doc_fin_venta_det_pedido_idx');
            $table->foreign(['empresa_id', 'documento_financiero_venta_id'], 'doc_fin_venta_det_documento_fk')
                ->references(['empresa_id', 'id'])->on('documentos_financieros_venta')->restrictOnDelete();
            $table->foreign(['empresa_id', 'pedido_venta_detalle_id'], 'doc_fin_venta_det_pedido_fk')
                ->references(['empresa_id', 'id'])->on('pedido_venta_detalles')->restrictOnDelete();
        });

        Schema::create('cuentas_por_cobrar', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('documento_financiero_venta_id');
            $table->unsignedBigInteger('tercero_id');
            $table->date('fecha_emision');
            $table->char('moneda', 3);
            $table->decimal('tipo_cambio', 20, 10)->unsigned();
            $table->decimal('importe_total', 40, 2)->unsigned();
            $table->decimal('importe_total_moneda_base', 40, 2)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'cxc_empresa_id_unq');
            $table->unique(['empresa_id', 'documento_financiero_venta_id'], 'cxc_documento_unq');
            $table->index(['empresa_id', 'tercero_id', 'fecha_emision'], 'cxc_cliente_fecha_idx');
            $table->foreign('empresa_id', 'cxc_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'documento_financiero_venta_id'], 'cxc_documento_fk')
                ->references(['empresa_id', 'id'])->on('documentos_financieros_venta')->restrictOnDelete();
            $table->foreign(['empresa_id', 'tercero_id'], 'cxc_tercero_fk')
                ->references(['empresa_id', 'id'])->on('terceros')->restrictOnDelete();
        });

        Schema::create('cuentas_por_cobrar_cuotas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('cuenta_por_cobrar_id');
            $table->unsignedSmallInteger('numero');
            $table->date('fecha_vencimiento');
            $table->decimal('porcentaje', 7, 4)->unsigned();
            $table->decimal('importe', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'cuenta_por_cobrar_id', 'numero'], 'cxc_cuota_numero_unq');
            $table->index(['empresa_id', 'fecha_vencimiento'], 'cxc_cuota_vencimiento_idx');
            $table->foreign(['empresa_id', 'cuenta_por_cobrar_id'], 'cxc_cuota_cuenta_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_por_cobrar')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cuentas_por_cobrar_cuotas');
        Schema::dropIfExists('cuentas_por_cobrar');
        Schema::dropIfExists('documento_financiero_venta_detalles');
        Schema::dropIfExists('documentos_financieros_venta');
    }
};
