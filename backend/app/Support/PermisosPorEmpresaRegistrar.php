<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Mantiene la caché de permisos de Spatie acotada al equipo activo.
 *
 * Spatie almacena por defecto las relaciones entre permisos y roles de todos
 * los equipos en una sola colección. En un SaaS, su tamaño crece con el total
 * de empresas. Este registrar conserva la semántica de Teams y carga roles
 * globales más los de una sola empresa por clave de caché.
 */
class PermisosPorEmpresaRegistrar extends PermissionRegistrar
{
    public function initializeCache(): void
    {
        parent::initializeCache();

        $claveBase = config('permission.cache.key');
        $generacion = $this->cache->get($claveBase.'.generacion', '0');
        $teamId = $this->getPermissionsTeamId();
        $claveEquipo = $teamId === null
            ? 'global'
            : 'empresa-'.hash('sha256', (string) $teamId);

        $this->cacheKey = $claveBase.'.'.$generacion.'.'.$claveEquipo;
    }

    public function setPermissionsTeamId(int|string|Model|null $id): void
    {
        $nuevoId = $id instanceof Model ? $id->getKey() : $id;
        $equipoAnterior = $this->getPermissionsTeamId();

        parent::setPermissionsTeamId($id);

        if ((string) $equipoAnterior !== (string) $nuevoId) {
            $this->initializeCache();
        }
    }

    public function forgetCachedPermissions(): bool
    {
        $claveBase = config('permission.cache.key');
        $this->cache->forever($claveBase.'.generacion', (string) Str::uuid());

        return parent::forgetCachedPermissions();
    }

    protected function getPermissionsWithRoles(): Collection
    {
        $teamId = $this->getPermissionsTeamId();

        return $this->getPermissionClass()::query()
            ->with(['roles' => function (Relation $consulta) use ($teamId): void {
                $columnaEquipo = $consulta->getModel()->qualifyColumn($this->teamsKey);

                $consulta->where(function (Builder $consultaEquipo) use ($columnaEquipo, $teamId): void {
                    $consultaEquipo->whereNull($columnaEquipo);

                    if ($teamId !== null) {
                        $consultaEquipo->orWhere($columnaEquipo, $teamId);
                    }
                });
            }])
            ->get();
    }
}
