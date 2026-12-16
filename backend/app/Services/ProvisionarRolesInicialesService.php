<?php

namespace App\Services;

use App\Exceptions\EmpresaSinAdministradorValidoException;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\User;
use App\Support\CatalogoPermisos;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ProvisionarRolesInicialesService
{
    public function __construct(private readonly AutorizacionRolesService $autorizacionRoles) {}

    /**
     * Aprovisionar una empresa recién creada dentro de su transacción de registro.
     * No es un flujo de recuperación para empresas existentes sin administrador.
     *
     * @return array{administrador: Role, creados: list<Role>, existentes: list<Role>, conflictos: list<string>}
     */
    public function paraEmpresaNueva(Empresa $empresa, User $administradorInicial): array
    {
        return $this->aprovisionar($empresa, $administradorInicial, $empresa->wasRecentlyCreated);
    }

    /**
     * Aprovisionar de forma explícita una empresa existente que ya conserva un
     * administrador válido. Las empresas sin administrador no se modifican.
     *
     * @return array{administrador: Role, creados: list<Role>, existentes: list<Role>, conflictos: list<string>}
     */
    public function paraEmpresaExistente(Empresa $empresa): array
    {
        return $this->aprovisionar($empresa, null, false);
    }

    /**
     * @return array{administrador: Role, creados: list<Role>, existentes: list<Role>, conflictos: list<string>}
     */
    private function aprovisionar(Empresa $empresa, ?User $administradorInicial, bool $esNueva): array
    {
        return DB::transaction(function () use ($empresa, $administradorInicial, $esNueva): array {
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $empresaBloqueada->activo) {
                throw new AuthorizationException('No se aprovisionan roles para empresas inactivas.');
            }

            $registrar = app(PermissionRegistrar::class);
            $teamAnterior = $registrar->getPermissionsTeamId();

            try {
                $registrar->setPermissionsTeamId($empresaBloqueada->getKey());

                if ($administradorInicial !== null) {
                    $membresiaActiva = EmpresaUsuario::query()
                        ->where('empresa_id', $empresaBloqueada->getKey())
                        ->where('user_id', $administradorInicial->getKey())
                        ->where('activo', true)
                        ->exists();

                    if (! $membresiaActiva) {
                        throw new AuthorizationException('El administrador inicial requiere una membresía activa en la empresa.');
                    }

                    if (! $esNueva && ! $this->autorizacionRoles->esAdministradorActivo($administradorInicial, $empresaBloqueada)) {
                        throw new EmpresaSinAdministradorValidoException;
                    }
                } elseif (! $this->empresaTieneAdministradorValido($empresaBloqueada)) {
                    throw new EmpresaSinAdministradorValidoException;
                }

                $permisos = collect(CatalogoPermisos::nombres())
                    ->reject(fn (string $nombre): bool => str_starts_with($nombre, 'plataforma.'))
                    ->mapWithKeys(fn (string $nombre): array => [
                        $nombre => Permission::findOrCreate($nombre, 'web'),
                    ]);

                $creados = [];
                $existentes = [];
                $conflictos = [];
                $administrador = null;
                $definiciones = CatalogoPermisos::rolesIniciales();

                foreach ($definiciones as $codigo => $definicion) {
                    $rolExistente = Role::query()
                        ->where('empresa_id', $empresaBloqueada->getKey())
                        ->where('codigo_sistema', $codigo)
                        ->first();

                    if ($rolExistente !== null && $rolExistente->guard_name !== 'web') {
                        if ($codigo === 'administrador') {
                            throw new AuthorizationException('El rol administrador de sistema tiene un guard incompatible.');
                        }

                        $conflictos[] = $codigo.': existe un código de sistema con guard distinto de web.';

                        continue;
                    }

                    if ($rolExistente !== null) {
                        $this->retirarPermisosDePlataforma($rolExistente);
                        $existentes[] = $rolExistente;

                        if ($codigo === 'administrador') {
                            $rolExistente->givePermissionTo($permisos->values());
                            $administrador = $rolExistente;
                        }

                        continue;
                    }

                    $nombreEnUso = Role::query()
                        ->where('empresa_id', $empresaBloqueada->getKey())
                        ->where('guard_name', 'web')
                        ->where('name', $definicion['nombre'])
                        ->exists();

                    $nombre = $definicion['nombre'];

                    if ($nombreEnUso) {
                        $nombre = $this->nombreAlternativo($empresaBloqueada, $codigo);
                        $conflictos[] = $codigo.': el nombre visible ya pertenece a un rol personalizado; se creó '.$nombre.' y se conservó el rol existente.';
                    }

                    $rol = Role::create([
                        'empresa_id' => $empresaBloqueada->getKey(),
                        'name' => $nombre,
                        'guard_name' => 'web',
                        'codigo_sistema' => $codigo,
                        'descripcion' => $definicion['descripcion'],
                    ]);
                    $permisosDelRol = $permisos->only($definicion['permisos'])->values();
                    $rol->syncPermissions($permisosDelRol);
                    $creados[] = $rol;

                    if ($codigo === 'administrador') {
                        $administrador = $rol;
                    }
                }

                if (! $administrador instanceof Role) {
                    throw new AuthorizationException('No se pudo establecer el rol administrador protegido.');
                }

                if ($administradorInicial !== null) {
                    $administradorInicial->unsetRelation('roles')->unsetRelation('permissions');
                    $administradorInicial->assignRole($administrador);
                }

                $registrar->forgetCachedPermissions();

                return [
                    'administrador' => $administrador,
                    'creados' => $creados,
                    'existentes' => $existentes,
                    'conflictos' => $conflictos,
                ];
            } finally {
                $registrar->setPermissionsTeamId($teamAnterior);

                if ($administradorInicial !== null) {
                    $administradorInicial->unsetRelation('roles')->unsetRelation('permissions');
                }
            }
        });
    }

    private function empresaTieneAdministradorValido(Empresa $empresa): bool
    {
        return EmpresaUsuario::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('activo', true)
            ->whereHas('usuario.roles', function ($consulta): void {
                $consulta
                    ->where('roles.guard_name', 'web')
                    ->where('roles.codigo_sistema', 'administrador');
            })
            ->exists();
    }

    private function retirarPermisosDePlataforma(Role $rol): void
    {
        $permisosPlataforma = $rol->permissions()
            ->where('permissions.name', 'like', 'plataforma.%')
            ->get();

        if ($permisosPlataforma->isNotEmpty()) {
            $rol->revokePermissionTo($permisosPlataforma);
        }
    }

    private function nombreAlternativo(Empresa $empresa, string $codigo): string
    {
        $base = $codigo.'_sistema';
        $candidato = $base;
        $sufijo = 2;

        while (Role::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('guard_name', 'web')
            ->where('name', $candidato)
            ->exists()) {
            $candidato = $base.'_'.$sufijo++;
        }

        return $candidato;
    }
}
