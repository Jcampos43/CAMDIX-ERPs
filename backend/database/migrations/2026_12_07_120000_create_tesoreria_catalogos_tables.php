<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cajas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->string('codigo', 30);
            $table->string('nombre', 120);
            $table->char('moneda', 3);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'codigo'], 'caja_empresa_codigo_unq');
            $table->unique(['empresa_id', 'id'], 'caja_empresa_id_unq');
            $table->index(['empresa_id', 'activo'], 'caja_empresa_activo_idx');
            $table->foreign('empresa_id', 'caja_empresa_fk')
                ->references('id')->on('empresas')->cascadeOnDelete();
        });

        Schema::create('cuentas_bancarias', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->string('codigo', 30);
            $table->string('nombre', 120);
            $table->string('entidad_financiera', 120);
            $table->char('moneda', 3);
            $table->char('ultimos_cuatro', 4)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'codigo'], 'cuenta_bancaria_empresa_codigo_unq');
            $table->unique(['empresa_id', 'id'], 'cuenta_bancaria_empresa_id_unq');
            $table->index(['empresa_id', 'activo'], 'cuenta_bancaria_empresa_activo_idx');
            $table->foreign('empresa_id', 'cuenta_bancaria_empresa_fk')
                ->references('id')->on('empresas')->cascadeOnDelete();
        });

        Schema::create('medios_pago', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->string('codigo', 30);
            $table->string('nombre', 100);
            $table->string('tipo', 24);
            $table->text('descripcion')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'codigo'], 'medio_pago_empresa_codigo_unq');
            $table->unique(['empresa_id', 'id'], 'medio_pago_empresa_id_unq');
            $table->index(['empresa_id', 'activo'], 'medio_pago_empresa_activo_idx');
            $table->foreign('empresa_id', 'medio_pago_empresa_fk')
                ->references('id')->on('empresas')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medios_pago');
        Schema::dropIfExists('cuentas_bancarias');
        Schema::dropIfExists('cajas');
    }
};
