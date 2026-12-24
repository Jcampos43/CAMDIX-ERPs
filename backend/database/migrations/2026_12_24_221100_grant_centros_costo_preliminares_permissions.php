<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const GRANTS = [
        'administrador' => ['contabilidad.centros_costo.ver', 'contabilidad.centros_costo.gestionar'],
        'gerente' => ['contabilidad.centros_costo.ver', 'contabilidad.centros_costo.gestionar'],
        'supervisor' => ['contabilidad.centros_costo.ver'],
        'contabilidad' => ['contabilidad.centros_costo.ver', 'contabilidad.centros_costo.gestionar'],
    ];

    public function up(): void
    {
        $tablas = config('permission.table_names');
        $permisosTabla = $tablas['permissions'] ?? 'permissions';
        $rolesTabla = $tablas['roles'] ?? 'roles';
        $pivotTabla = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $roleKey = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $permissionKey = config('permission.column_names.permission_pivot_key') ?: 'permission_id';
        $nombres = array_values(array_unique(array_merge(...array_values(self::GRANTS))));

        foreach ($nombres as $nombre) {
            DB::table($permisosTabla)->insertOrIgnore([
                'name' => $nombre, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $idsPermisos = DB::table($permisosTabla)->where('guard_name', 'web')->whereIn('name', $nombres)->pluck('id', 'name');
        foreach (self::GRANTS as $codigoRol => $permisos) {
            $idsRoles = DB::table($rolesTabla)->where('guard_name', 'web')->where('codigo_sistema', $codigoRol)->pluck('id');
            foreach ($idsRoles as $idRol) {
                foreach ($permisos as $permiso) {
                    DB::table($pivotTabla)->insertOrIgnore([
                        $roleKey => $idRol,
                        $permissionKey => $idsPermisos[$permiso],
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Los permisos o grants pueden estar en uso; no se eliminan automáticamente.
    }
};
