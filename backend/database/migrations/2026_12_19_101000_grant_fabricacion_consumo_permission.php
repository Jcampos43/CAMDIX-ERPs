<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ROLES = ['administrador', 'gerente', 'supervisor'];

    public function up(): void
    {
        $tablas = config('permission.table_names');
        $permisos = $tablas['permissions'] ?? 'permissions';
        $roles = $tablas['roles'] ?? 'roles';
        $pivot = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';
        $nombres = ['fabricacion.ordenes.consumir'];

        foreach ($nombres as $nombre) {
            DB::table($permisos)->insertOrIgnore([
                'name' => $nombre,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $idsPermisos = DB::table($permisos)->where('guard_name', 'web')->whereIn('name', $nombres)->pluck('id', 'name');

        foreach (self::ROLES as $codigo) {
            $rolesIds = DB::table($roles)->where('guard_name', 'web')->where('codigo_sistema', $codigo)->pluck('id');
            foreach ($rolesIds as $rolId) {
                foreach ($nombres as $nombrePermiso) {
                    DB::table($pivot)->insertOrIgnore([$columnaRol => $rolId, $columnaPermiso => $idsPermisos[$nombrePermiso]]);
                }
            }
        }
    }

    public function down(): void
    {
        // El permiso y las asignaciones pueden estar en uso; no se eliminan automaticamente.
    }
};
