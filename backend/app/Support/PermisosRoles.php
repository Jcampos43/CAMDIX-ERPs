<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Relations\Relation;

final class PermisosRoles
{
    public const PREFIJO_PERMISOS_PLATAFORMA = 'plataforma.';

    /** @var list<string> */
    public const ADMINISTRACION = [
        'empresas.ver',
        'empresas.editar',
        'roles.ver',
        'roles.crear',
        'roles.editar',
        'roles.eliminar',
        'roles.permisos.gestionar',
        'permisos.ver',
        'usuarios.roles.ver',
        'usuarios.roles.gestionar',
        'configuracion.ver',
        'configuracion.gestionar',
    ];

    public static function esPermisoDePlataforma(string $nombre): bool
    {
        return str_starts_with($nombre, self::PREFIJO_PERMISOS_PLATAFORMA);
    }

    public static function limitarCatalogoEmpresarial(Relation $consulta): Relation
    {
        return $consulta->where('permissions.name', 'not like', self::PREFIJO_PERMISOS_PLATAFORMA.'%');
    }
}
