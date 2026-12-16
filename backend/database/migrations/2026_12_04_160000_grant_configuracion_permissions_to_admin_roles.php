<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISOS = [
        'configuracion.ver',
        'configuracion.gestionar',
    ];

    public function up(): void
    {
        $tablas = config('permission.table_names');
        $tablaPermisos = $tablas['permissions'] ?? 'permissions';
        $tablaRoles = $tablas['roles'] ?? 'roles';
        $tablaRolPermiso = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';

        foreach (self::PERMISOS as $nombre) {
            DB::table($tablaPermisos)->insertOrIgnore([
                'name' => $nombre,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $idsPermisos = DB::table($tablaPermisos)
            ->where('guard_name', 'web')
            ->whereIn('name', self::PERMISOS)
            ->pluck('id');
        $idsRolesAdministradores = DB::table($tablaRoles)
            ->where('guard_name', 'web')
            ->where('codigo_sistema', 'administrador')
            ->pluck('id');

        foreach ($idsRolesAdministradores as $idRol) {
            foreach ($idsPermisos as $idPermiso) {
                DB::table($tablaRolPermiso)->insertOrIgnore([
                    $columnaRol => $idRol,
                    $columnaPermiso => $idPermiso,
                ]);
            }
        }
    }

    public function down(): void
    {
        $tablas = config('permission.table_names');
        $tablaPermisos = $tablas['permissions'] ?? 'permissions';
        $tablaRoles = $tablas['roles'] ?? 'roles';
        $tablaRolPermiso = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $tablaPermisosDirectos = $tablas['model_has_permissions'] ?? 'model_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';

        $idsPermisos = DB::table($tablaPermisos)
            ->where('guard_name', 'web')
            ->whereIn('name', self::PERMISOS)
            ->pluck('id');
        $idsRolesAdministradores = DB::table($tablaRoles)
            ->where('guard_name', 'web')
            ->where('codigo_sistema', 'administrador')
            ->pluck('id');

        DB::table($tablaRolPermiso)
            ->whereIn($columnaRol, $idsRolesAdministradores)
            ->whereIn($columnaPermiso, $idsPermisos)
            ->delete();

        foreach ($idsPermisos as $idPermiso) {
            $tieneAsignacionesDeRol = DB::table($tablaRolPermiso)
                ->where($columnaPermiso, $idPermiso)
                ->exists();
            $tieneAsignacionesDirectas = DB::table($tablaPermisosDirectos)
                ->where($columnaPermiso, $idPermiso)
                ->exists();

            if (! $tieneAsignacionesDeRol && ! $tieneAsignacionesDirectas) {
                DB::table($tablaPermisos)->where('id', $idPermiso)->delete();
            }
        }
    }
};
