<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ROLES_CONCILIACION = ['administrador', 'gerente', 'contabilidad'];

    public function up(): void
    {
        Schema::create('extractos_bancarios', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('cuenta_bancaria_id');
            $table->unsignedBigInteger('usuario_registra_id');
            $table->unsignedBigInteger('usuario_cierra_id')->nullable();
            $table->date('fecha_desde');
            $table->date('fecha_hasta');
            $table->char('moneda', 3);
            $table->decimal('saldo_inicial', 40, 2)->unsigned();
            $table->decimal('saldo_final', 40, 2)->unsigned();
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->dateTime('cerrado_at')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'extracto_bancario_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'extracto_bancario_idempotencia_unq');
            $table->index(['empresa_id', 'cuenta_bancaria_id', 'fecha_desde', 'fecha_hasta'], 'extracto_bancario_cuenta_fechas_idx');
            $table->foreign(['empresa_id', 'cuenta_bancaria_id'], 'extracto_bancario_cuenta_fk')
                ->references(['empresa_id', 'id'])->on('cuentas_bancarias')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_registra_id'], 'extracto_bancario_registra_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_cierra_id'], 'extracto_bancario_cierra_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        Schema::create('lineas_extracto_bancario', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('extracto_bancario_id');
            $table->unsignedInteger('numero_linea');
            $table->date('fecha');
            $table->string('referencia', 120)->nullable();
            $table->string('descripcion', 250)->nullable();
            $table->string('sentido', 8);
            $table->decimal('importe', 40, 2)->unsigned();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'linea_extracto_empresa_id_unq');
            $table->unique(['empresa_id', 'extracto_bancario_id', 'id'], 'linea_extracto_empresa_extracto_id_unq');
            $table->unique(['empresa_id', 'extracto_bancario_id', 'numero_linea'], 'linea_extracto_numero_unq');
            $table->foreign(['empresa_id', 'extracto_bancario_id'], 'linea_extracto_cabecera_fk')
                ->references(['empresa_id', 'id'])->on('extractos_bancarios')->restrictOnDelete();
        });

        Schema::create('conciliaciones_bancarias', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('extracto_bancario_id');
            $table->unsignedBigInteger('linea_extracto_bancario_id');
            $table->unsignedBigInteger('movimiento_tesoreria_id');
            $table->unsignedBigInteger('usuario_id');
            $table->string('evento', 12);
            $table->string('clave_idempotencia', 100);
            $table->char('solicitud_hash', 64);
            $table->string('motivo', 500)->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'id'], 'conciliacion_bancaria_empresa_id_unq');
            $table->unique(['empresa_id', 'clave_idempotencia'], 'conciliacion_bancaria_idempotencia_unq');
            $table->index(['empresa_id', 'extracto_bancario_id', 'linea_extracto_bancario_id', 'id'], 'conciliacion_bancaria_linea_evento_idx');
            $table->index(['empresa_id', 'movimiento_tesoreria_id', 'id'], 'conciliacion_bancaria_movimiento_evento_idx');
            $table->foreign(['empresa_id', 'extracto_bancario_id'], 'conciliacion_bancaria_extracto_fk')
                ->references(['empresa_id', 'id'])->on('extractos_bancarios')->restrictOnDelete();
            $table->foreign(['empresa_id', 'extracto_bancario_id', 'linea_extracto_bancario_id'], 'conciliacion_bancaria_linea_fk')
                ->references(['empresa_id', 'extracto_bancario_id', 'id'])->on('lineas_extracto_bancario')->restrictOnDelete();
            $table->foreign(['empresa_id', 'movimiento_tesoreria_id'], 'conciliacion_bancaria_movimiento_fk')
                ->references(['empresa_id', 'id'])->on('movimientos_tesoreria')->restrictOnDelete();
            $table->foreign(['empresa_id', 'usuario_id'], 'conciliacion_bancaria_usuario_fk')
                ->references(['empresa_id', 'user_id'])->on('empresa_usuario')->restrictOnDelete();
        });

        $this->aprovisionarPermiso();
    }

    private function aprovisionarPermiso(): void
    {
        $tablas = config('permission.table_names');
        $tablaPermisos = $tablas['permissions'] ?? 'permissions';
        $tablaRoles = $tablas['roles'] ?? 'roles';
        $tablaRolPermiso = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';

        DB::table($tablaPermisos)->insertOrIgnore([
            'name' => 'bancos.conciliar',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permisoId = DB::table($tablaPermisos)->where('name', 'bancos.conciliar')->where('guard_name', 'web')->value('id');
        foreach (DB::table($tablaRoles)->where('guard_name', 'web')->whereIn('codigo_sistema', self::ROLES_CONCILIACION)->get(['id']) as $rol) {
            DB::table($tablaRolPermiso)->insertOrIgnore([
                $columnaRol => $rol->id,
                $columnaPermiso => $permisoId,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('conciliaciones_bancarias');
        Schema::dropIfExists('lineas_extracto_bancario');
        Schema::dropIfExists('extractos_bancarios');

        // El permiso y sus grants son compartidos; no se retiran automáticamente.
    }
};
