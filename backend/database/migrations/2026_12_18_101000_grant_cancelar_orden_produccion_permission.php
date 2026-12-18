<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $tablas = config('permission.table_names');
        $tablaPermisos = $tablas['permissions'] ?? 'permissions';
        $tablaRoles = $tablas['roles'] ?? 'roles';
        $tablaRolPermiso = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';

        DB::table($tablaPermisos)->insertOrIgnore([
            'name' => 'fabricacion.ordenes.cancelar',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $asignaciones = DB::table($tablaRoles.' as roles')
            ->crossJoin($tablaPermisos.' as permisos')
            ->where('roles.guard_name', 'web')
            ->whereIn('roles.codigo_sistema', ['administrador', 'gerente'])
            ->where('permisos.name', 'fabricacion.ordenes.cancelar')
            ->where('permisos.guard_name', 'web')
            ->select('roles.id', 'permisos.id');

        DB::table($tablaRolPermiso)->insertOrIgnoreUsing(
            [$columnaRol, $columnaPermiso],
            $asignaciones,
        );
    }

    public function down(): void
    {
        // Permisos y asignaciones pueden estar en uso; se conservan al revertir.
    }
};
