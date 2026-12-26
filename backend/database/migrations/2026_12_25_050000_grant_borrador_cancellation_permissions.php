<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const ROLE_GRANTS = [
        'administrador' => [
            'compras.facturas.anular',
            'contabilidad.comprobantes.borrador.cancelar',
        ],
        'contabilidad' => ['contabilidad.comprobantes.borrador.cancelar'],
    ];

    public function up(): void
    {
        $tablas = config('permission.table_names');
        $tablaPermisos = $tablas['permissions'] ?? 'permissions';
        $tablaRoles = $tablas['roles'] ?? 'roles';
        $tablaAsignaciones = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';
        $nombres = array_values(array_unique(array_merge(...array_values(self::ROLE_GRANTS))));

        foreach ($nombres as $nombre) {
            DB::table($tablaPermisos)->insertOrIgnore([
                'name' => $nombre,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $idsPermisos = DB::table($tablaPermisos)
            ->where('guard_name', 'web')
            ->whereIn('name', $nombres)
            ->pluck('id', 'name');

        foreach (self::ROLE_GRANTS as $codigoRol => $permisos) {
            $idsRoles = DB::table($tablaRoles)
                ->where('guard_name', 'web')
                ->where('codigo_sistema', $codigoRol)
                ->pluck('id');

            foreach ($idsRoles as $idRol) {
                foreach ($permisos as $nombrePermiso) {
                    DB::table($tablaAsignaciones)->insertOrIgnore([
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
        // Grants may already be in use; rolling back does not revoke permissions.
    }
};
