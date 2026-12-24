<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const ROLE_GRANTS = [
        'administrador' => [
            'activos_fijos.ver', 'activos_fijos.crear', 'activos_fijos.editar', 'activos_fijos.transferir',
            'activos_fijos.dar_baja', 'activos_fijos.gestionar_depreciacion', 'activos_fijos.simular_depreciacion',
        ],
        'gerente' => [
            'activos_fijos.ver', 'activos_fijos.crear', 'activos_fijos.editar', 'activos_fijos.transferir',
            'activos_fijos.dar_baja', 'activos_fijos.simular_depreciacion',
        ],
        'supervisor' => ['activos_fijos.ver'],
        'contabilidad' => ['activos_fijos.ver', 'activos_fijos.gestionar_depreciacion', 'activos_fijos.simular_depreciacion'],
        'consulta' => ['activos_fijos.ver'],
    ];

    public function up(): void
    {
        $tablas = config('permission.table_names');
        $permisos = $tablas['permissions'] ?? 'permissions';
        $roles = $tablas['roles'] ?? 'roles';
        $pivot = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';
        $nombres = array_values(array_unique(array_merge(...array_values(self::ROLE_GRANTS))));

        foreach ($nombres as $nombre) {
            DB::table($permisos)->insertOrIgnore([
                'name' => $nombre,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $idsPermisos = DB::table($permisos)
            ->where('guard_name', 'web')
            ->whereIn('name', $nombres)
            ->pluck('id', 'name');

        foreach (self::ROLE_GRANTS as $codigoRol => $permisosRol) {
            $idsRoles = DB::table($roles)
                ->where('guard_name', 'web')
                ->where('codigo_sistema', $codigoRol)
                ->pluck('id');

            foreach ($idsRoles as $idRol) {
                foreach ($permisosRol as $nombrePermiso) {
                    DB::table($pivot)->insertOrIgnore([
                        $columnaRol => $idRol,
                        $columnaPermiso => $idsPermisos[$nombrePermiso],
                    ]);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Los permisos pueden estar asignados o utilizados; no se revocan automáticamente.
    }
};
