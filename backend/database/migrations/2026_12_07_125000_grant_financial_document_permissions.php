<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISOS_POR_ROL = [
        'administrador' => [
            'ventas.documentos_financieros.ver',
            'ventas.documentos_financieros.confirmar',
            'compras.facturas.ver',
            'compras.facturas.registrar',
            'compras.facturas.confirmar',
        ],
        'gerente' => [
            'ventas.documentos_financieros.ver',
            'ventas.documentos_financieros.confirmar',
            'compras.facturas.ver',
            'compras.facturas.registrar',
            'compras.facturas.confirmar',
        ],
        'supervisor' => [
            'ventas.documentos_financieros.ver',
            'compras.facturas.ver',
        ],
        'vendedor' => [
            'ventas.documentos_financieros.ver',
        ],
        'compras' => [
            'compras.facturas.ver',
            'compras.facturas.registrar',
        ],
        'contabilidad' => [
            'ventas.documentos_financieros.ver',
            'ventas.documentos_financieros.confirmar',
            'compras.facturas.ver',
            'compras.facturas.confirmar',
        ],
        'consulta' => [
            'ventas.documentos_financieros.ver',
            'compras.facturas.ver',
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
        $nombres = collect(self::PERMISOS_POR_ROL)->flatten()->unique()->values();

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

        foreach (self::PERMISOS_POR_ROL as $codigo => $permisos) {
            $roles = DB::table($tablaRoles)
                ->where('guard_name', 'web')
                ->where('codigo_sistema', $codigo)
                ->get(['id']);

            foreach ($roles as $rol) {
                foreach ($permisos as $nombre) {
                    DB::table($tablaRolPermiso)->insertOrIgnore([
                        $columnaRol => $rol->id,
                        $columnaPermiso => $idsPermisos[$nombre],
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Los grants son aditivos y su procedencia no es distinguible en registros existentes.
    }
};
