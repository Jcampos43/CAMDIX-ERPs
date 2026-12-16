<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ROLES_Y_PERMISOS = [
        'administrador' => [
            'compras.ver', 'compras.crear', 'compras.editar', 'compras.recibir', 'compras.aprobar', 'compras.anular',
        ],
        'gerente' => [
            'compras.ver', 'compras.crear', 'compras.editar', 'compras.recibir', 'compras.aprobar', 'compras.anular',
        ],
        'supervisor' => [
            'compras.ver', 'compras.aprobar', 'compras.anular',
        ],
        'almacenero' => [
            'compras.ver', 'compras.recibir',
        ],
        'compras' => [
            'compras.ver', 'compras.crear', 'compras.editar', 'compras.recibir',
        ],
        'contabilidad' => [
            'compras.ver',
        ],
        'consulta' => [
            'compras.ver',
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
        // Es una migración de datos. No se retiran permisos ni asignaciones en down():
        // insertOrIgnore no permite distinguir concesiones preexistentes de las nuevas,
        // y quitarlas podría borrar configuración empresarial válida.
    }
};
