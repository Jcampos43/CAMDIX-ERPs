<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISOS_POR_ROL = [
        'administrador' => ['fabricacion.formulas.ver', 'fabricacion.formulas.gestionar'],
        'gerente' => ['fabricacion.formulas.ver', 'fabricacion.formulas.gestionar'],
        'supervisor' => ['fabricacion.formulas.ver'],
    ];

    public function up(): void
    {
        $tablas = config('permission.table_names');
        $tablaPermisos = $tablas['permissions'] ?? 'permissions';
        $tablaRoles = $tablas['roles'] ?? 'roles';
        $tablaRolPermiso = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';

        foreach (array_unique(array_merge(...array_values(self::PERMISOS_POR_ROL))) as $nombre) {
            DB::table($tablaPermisos)->insertOrIgnore([
                'name' => $nombre,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $idsPermisos = DB::table($tablaPermisos)
            ->where('guard_name', 'web')
            ->whereIn('name', array_unique(array_merge(...array_values(self::PERMISOS_POR_ROL))))
            ->pluck('id', 'name');

        foreach (self::PERMISOS_POR_ROL as $codigoRol => $permisos) {
            $idsRoles = DB::table($tablaRoles)
                ->where('guard_name', 'web')
                ->where('codigo_sistema', $codigoRol)
                ->pluck('id');

            foreach ($idsRoles as $idRol) {
                foreach ($permisos as $nombrePermiso) {
                    DB::table($tablaRolPermiso)->insertOrIgnore([
                        $columnaRol => $idRol,
                        $columnaPermiso => $idsPermisos[$nombrePermiso],
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Los permisos y grants pueden haberse usado; no se retiran automaticamente.
    }
};
