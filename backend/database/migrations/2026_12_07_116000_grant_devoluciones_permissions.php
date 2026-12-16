<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const ROLES_Y_PERMISOS = [
        'administrador' => [
            'compras.devoluciones.ver', 'compras.devoluciones.registrar',
            'ventas.devoluciones.ver', 'ventas.devoluciones.registrar',
        ],
        'gerente' => [
            'compras.devoluciones.ver', 'compras.devoluciones.registrar',
            'ventas.devoluciones.ver', 'ventas.devoluciones.registrar',
        ],
        'supervisor' => [
            'compras.devoluciones.ver', 'ventas.devoluciones.ver', 'ventas.devoluciones.registrar',
        ],
        'vendedor' => ['ventas.devoluciones.ver'],
        'almacenero' => ['compras.devoluciones.ver', 'ventas.devoluciones.ver'],
        'compras' => ['compras.devoluciones.ver', 'compras.devoluciones.registrar'],
        'contabilidad' => ['compras.devoluciones.ver', 'ventas.devoluciones.ver'],
        'consulta' => ['compras.devoluciones.ver', 'ventas.devoluciones.ver'],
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

        $permisos = DB::table($tablaPermisos)
            ->where('guard_name', 'web')
            ->whereIn('name', $nombres)
            ->pluck('id', 'name');

        foreach (self::ROLES_Y_PERMISOS as $codigo => $nombresRol) {
            $roles = DB::table($tablaRoles)
                ->where('guard_name', 'web')
                ->where('codigo_sistema', $codigo)
                ->pluck('id');

            foreach ($roles as $rolId) {
                foreach ($nombresRol as $nombre) {
                    DB::table($tablaRolPermiso)->insertOrIgnore([
                        $columnaRol => $rolId,
                        $columnaPermiso => $permisos[$nombre],
                    ]);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Se conservan permisos y grants para no borrar asignaciones que ya tengan uso válido.
    }
};
