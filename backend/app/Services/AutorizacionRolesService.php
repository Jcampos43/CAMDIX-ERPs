<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\User;
use App\Support\PermisosRoles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AutorizacionRolesService
{
    /**
     * Determinar si el usuario tiene la asignación protegida de administrador
     * dentro de la empresa y una membresía activa.
     */
    public function esAdministradorActivo(User $usuario, Empresa $empresa): bool
    {
        $tablaRoles = config('permission.table_names.roles', 'roles');
        $tablaAsignaciones = config('permission.table_names.model_has_roles', 'model_has_roles');
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaEmpresa = config('permission.column_names.team_foreign_key', 'empresa_id');
        $columnaModelo = config('permission.column_names.model_morph_key', 'model_id');

        return DB::table($tablaAsignaciones.' as asignaciones')
            ->join($tablaRoles.' as roles', function (JoinClause $join) use ($columnaRol, $columnaEmpresa): void {
                $join->on('roles.id', '=', 'asignaciones.'.$columnaRol)
                    ->on('roles.'.$columnaEmpresa, '=', 'asignaciones.'.$columnaEmpresa);
            })
            ->join('empresa_usuario as membresias', function (JoinClause $join) use ($columnaEmpresa, $columnaModelo): void {
                $join->on('membresias.user_id', '=', 'asignaciones.'.$columnaModelo)
                    ->on('membresias.empresa_id', '=', 'asignaciones.'.$columnaEmpresa)
                    ->where('membresias.activo', '=', true);
            })
            ->where('asignaciones.'.$columnaEmpresa, $empresa->getKey())
            ->where('roles.'.$columnaEmpresa, $empresa->getKey())
            ->where('asignaciones.'.$columnaModelo, $usuario->getKey())
            ->where('asignaciones.model_type', $usuario->getMorphClass())
            ->where('roles.codigo_sistema', 'administrador')
            ->where('roles.guard_name', 'web')
            ->exists();
    }

    /**
     * Autorizar la concesión de permisos a un rol dentro de la empresa activa.
     * El administrador protegido puede delegar el catálogo global; los demás
     * gestores solo pueden delegar permisos que ya poseen, y nunca permisos
     * de administración reservados al rol de sistema.
     *
     * @param  Collection<int, Permission>  $permisosNuevos
     * @param  Collection<int, Permission>  $permisosFinales
     */
    public function autorizarConcesionDePermisos(
        User $actor,
        Empresa $empresa,
        Role $rol,
        Collection $permisosNuevos,
        Collection $permisosFinales,
    ): void {
        $this->validarAmbito($actor, $empresa, $rol, 'roles.permisos.gestionar');
        $esAdministrador = $this->esAdministradorActivo($actor, $empresa);

        foreach ($permisosFinales as $permiso) {
            if ($permiso->guard_name !== 'web') {
                throw new AuthorizationException('Solo pueden asignarse permisos del guard web.');
            }

            if (PermisosRoles::esPermisoDePlataforma($permiso->name)) {
                throw new AuthorizationException('Los permisos de plataforma no se asignan a roles empresariales.');
            }
        }

        if ($rol->codigo_sistema === 'administrador' && ! $esAdministrador) {
            throw new AuthorizationException('Solo el administrador protegido puede modificar este rol.');
        }

        if ($esAdministrador) {
            return;
        }

        $actor->unsetRelation('roles')->unsetRelation('permissions');

        foreach ($permisosNuevos as $permiso) {
            if (
                $permiso->guard_name !== 'web'
                ||
                in_array($permiso->name, PermisosRoles::ADMINISTRACION, true)
                || ! $actor->hasPermissionTo($permiso, 'web')
            ) {
                throw new AuthorizationException('No puede conceder permisos que no está autorizado a administrar.');
            }
        }
    }

    /**
     * Impedir que un gestor ordinario asigne permisos que amplíen su autoridad.
     */
    public function autorizarAsignacionDeRol(User $actor, Empresa $empresa, Role $rol): void
    {
        $this->validarAmbito($actor, $empresa, $rol, 'usuarios.roles.gestionar');
        $esAdministrador = $this->esAdministradorActivo($actor, $empresa);
        $permisosRol = $rol->permissions()->get();

        foreach ($permisosRol as $permiso) {
            if (PermisosRoles::esPermisoDePlataforma($permiso->name)) {
                throw new AuthorizationException('Los permisos de plataforma no se asignan a roles empresariales.');
            }
        }

        if ($rol->codigo_sistema === 'administrador' && ! $esAdministrador) {
            throw new AuthorizationException('Solo el administrador protegido puede asignar este rol.');
        }

        if ($esAdministrador) {
            return;
        }

        $actor->unsetRelation('roles')->unsetRelation('permissions');

        foreach ($permisosRol as $permiso) {
            if (
                in_array($permiso->name, PermisosRoles::ADMINISTRACION, true)
                || ! $actor->hasPermissionTo($permiso, 'web')
            ) {
                throw new AuthorizationException('No puede asignar un rol que exceda sus permisos.');
            }
        }
    }

    /** Revalidar una capacidad dentro de una mutación ya serializada por empresa. */
    public function verificarPermisoActivo(User $actor, Empresa $empresa, string $permiso): void
    {
        $teamId = app(PermissionRegistrar::class)->getPermissionsTeamId();

        if (
            (string) $teamId !== (string) $empresa->getKey()
            || ! DB::table('empresas')
                ->where('id', $empresa->getKey())
                ->where('activo', true)
                ->whereNull('deleted_at')
                ->exists()
            || ! DB::table('empresa_usuario')
                ->where('empresa_id', $empresa->getKey())
                ->where('user_id', $actor->getKey())
                ->where('activo', true)
                ->exists()
        ) {
            throw new AuthorizationException('El usuario no está autorizado en el contexto empresarial actual.');
        }

        $actor->unsetRelation('roles')->unsetRelation('permissions');

        if (! $actor->can($permiso)) {
            throw new AuthorizationException('El usuario ya no tiene autorización para esta operación.');
        }
    }

    private function validarAmbito(User $actor, Empresa $empresa, Role $rol, string $permiso): void
    {
        if (
            (string) $rol->empresa_id !== (string) $empresa->getKey()
            || $rol->guard_name !== 'web'
        ) {
            throw new AuthorizationException('El rol no pertenece a la empresa activa.');
        }

        $this->verificarPermisoActivo($actor, $empresa, $permiso);
    }
}
