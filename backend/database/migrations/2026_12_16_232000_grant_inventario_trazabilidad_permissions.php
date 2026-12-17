<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISOS_POR_ROL = [
        'administrador' => [
            'inventario.lotes.seleccion_manual',
            'inventario.lotes.gestionar',
            'inventario.lotes.dar_baja',
            'inventario.vencimientos.configurar',
            'inventario.trazabilidad.transicionar',
        ],
        'gerente' => [
            'inventario.lotes.seleccion_manual',
            'inventario.lotes.gestionar',
            'inventario.lotes.dar_baja',
            'inventario.vencimientos.configurar',
        ],
        'supervisor' => [
            'inventario.lotes.seleccion_manual',
            'inventario.lotes.gestionar',
            'inventario.lotes.dar_baja',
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

        DB::table($tablaPermisos)->insertOrIgnore($nombres->map(fn (string $name): array => [
            'name' => $name,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());

        $permisos = DB::table($tablaPermisos)
            ->where('guard_name', 'web')
            ->whereIn('name', $nombres)
            ->pluck('id', 'name');

        foreach (self::PERMISOS_POR_ROL as $codigo => $nombresRol) {
            $roles = DB::table($tablaRoles)
                ->where('guard_name', 'web')
                ->where('codigo_sistema', $codigo)
                ->pluck('id');

            foreach ($roles as $rolId) {
                foreach ($nombresRol as $nombrePermiso) {
                    DB::table($tablaRolPermiso)->insertOrIgnore([
                        $columnaRol => $rolId,
                        $columnaPermiso => $permisos[$nombrePermiso],
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Se conservan permisos y asignaciones para evitar retirar grants usados por la empresa.
    }
};
