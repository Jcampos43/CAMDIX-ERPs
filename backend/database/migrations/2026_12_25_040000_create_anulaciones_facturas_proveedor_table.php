<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anulaciones_facturas_proveedor', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('factura_proveedor_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('motivo', 500);
            $table->uuid('clave_idempotencia');
            $table->char('huella_solicitud', 64);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['empresa_id', 'factura_proveedor_id'], 'anulacion_factura_empresa_factura_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'anulacion_factura_empresa_clave_unq');
            $table->index(['empresa_id', 'created_at'], 'anulacion_factura_empresa_fecha_idx');
            $table->foreign('empresa_id', 'anulacion_factura_empresa_fk')
                ->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'factura_proveedor_id'], 'anulacion_factura_factura_fk')
                ->references(['empresa_id', 'id'])->on('facturas_proveedor')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'anulacion_factura_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anulaciones_facturas_proveedor');
    }
};
