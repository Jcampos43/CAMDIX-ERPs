<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISOS_POR_ROL = [
        'inventario.reservas.crear' => ['administrador', 'gerente', 'supervisor', 'almacenero'],
        'inventario.reservas.liberar' => ['administrador', 'gerente', 'supervisor'],
    ];

    public function up(): void
    {
        $tablas = config('permission.table_names');
        $tablaPermisos = $tablas['permissions'] ?? 'permissions';
        $tablaRoles = $tablas['roles'] ?? 'roles';
        $tablaRolPermiso = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';

        foreach (self::PERMISOS_POR_ROL as $permiso => $codigosRol) {
            DB::table($tablaPermisos)->insertOrIgnore([
                'name' => $permiso,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $permisoId = DB::table($tablaPermisos)->where('name', $permiso)->where('guard_name', 'web')->value('id');
            $roles = DB::table($tablaRoles)->where('guard_name', 'web')->whereIn('codigo_sistema', $codigosRol)->pluck('id');

            foreach ($roles as $rolId) {
                DB::table($tablaRolPermiso)->insertOrIgnore([
                    $columnaRol => $rolId,
                    $columnaPermiso => $permisoId,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Se conservan los permisos y asignaciones que podrían estar en uso.
    }
};
