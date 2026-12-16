<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facturas_proveedor', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('proveedor_id');
            $table->unsignedBigInteger('orden_compra_id');
            $table->unsignedBigInteger('usuario_registra_id');
            $table->unsignedBigInteger('usuario_confirma_id')->nullable();
            $table->string('documento_tipo', 2);
            $table->string('documento_serie', 20);
            $table->string('documento_numero', 30);
            $table->date('fecha_documento');
            $table->char('moneda', 3);
            $table->decimal('tipo_cambio', 18, 8)->unsigned();
            $table->string('condicion_pago', 10);
            $table->decimal('total', 40, 2)->unsigned();
            $table->decimal('total_moneda_base', 40, 2)->unsigned();
            $table->string('estado', 16)->default('borrador');
            $table->timestamp('confirmada_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['empresa_id', 'proveedor_id', 'documento_tipo', 'documento_serie', 'documento_numero'],
                'factura_proveedor_doc_unq'
            );
            $table->unique(['empresa_id', 'id'], 'factura_proveedor_empresa_id_unq');
            $table->index(['empresa_id', 'estado', 'fecha_documento'], 'factura_proveedor_estado_fecha_idx');
            $table->index(['empresa_id', 'proveedor_id', 'fecha_documento'], 'factura_proveedor_proveedor_fecha_idx');
            $table->foreign('empresa_id', 'factura_proveedor_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'proveedor_id'], 'factura_proveedor_tercero_fk')
                ->references(['empresa_id', 'id'])->on('terceros')->restrictOnDelete();
            $table->foreign(['empresa_id', 'orden_compra_id'], 'factura_proveedor_orden_fk')
                ->references(['empresa_id', 'id'])->on('ordenes_compra')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'factura_proveedor_registra_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_confirma_id'], 'factura_proveedor_confirma_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('factura_proveedor_detalles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('factura_proveedor_id');
            $table->unsignedBigInteger('recepcion_compra_id');
            $table->unsignedBigInteger('compra_detalle_id');
            $table->decimal('cantidad', 22, 6)->unsigned();
            $table->decimal('importe', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->timestamps();

            $table->unique(
                ['empresa_id', 'factura_proveedor_id', 'recepcion_compra_id', 'compra_detalle_id'],
                'factura_proveedor_linea_unq'
            );
            $table->index(['empresa_id', 'recepcion_compra_id', 'compra_detalle_id'], 'factura_proveedor_recepcion_idx');
            $table->foreign(['empresa_id', 'factura_proveedor_id'], 'factura_proveedor_detalle_factura_fk')
                ->references(['empresa_id', 'id'])->on('facturas_proveedor')->restrictOnDelete();
            $table->foreign(['empresa_id', 'recepcion_compra_id', 'compra_detalle_id'], 'factura_proveedor_recepcion_linea_fk')
                ->references(['empresa_id', 'recepcion_compra_id', 'compra_detalle_id'])
                ->on('recepcion_compra_detalles')->restrictOnDelete();
        });

        Schema::create('factura_proveedor_cuotas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('factura_proveedor_id');
            $table->unsignedSmallInteger('numero');
            $table->date('fecha_vencimiento');
            $table->decimal('porcentaje', 7, 4)->unsigned();
            $table->decimal('importe', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'factura_proveedor_id', 'numero'], 'factura_proveedor_cuota_num_unq');
            $table->index(['empresa_id', 'fecha_vencimiento'], 'factura_proveedor_cuota_venc_idx');
            $table->foreign(['empresa_id', 'factura_proveedor_id'], 'factura_proveedor_cuota_factura_fk')
                ->references(['empresa_id', 'id'])->on('facturas_proveedor')->cascadeOnDelete();
        });

        Schema::create('cuentas_por_pagar', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('factura_proveedor_id');
            $table->unsignedBigInteger('proveedor_id');
            $table->char('moneda', 3);
            $table->decimal('tipo_cambio', 18, 8)->unsigned();
            $table->decimal('total', 40, 2)->unsigned();
            $table->decimal('total_moneda_base', 40, 2)->unsigned();
            $table->timestamp('reconocida_at');
            $table->timestamps();

            $table->unique(['empresa_id', 'factura_proveedor_id'], 'cuenta_pagar_factura_unq');
            $table->unique(['empresa_id', 'id'], 'cuenta_pagar_empresa_id_unq');
            $table->index(['empresa_id', 'proveedor_id', 'reconocida_at'], 'cuenta_pagar_proveedor_fecha_idx');
            $table->foreign(['empresa_id', 'factura_proveedor_id'], 'cuenta_pagar_factura_fk')
                ->references(['empresa_id', 'id'])->on('facturas_proveedor')->restrictOnDelete();
            $table->foreign(['empresa_id', 'proveedor_id'], 'cuenta_pagar_tercero_fk')
                ->references(['empresa_id', 'id'])->on('terceros')->restrictOnDelete();
        });

        Schema::create('cuenta_por_pagar_cuotas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('cuenta_por_pagar_id');
            $table->unsignedSmallInteger('numero');
            $table->date('fecha_vencimiento');
            $table->decimal('porcentaje', 7, 4)->unsigned();
            $table->decimal('importe', 40, 2)->unsigned();
            $table->decimal('importe_moneda_base', 40, 2)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'cuenta_por_pagar_id', 'numero'], 'cuenta_pagar_cuota_num_unq');
            $table->index(['empresa_id', 'fecha_vencimiento'], 'cuenta_pagar_cuota_venc_idx');
            $table->foreign(['empresa_id', 'cuenta_por_pagar_id'], 'cuenta_pagar_cuota_cuenta_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_por_pagar')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cuenta_por_pagar_cuotas');
        Schema::dropIfExists('cuentas_por_pagar');
        Schema::dropIfExists('factura_proveedor_cuotas');
        Schema::dropIfExists('factura_proveedor_detalles');
        Schema::dropIfExists('facturas_proveedor');
    }
};
