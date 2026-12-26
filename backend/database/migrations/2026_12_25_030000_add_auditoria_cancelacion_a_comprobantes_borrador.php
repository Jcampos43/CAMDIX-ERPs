<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISO = 'contabilidad.comprobantes.borrador.cancelar';

    private const TABLA_CANCELACIONES = 'cancelaciones_comprobantes_contables_borrador';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLA_CANCELACIONES)) {
            Schema::create(self::TABLA_CANCELACIONES, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->unsignedBigInteger('comprobante_contable_borrador_id');
                $table->unsignedBigInteger('usuario_id');
                $table->string('motivo', 500);
                $table->string('clave_idempotencia', 100);
                $table->char('solicitud_hash', 64);
                $table->timestamp('created_at')->useCurrent();

                $table->unique(['empresa_id', 'comprobante_contable_borrador_id'], 'cancelacion_comprobante_borrador_unica_unq');
                $table->unique(['empresa_id', 'clave_idempotencia'], 'cancelacion_comprobante_borrador_idemp_unq');
                $table->foreign('empresa_id', 'cancelacion_comprobante_borrador_empresa_fk')
                    ->references('id')->on('empresas')->restrictOnDelete();
                $table->foreign(['empresa_id', 'comprobante_contable_borrador_id'], 'cancelacion_comprobante_borrador_comprobante_fk')
                    ->references(['empresa_id', 'id'])->on('comprobantes_contables_borrador')->restrictOnDelete();
                $table->foreign('usuario_id', 'cancelacion_comprobante_borrador_usuario_fk')
                    ->references('id')->on('users')->restrictOnDelete();
            });
        } elseif (! Schema::hasColumns(self::TABLA_CANCELACIONES, [
            'id', 'empresa_id', 'comprobante_contable_borrador_id', 'usuario_id', 'motivo',
            'clave_idempotencia', 'solicitud_hash', 'created_at',
        ])) {
            throw new RuntimeException('La tabla existente de cancelaciones preliminares no tiene la estructura esperada.');
        }

        $tables = config('permission.table_names', []);
        $permissionsTable = $tables['permissions'] ?? 'permissions';
        $rolesTable = $tables['roles'] ?? 'roles';
        $rolePermissionsTable = $tables['role_has_permissions'] ?? 'role_has_permissions';
        $roleKey = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $permissionKey = config('permission.column_names.permission_pivot_key') ?: 'permission_id';

        DB::table($permissionsTable)->insertOrIgnore([
            'name' => self::PERMISO,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissionId = DB::table($permissionsTable)->where('name', self::PERMISO)->where('guard_name', 'web')->value('id');
        if ($permissionId === null) {
            // migrate --pretend no ejecuta el insert y, por tanto, no puede devolver el ID.
            if (DB::connection()->pretending()) {
                return;
            }

            throw new RuntimeException('No se pudo crear el permiso de cancelacion de borradores contables.');
        }

        $roleIds = DB::table($rolesTable)
            ->where('guard_name', 'web')
            ->whereIn('codigo_sistema', ['administrador', 'gerente', 'contabilidad'])
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            DB::table($rolePermissionsTable)->insertOrIgnore([
                $roleKey => $roleId,
                $permissionKey => $permissionId,
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cancelaciones_comprobantes_contables_borrador')
            && DB::table('cancelaciones_comprobantes_contables_borrador')->exists()) {
            throw new RuntimeException('No se puede revertir: las cancelaciones de borradores contables deben conservarse.');
        }

        Schema::dropIfExists('cancelaciones_comprobantes_contables_borrador');

        // Permisos y asignaciones pueden estar en uso; se conservan al revertir.
    }
};
