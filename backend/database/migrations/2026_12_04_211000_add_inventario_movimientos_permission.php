<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISO = 'inventario.movimientos.registrar';

    public function up(): void
    {
        $tablas = config('permission.table_names');
        $tablaPermisos = $tablas['permissions'] ?? 'permissions';
        $tablaRoles = $tablas['roles'] ?? 'roles';
        $tablaRolPermiso = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';

        DB::table($tablaPermisos)->insertOrIgnore([
            'name' => self::PERMISO,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permisoId = DB::table($tablaPermisos)
            ->where('name', self::PERMISO)
            ->where('guard_name', 'web')
            ->value('id');

        $roles = DB::table($tablaRoles)
            ->where('guard_name', 'web')
            ->whereIn('codigo_sistema', ['administrador', 'gerente'])
            ->pluck('id');

        foreach ($roles as $rolId) {
            DB::table($tablaRolPermiso)->insertOrIgnore([
                $columnaRol => $rolId,
                $columnaPermiso => $permisoId,
            ]);
        }
    }

    public function down(): void
    {
        $tablas = config('permission.table_names');
        $tablaPermisos = $tablas['permissions'] ?? 'permissions';
        $tablaRoles = $tablas['roles'] ?? 'roles';
        $tablaRolPermiso = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $tablaPermisosDirectos = $tablas['model_has_permissions'] ?? 'model_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';
        $idsRolesSistema = DB::table($tablaRoles)
            ->where('guard_name', 'web')
            ->whereIn('codigo_sistema', ['administrador', 'gerente'])
            ->pluck('id');
        $permisoIds = DB::table($tablaPermisos)
            ->where('name', self::PERMISO)
            ->where('guard_name', 'web')
            ->pluck('id');

        DB::table($tablaRolPermiso)
            ->whereIn($columnaRol, $idsRolesSistema)
            ->whereIn($columnaPermiso, $permisoIds)
            ->delete();

        foreach ($permisoIds as $permisoId) {
            $asignadoARol = DB::table($tablaRolPermiso)->where($columnaPermiso, $permisoId)->exists();
            $asignadoDirectamente = DB::table($tablaPermisosDirectos)->where($columnaPermiso, $permisoId)->exists();

            if (! $asignadoARol && ! $asignadoDirectamente) {
                DB::table($tablaPermisos)->where('id', $permisoId)->delete();
            }
        }
    }
};
