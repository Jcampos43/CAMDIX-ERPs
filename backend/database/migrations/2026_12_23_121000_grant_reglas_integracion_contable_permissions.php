<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const ROLE_GRANTS = [
        'administrador' => ['contabilidad.reglas_integracion.ver', 'contabilidad.reglas_integracion.gestionar'],
        'gerente' => ['contabilidad.reglas_integracion.ver', 'contabilidad.reglas_integracion.gestionar'],
        'contabilidad' => ['contabilidad.reglas_integracion.ver', 'contabilidad.reglas_integracion.gestionar'],
        'supervisor' => ['contabilidad.reglas_integracion.ver'],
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

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Los permisos y asignaciones pueden haberse utilizado; no se revocan automáticamente.
    }
};
