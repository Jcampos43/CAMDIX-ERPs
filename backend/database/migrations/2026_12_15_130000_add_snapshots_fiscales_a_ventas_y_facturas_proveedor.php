<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cotizacion_venta_detalles', function (Blueprint $table): void {
            $table->string('codigo_unidad_sunat', 10)->nullable()->after('simbolo_unidad');
        });

        Schema::table('pedido_venta_detalles', function (Blueprint $table): void {
            $table->string('codigo_unidad_sunat', 10)->nullable()->after('simbolo_unidad');
        });

        Schema::table('documentos_financieros_venta', function (Blueprint $table): void {
            $table->string('emisor_tipo_documento', 2)->nullable()->after('tercero_id');
            $table->string('emisor_numero_documento', 20)->nullable()->after('emisor_tipo_documento');
            $table->string('emisor_razon_social', 200)->nullable()->after('emisor_numero_documento');
            $table->string('emisor_direccion')->nullable()->after('emisor_razon_social');
            $table->string('receptor_tipo_documento', 2)->nullable()->after('emisor_direccion');
            $table->string('receptor_numero_documento', 20)->nullable()->after('receptor_tipo_documento');
            $table->string('receptor_razon_social', 200)->nullable()->after('receptor_numero_documento');
            $table->string('receptor_direccion')->nullable()->after('receptor_razon_social');
        });

        Schema::table('documento_financiero_venta_detalles', function (Blueprint $table): void {
            $table->string('codigo_unidad_sunat', 10)->nullable()->after('simbolo_unidad');
        });

        Schema::table('facturas_proveedor', function (Blueprint $table): void {
            $table->string('proveedor_tipo_documento', 2)->nullable()->after('proveedor_id');
            $table->string('proveedor_numero_documento', 20)->nullable()->after('proveedor_tipo_documento');
            $table->string('proveedor_razon_social', 200)->nullable()->after('proveedor_numero_documento');
            $table->string('proveedor_direccion')->nullable()->after('proveedor_razon_social');
        });
    }

    public function down(): void
    {
        Schema::table('facturas_proveedor', function (Blueprint $table): void {
            $table->dropColumn([
                'proveedor_tipo_documento',
                'proveedor_numero_documento',
                'proveedor_razon_social',
                'proveedor_direccion',
            ]);
        });

        Schema::table('documento_financiero_venta_detalles', function (Blueprint $table): void {
            $table->dropColumn('codigo_unidad_sunat');
        });

        Schema::table('documentos_financieros_venta', function (Blueprint $table): void {
            $table->dropColumn([
                'emisor_tipo_documento',
                'emisor_numero_documento',
                'emisor_razon_social',
                'emisor_direccion',
                'receptor_tipo_documento',
                'receptor_numero_documento',
                'receptor_razon_social',
                'receptor_direccion',
            ]);
        });

        Schema::table('pedido_venta_detalles', function (Blueprint $table): void {
            $table->dropColumn('codigo_unidad_sunat');
        });

        Schema::table('cotizacion_venta_detalles', function (Blueprint $table): void {
            $table->dropColumn('codigo_unidad_sunat');
        });
    }
};
