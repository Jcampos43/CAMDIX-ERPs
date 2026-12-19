<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ROLES = ['administrador', 'gerente'];

    public function up(): void
    {
        $tablas = config('permission.table_names');
        $permisos = $tablas['permissions'] ?? 'permissions';
        $roles = $tablas['roles'] ?? 'roles';
        $pivot = $tablas['role_has_permissions'] ?? 'role_has_permissions';
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaPermiso = config('permission.column_names.permission_pivot_key') ?: 'permission_id';
        $nombre = 'fabricacion.ordenes.registrar_mermas';

        DB::table($permisos)->insertOrIgnore([
            'name' => $nombre,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permisoId = DB::table($permisos)->where('guard_name', 'web')->where('name', $nombre)->value('id');

        foreach (DB::table($roles)->where('guard_name', 'web')->whereIn('codigo_sistema', self::ROLES)->pluck('id') as $rolId) {
            DB::table($pivot)->insertOrIgnore([$columnaRol => $rolId, $columnaPermiso => $permisoId]);
        }
    }

    public function down(): void
    {
        // El permiso y sus asignaciones se conservan para proteger configuraciones ya usadas.
    }
};
