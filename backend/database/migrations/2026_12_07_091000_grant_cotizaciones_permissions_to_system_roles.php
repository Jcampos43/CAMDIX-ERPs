<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const ROLES_Y_PERMISOS = [
        'administrador' => [
            'ventas.cotizaciones.ver', 'ventas.cotizaciones.crear', 'ventas.cotizaciones.editar',
            'ventas.cotizaciones.registrar_respuesta', 'ventas.cotizaciones.convertir', 'ventas.cotizaciones.anular',
        ],
        'gerente' => [
            'ventas.cotizaciones.ver', 'ventas.cotizaciones.crear', 'ventas.cotizaciones.editar',
            'ventas.cotizaciones.registrar_respuesta', 'ventas.cotizaciones.convertir', 'ventas.cotizaciones.anular',
        ],
        'supervisor' => [
            'ventas.cotizaciones.ver', 'ventas.cotizaciones.registrar_respuesta',
            'ventas.cotizaciones.convertir', 'ventas.cotizaciones.anular',
        ],
        'vendedor' => [
            'ventas.cotizaciones.ver', 'ventas.cotizaciones.crear', 'ventas.cotizaciones.editar',
            'ventas.cotizaciones.registrar_respuesta', 'ventas.cotizaciones.convertir',
        ],
        'contabilidad' => ['ventas.cotizaciones.ver'],
        'consulta' => ['ventas.cotizaciones.ver'],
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

        $idsPermisos = DB::table($tablaPermisos)->where('guard_name', 'web')->whereIn('name', $nombres)->pluck('id', 'name');

        foreach (self::ROLES_Y_PERMISOS as $codigoRol => $permisos) {
            $idsRoles = DB::table($tablaRoles)->where('guard_name', 'web')->where('codigo_sistema', $codigoRol)->pluck('id');

            foreach ($idsRoles as $idRol) {
                foreach ($permisos as $nombrePermiso) {
                    DB::table($tablaRolPermiso)->insertOrIgnore([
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
        // No se eliminan permisos ni grants: el registro no permite identificar su procedencia histórica.
    }
};
