<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ROLE_GRANTS = [
        'administrador' => [
            'contabilidad.cuentas.ver', 'contabilidad.cuentas.gestionar',
            'contabilidad.periodos.ver', 'contabilidad.periodos.gestionar',
            'contabilidad.comprobantes.ver', 'contabilidad.comprobantes.borrador.crear', 'contabilidad.comprobantes.borrador.editar',
        ],
        'gerente' => [
            'contabilidad.cuentas.ver', 'contabilidad.cuentas.gestionar',
            'contabilidad.periodos.ver', 'contabilidad.periodos.gestionar',
            'contabilidad.comprobantes.ver', 'contabilidad.comprobantes.borrador.crear', 'contabilidad.comprobantes.borrador.editar',
        ],
        'contabilidad' => [
            'contabilidad.cuentas.ver', 'contabilidad.cuentas.gestionar',
            'contabilidad.periodos.ver', 'contabilidad.comprobantes.ver',
            'contabilidad.comprobantes.borrador.crear', 'contabilidad.comprobantes.borrador.editar',
        ],
        'supervisor' => [
            'contabilidad.cuentas.ver', 'contabilidad.periodos.ver', 'contabilidad.comprobantes.ver',
        ],
    ];

    public function up(): void
    {
        $tables = config('permission.table_names');
        $permissionsTable = $tables['permissions'] ?? 'permissions';
        $rolesTable = $tables['roles'] ?? 'roles';
        $rolePermissionsTable = $tables['role_has_permissions'] ?? 'role_has_permissions';
        $roleKey = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $permissionKey = config('permission.column_names.permission_pivot_key') ?: 'permission_id';
        $names = array_values(array_unique(array_merge(...array_values(self::ROLE_GRANTS))));

        foreach ($names as $name) {
            DB::table($permissionsTable)->insertOrIgnore([
                'name' => $name,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $permissionIds = DB::table($permissionsTable)->where('guard_name', 'web')->whereIn('name', $names)->pluck('id', 'name');
        foreach (self::ROLE_GRANTS as $roleCode => $permissions) {
            $roleIds = DB::table($rolesTable)->where('guard_name', 'web')->where('codigo_sistema', $roleCode)->pluck('id');
            foreach ($roleIds as $roleId) {
                foreach ($permissions as $permission) {
                    DB::table($rolePermissionsTable)->insertOrIgnore([
                        $roleKey => $roleId,
                        $permissionKey => $permissionIds[$permission],
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Permisos y grants pueden estar en uso; no se eliminan automáticamente.
    }
};
