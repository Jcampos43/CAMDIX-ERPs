<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISOS_POR_ROL = [
        'administrador' => [
            'cuentas_por_cobrar.registrar_letras', 'cuentas_por_cobrar.anular_letras',
            'cuentas_por_pagar.registrar_letras', 'cuentas_por_pagar.anular_letras',
        ],
        'gerente' => [
            'cuentas_por_cobrar.registrar_letras', 'cuentas_por_cobrar.anular_letras',
            'cuentas_por_pagar.registrar_letras', 'cuentas_por_pagar.anular_letras',
        ],
        'contabilidad' => [
            'cuentas_por_cobrar.registrar_letras', 'cuentas_por_cobrar.anular_letras',
            'cuentas_por_pagar.registrar_letras', 'cuentas_por_pagar.anular_letras',
        ],
    ];

    public function up(): void
    {
        $tablas = config('permission.table_names');
        $tablaPermisos = $tablas['permissions'] ?? 'permissions';
        $tablaRoles = $tablas['roles'] ?? 'roles';
        $tablaPivote = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';
        $nombres = array_values(array_unique(array_merge(...array_values(self::PERMISOS_POR_ROL))));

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

        foreach (self::PERMISOS_POR_ROL as $codigoRol => $permisosRol) {
            $idsRoles = DB::table($tablaRoles)
                ->where('guard_name', 'web')
                ->where('codigo_sistema', $codigoRol)
                ->pluck('id');

            foreach ($idsRoles as $idRol) {
                foreach ($permisosRol as $nombrePermiso) {
                    DB::table($tablaPivote)->insertOrIgnore([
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
        // No revocar permisos: podrían estar en uso o asignados a roles personalizados.
    }
};
