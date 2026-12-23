<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cuentas_contables', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->string('codigo', 50);
            $table->string('nombre', 160);
            $table->text('descripcion')->nullable();
            $table->boolean('activo')->default(true);
            $table->unsignedBigInteger('usuario_crea_id');
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'cuentas_contables_empresa_id_unq');
            $table->unique(['empresa_id', 'codigo'], 'cuentas_contables_empresa_codigo_unq');
            $table->index(['empresa_id', 'activo', 'codigo'], 'cuentas_contables_empresa_activo_idx');
            $table->foreign('empresa_id', 'cuentas_contables_empresa_fk')->references('id')->on('empresas')->cascadeOnDelete();
            $table->foreign('usuario_crea_id', 'cuentas_contables_usuario_fk')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('periodos_contables', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedSmallInteger('anio');
            $table->unsignedTinyInteger('mes');
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->string('estado', 16)->default('abierto');
            $table->unsignedBigInteger('usuario_crea_id');
            $table->unsignedBigInteger('usuario_cierra_id')->nullable();
            $table->timestamp('cerrado_en')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'periodos_contables_empresa_id_unq');
            $table->unique(['empresa_id', 'anio', 'mes'], 'periodos_contables_empresa_anio_mes_unq');
            $table->index(['empresa_id', 'estado', 'fecha_inicio'], 'periodos_contables_empresa_estado_idx');
            $table->foreign('empresa_id', 'periodos_contables_empresa_fk')->references('id')->on('empresas')->cascadeOnDelete();
            $table->foreign('usuario_crea_id', 'periodos_contables_usuario_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('usuario_cierra_id', 'periodos_contables_cerrador_fk')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('comprobantes_contables_borrador', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('periodo_contable_id');
            $table->date('fecha');
            $table->char('codigo_moneda', 3);
            $table->text('glosa');
            $table->string('estado', 16)->default('borrador');
            $table->string('clave_idempotencia', 100);
            $table->char('hash_solicitud', 64);
            $table->unsignedBigInteger('usuario_crea_id');
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'comprobantes_contables_borrador_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'comprobantes_contables_borrador_idem_unq');
            $table->index(['empresa_id', 'periodo_contable_id', 'fecha'], 'comprobantes_contables_borrador_periodo_idx');
            $table->foreign(['empresa_id', 'periodo_contable_id'], 'comprobantes_contables_borrador_periodo_fk')
                ->references(['empresa_id', 'id'])->on('periodos_contables')->restrictOnDelete();
            $table->foreign('usuario_crea_id', 'comprobantes_contables_borrador_usuario_fk')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('comprobante_contable_borrador_lineas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('comprobante_contable_borrador_id');
            $table->unsignedBigInteger('cuenta_contable_id');
            $table->unsignedSmallInteger('numero_linea');
            $table->string('glosa', 255)->nullable();
            $table->decimal('debe', 18, 2)->default(0);
            $table->decimal('haber', 18, 2)->default(0);
            $table->timestamps();

            $table->unique(['empresa_id', 'comprobante_contable_borrador_id', 'numero_linea'], 'comprobante_borrador_linea_numero_unq');
            $table->index(['empresa_id', 'cuenta_contable_id'], 'comprobante_borrador_linea_cuenta_idx');
            $table->foreign(['empresa_id', 'comprobante_contable_borrador_id'], 'comprobante_borrador_linea_comprobante_fk')
                ->references(['empresa_id', 'id'])->on('comprobantes_contables_borrador')->cascadeOnDelete();
            $table->foreign(['empresa_id', 'cuenta_contable_id'], 'comprobante_borrador_linea_cuenta_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_contables')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['comprobante_contable_borrador_lineas', 'comprobantes_contables_borrador', 'periodos_contables', 'cuentas_contables'] as $tabla) {
            if (Schema::hasTable($tabla) && DB::table($tabla)->exists()) {
                throw new RuntimeException('No se pueden retirar estructuras contables preliminares que ya contienen historial.');
            }
        }

        Schema::dropIfExists('comprobante_contable_borrador_lineas');
        Schema::dropIfExists('comprobantes_contables_borrador');
        Schema::dropIfExists('periodos_contables');
        Schema::dropIfExists('cuentas_contables');
    }
};
