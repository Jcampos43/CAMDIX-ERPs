<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const ROLES_Y_PERMISOS = [
        'administrador' => ['compras.importaciones.ver', 'compras.importaciones.gestionar'],
        'gerente' => ['compras.importaciones.ver', 'compras.importaciones.gestionar'],
        'supervisor' => ['compras.importaciones.ver'],
        'almacenero' => ['compras.importaciones.ver'],
        'compras' => ['compras.importaciones.ver', 'compras.importaciones.gestionar'],
        'contabilidad' => ['compras.importaciones.ver'],
        'consulta' => ['compras.importaciones.ver'],
    ];

    public function up(): void
    {
        $tablas = config('permission.table_names');
        $tablaPermisos = $tablas['permissions'] ?? 'permissions';
        $tablaRoles = $tablas['roles'] ?? 'roles';
        $tablaRolPermiso = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';
        $nombres = collect(self::ROLES_Y_PERMISOS)->flatten()->unique()->values();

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

        foreach (self::ROLES_Y_PERMISOS as $codigoRol => $permisos) {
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
        // No se retiran permisos ni asignaciones que podrían haber sido concedidos y usados por una empresa.
    }
};
