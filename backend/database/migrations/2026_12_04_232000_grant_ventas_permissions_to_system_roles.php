<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ROLES_Y_PERMISOS = [
        'administrador' => [
            'ventas.ver', 'ventas.crear', 'ventas.editar', 'ventas.aprobar', 'ventas.despachar', 'ventas.anular',
        ],
        'gerente' => [
            'ventas.ver', 'ventas.crear', 'ventas.editar', 'ventas.aprobar', 'ventas.despachar', 'ventas.anular',
        ],
        'supervisor' => [
            'ventas.ver', 'ventas.aprobar', 'ventas.anular',
        ],
        'vendedor' => [
            'ventas.ver', 'ventas.crear', 'ventas.editar',
        ],
        'almacenero' => [
            'ventas.ver', 'ventas.despachar',
        ],
        'contabilidad' => [
            'ventas.ver',
        ],
        'consulta' => [
            'ventas.ver',
        ],
    ];

    public function up(): void
    {
        $tablas = config('permission.table_names');
        $tablaPermisos = $tablas['permissions'] ?? 'permissions';
        $tablaRoles = $tablas['roles'] ?? 'roles';
        $tablaRolPermiso = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';
        $nombresPermisos = collect(self::ROLES_Y_PERMISOS)->flatten()->unique()->values();

        foreach ($nombresPermisos as $nombre) {
            DB::table($tablaPermisos)->insertOrIgnore([
                'name' => $nombre,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $idsPermisos = DB::table($tablaPermisos)
            ->where('guard_name', 'web')
            ->whereIn('name', $nombresPermisos)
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
        // Retener permisos evita borrar asignaciones válidas que ya existían antes del insertOrIgnore.
    }
};
