<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISOS_POR_ROL = [
        'inventario.cierres.ver' => ['administrador', 'gerente', 'supervisor', 'almacenero'],
        'inventario.cierres.cerrar' => ['administrador', 'gerente', 'supervisor'],
        'inventario.cierres.reabrir' => ['administrador', 'gerente'],
    ];

    public function up(): void
    {
        $tablas = config('permission.table_names');
        $tablaPermisos = $tablas['permissions'] ?? 'permissions';
        $tablaRoles = $tablas['roles'] ?? 'roles';
        $tablaRolPermiso = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';

        foreach (self::PERMISOS_POR_ROL as $nombre => $codigosRoles) {
            DB::table($tablaPermisos)->insertOrIgnore([
                'name' => $nombre,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $permisoId = DB::table($tablaPermisos)
                ->where('name', $nombre)
                ->where('guard_name', 'web')
                ->value('id');

            $roles = DB::table($tablaRoles)
                ->where('guard_name', 'web')
                ->whereIn('codigo_sistema', $codigosRoles)
                ->pluck('id');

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
        // Los permisos y asignaciones existentes no se eliminan al revertir el despliegue.
    }
};
