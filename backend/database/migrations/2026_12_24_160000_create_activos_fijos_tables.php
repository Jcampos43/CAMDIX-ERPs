<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Las FK compuestas impiden enlazar una ubicación de otra empresa. La
        // PK de sucursales no basta para que SQLite/MariaDB acepten (empresa_id,id).
        Schema::table('sucursales', function (Blueprint $table): void {
            $table->unique(['empresa_id', 'id'], 'sucursal_empresa_id_unq');
        });

        Schema::create('activos_fijos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->string('codigo', 50);
            $table->string('nombre', 180);
            $table->string('descripcion', 500)->nullable();
            $table->string('categoria', 100);
            $table->date('fecha_adquisicion');
            $table->char('moneda', 3)->default('PEN');
            $table->decimal('valor_adquisicion', 20, 2);
            $table->string('estado', 20)->default('activo');
            $table->unsignedBigInteger('sucursal_id')->nullable();
            $table->unsignedBigInteger('almacen_id')->nullable();
            $table->date('fecha_baja')->nullable();
            $table->string('motivo_baja', 500)->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'activos_fijos_empresa_id_unq');
            $table->unique(['empresa_id', 'codigo'], 'activos_fijos_empresa_codigo_unq');
            $table->index(['empresa_id', 'estado', 'nombre'], 'activos_fijos_empresa_estado_nombre_idx');
            $table->foreign('empresa_id', 'activos_fijos_empresa_fk')->references('id')->on('empresas')->restrictOnDelete();
            $table->foreign(['empresa_id', 'sucursal_id'], 'activos_fijos_sucursal_empresa_fk')
                ->references(['empresa_id', 'id'])->on('sucursales')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_id'], 'activos_fijos_almacen_empresa_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
        });

        Schema::create('politicas_depreciacion_activos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('activo_fijo_id');
            $table->unsignedSmallInteger('version');
            $table->string('metodo', 30);
            $table->unsignedSmallInteger('vida_util_meses')->default(0);
            $table->decimal('valor_residual', 20, 2)->default(0);
            $table->string('inicio_periodo', 20)->default('mes_siguiente');
            $table->date('vigente_desde');
            $table->unsignedBigInteger('usuario_id');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['empresa_id', 'activo_fijo_id', 'version'], 'politica_activo_empresa_version_unq');
            $table->index(['empresa_id', 'activo_fijo_id', 'vigente_desde'], 'politica_activo_empresa_fecha_idx');
            $table->foreign(['empresa_id', 'activo_fijo_id'], 'politica_activo_empresa_fk')
                ->references(['empresa_id', 'id'])->on('activos_fijos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'politica_activo_usuario_empresa_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('movimientos_activos_fijos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('activo_fijo_id');
            $table->string('tipo', 30);
            $table->date('fecha');
            $table->unsignedBigInteger('sucursal_origen_id')->nullable();
            $table->unsignedBigInteger('almacen_origen_id')->nullable();
            $table->unsignedBigInteger('sucursal_destino_id')->nullable();
            $table->unsignedBigInteger('almacen_destino_id')->nullable();
            $table->string('motivo', 500)->nullable();
            $table->string('clave_idempotencia', 80)->nullable();
            $table->char('solicitud_hash', 64)->nullable();
            $table->unsignedBigInteger('movimiento_origen_id')->nullable();
            $table->unsignedBigInteger('usuario_id');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['empresa_id', 'id'], 'mov_act_fijo_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'mov_act_fijo_empresa_idempotencia_unq');
            $table->index(['empresa_id', 'activo_fijo_id', 'fecha', 'id'], 'mov_act_fijo_historial_idx');
            $table->foreign(['empresa_id', 'activo_fijo_id'], 'mov_act_fijo_empresa_fk')
                ->references(['empresa_id', 'id'])->on('activos_fijos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'sucursal_origen_id'], 'mov_act_fijo_suc_origen_fk')
                ->references(['empresa_id', 'id'])->on('sucursales')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_origen_id'], 'mov_act_fijo_alm_origen_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'sucursal_destino_id'], 'mov_act_fijo_suc_destino_fk')
                ->references(['empresa_id', 'id'])->on('sucursales')->restrictOnDelete();
            $table->foreign(['empresa_id', 'almacen_destino_id'], 'mov_act_fijo_alm_destino_fk')
                ->references(['empresa_id', 'id'])->on('almacenes')->restrictOnDelete();
            $table->foreign(['empresa_id', 'movimiento_origen_id'], 'mov_act_fijo_reversa_fk')
                ->references(['empresa_id', 'id'])->on('movimientos_activos_fijos')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'mov_act_fijo_usuario_empresa_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['movimientos_activos_fijos', 'politicas_depreciacion_activos', 'activos_fijos'] as $tabla) {
            if (Schema::hasTable($tabla) && DB::table($tabla)->exists()) {
                throw new RuntimeException('No se pueden retirar tablas de activos fijos con historial existente.');
            }
        }

        Schema::dropIfExists('movimientos_activos_fijos');
        Schema::dropIfExists('politicas_depreciacion_activos');
        Schema::dropIfExists('activos_fijos');
        Schema::table('sucursales', function (Blueprint $table): void {
            $table->dropUnique('sucursal_empresa_id_unq');
        });
    }
};
