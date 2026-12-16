<?php

namespace App\Services;

use App\Exceptions\OperacionProtegidaFallidaException;
use App\Exceptions\UltimoAdministradorDeEmpresaException;
use App\Models\Empresa;
use App\Models\User;
use Closure;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class ProteccionAdministradorService
{
    /**
     * Ejecutar un cambio que pueda afectar a los administradores de una empresa.
     * Todo flujo que cambie roles administrativos o desactive membresias debe
     * realizar la modificacion mediante este servicio.
     * El callback debe usar la misma conexion transaccional para sus escrituras
     * y no ejecutar efectos externos irreversibles antes del commit.
     *
     * @template TResult
     *
     * @param  Closure(Empresa): TResult  $operacion
     * @return TResult
     *
     * @throws UltimoAdministradorDeEmpresaException
     */
    public function ejecutar(Empresa $empresa, Closure $operacion): mixed
    {
        return DB::transaction(function () use ($empresa, $operacion): mixed {
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->contarAdministradoresActivos($empresaBloqueada) === 0) {
                throw new UltimoAdministradorDeEmpresaException;
            }

            $resultado = $operacion($empresaBloqueada);

            if ($resultado === false) {
                throw new OperacionProtegidaFallidaException;
            }

            if ($this->contarAdministradoresActivos($empresaBloqueada) === 0) {
                throw new UltimoAdministradorDeEmpresaException;
            }

            return $resultado;
        });
    }

    private function contarAdministradoresActivos(Empresa $empresa): int
    {
        $rolesTabla = config('permission.table_names.roles', 'roles');
        $asignacionesTabla = config('permission.table_names.model_has_roles', 'model_has_roles');
        $rolColumna = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $empresaColumna = config('permission.column_names.team_foreign_key', 'empresa_id');
        $modeloColumna = config('permission.column_names.model_morph_key', 'model_id');
        $morphClassUsuario = (new User)->getMorphClass();

        return DB::table($asignacionesTabla.' as asignaciones')
            ->join($rolesTabla.' as roles', function (JoinClause $join) use ($rolColumna, $empresaColumna): void {
                $join->on('roles.id', '=', 'asignaciones.'.$rolColumna)
                    ->on('roles.'.$empresaColumna, '=', 'asignaciones.'.$empresaColumna);
            })
            ->join('empresa_usuario as membresias', function (JoinClause $join) use ($empresaColumna, $modeloColumna): void {
                $join->on('membresias.user_id', '=', 'asignaciones.'.$modeloColumna)
                    ->on('membresias.empresa_id', '=', 'asignaciones.'.$empresaColumna)
                    ->where('membresias.activo', '=', true);
            })
            ->where('asignaciones.'.$empresaColumna, '=', $empresa->getKey())
            ->where('roles.'.$empresaColumna, '=', $empresa->getKey())
            ->where('roles.codigo_sistema', '=', 'administrador')
            ->where('roles.guard_name', '=', 'web')
            ->where('asignaciones.model_type', '=', $morphClassUsuario)
            ->distinct()
            ->count('asignaciones.'.$modeloColumna);
    }
}
