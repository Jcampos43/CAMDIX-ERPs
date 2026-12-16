<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\UltimoAdministradorDeEmpresaException;
use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\User;
use App\Services\AutorizacionRolesService;
use App\Services\ProteccionAdministradorService;
use App\Support\PermisosRoles;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class UsuarioRolController extends Controller
{
    public function index(Request $request, string $usuario): JsonResponse
    {
        $this->authorize('usuarios.roles.ver');
        $empresa = $this->empresaDelContexto($request);
        $membresia = $this->membresiaActiva($empresa, $usuario);
        $columnaEmpresa = config('permission.column_names.team_foreign_key', 'empresa_id');
        $roles = $membresia->usuario
            ->roles()
            ->wherePivot($columnaEmpresa, $empresa->getKey())
            ->where('roles.empresa_id', $empresa->getKey())
            ->where('roles.guard_name', 'web')
            ->with($this->relacionPermisosEmpresariales())
            ->orderBy('roles.name')
            ->get();

        return response()->json([
            'usuario_id' => $membresia->user_id,
            'roles' => $roles,
        ]);
    }

    public function store(
        Request $request,
        string $usuario,
        ProteccionAdministradorService $proteccionAdministrador,
        AutorizacionRolesService $autorizacionRoles,
    ): JsonResponse {
        $this->authorize('usuarios.roles.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $datos = $request->validate([
            'empresa_id' => ['missing'],
            'rol_id' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $proteccionAdministrador->ejecutar(
                $empresa,
                function (Empresa $empresaBloqueada) use (
                    $usuario,
                    $datos,
                    $actor,
                    $autorizacionRoles,
                ): bool {
                    $membresia = $this->membresiaActiva($empresaBloqueada, $usuario, bloquear: true);
                    $rol = Role::query()
                        ->where('empresa_id', $empresaBloqueada->getKey())
                        ->where('guard_name', 'web')
                        ->whereKey($datos['rol_id'])
                        ->lockForUpdate()
                        ->firstOrFail();

                    $autorizacionRoles->autorizarAsignacionDeRol($actor, $empresaBloqueada, $rol);

                    $membresia->usuario->unsetRelation('roles')->unsetRelation('permissions');
                    $membresia->usuario->assignRole($rol);

                    return true;
                }
            );
        } catch (UltimoAdministradorDeEmpresaException $exception) {
            return $this->respuestaUltimoAdministrador($exception);
        }

        return response()->json([
            'message' => 'Rol asignado correctamente.',
            'roles' => $this->rolesDelUsuario($empresa, $usuario),
        ]);
    }

    public function destroy(
        Request $request,
        string $usuario,
        string $rol,
        ProteccionAdministradorService $proteccionAdministrador,
        AutorizacionRolesService $autorizacionRoles,
    ): JsonResponse {
        $this->authorize('usuarios.roles.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        try {
            $proteccionAdministrador->ejecutar(
                $empresa,
                function (Empresa $empresaBloqueada) use (
                    $usuario,
                    $rol,
                    $actor,
                    $autorizacionRoles,
                ): bool {
                    $autorizacionRoles->verificarPermisoActivo(
                        $actor,
                        $empresaBloqueada,
                        'usuarios.roles.gestionar',
                    );

                    $membresia = $this->membresiaActiva($empresaBloqueada, $usuario, bloquear: true);
                    $rolEmpresa = Role::query()
                        ->where('empresa_id', $empresaBloqueada->getKey())
                        ->where('guard_name', 'web')
                        ->whereKey($rol)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $tablaAsignaciones = config('permission.table_names.model_has_roles', 'model_has_roles');
                    $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
                    $columnaEmpresa = config('permission.column_names.team_foreign_key', 'empresa_id');
                    $columnaModelo = config('permission.column_names.model_morph_key', 'model_id');
                    $asignada = DB::table($tablaAsignaciones)
                        ->where($columnaRol, $rolEmpresa->getKey())
                        ->where($columnaEmpresa, $empresaBloqueada->getKey())
                        ->where($columnaModelo, $membresia->user_id)
                        ->where('model_type', $membresia->usuario->getMorphClass())
                        ->exists();

                    abort_unless($asignada, 404);

                    $membresia->usuario->unsetRelation('roles')->unsetRelation('permissions');
                    $membresia->usuario->removeRole($rolEmpresa);

                    return true;
                }
            );
        } catch (UltimoAdministradorDeEmpresaException $exception) {
            return $this->respuestaUltimoAdministrador($exception);
        }

        return response()->json([
            'message' => 'Rol retirado correctamente.',
            'roles' => $this->rolesDelUsuario($empresa, $usuario),
        ]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');

        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial valido.');

        return $empresa;
    }

    private function membresiaActiva(Empresa $empresa, string $usuario, bool $bloquear = false): EmpresaUsuario
    {
        $consulta = EmpresaUsuario::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('user_id', $usuario)
            ->where('activo', true);

        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        return $consulta->firstOrFail();
    }

    private function rolesDelUsuario(Empresa $empresa, string $usuario): array
    {
        $membresia = $this->membresiaActiva($empresa, $usuario);
        $columnaEmpresa = config('permission.column_names.team_foreign_key', 'empresa_id');

        return $membresia->usuario
            ->roles()
            ->wherePivot($columnaEmpresa, $empresa->getKey())
            ->where('roles.empresa_id', $empresa->getKey())
            ->where('roles.guard_name', 'web')
            ->with($this->relacionPermisosEmpresariales())
            ->orderBy('roles.name')
            ->get()
            ->all();
    }

    /** @return array<string, \Closure(Relation): Relation> */
    private function relacionPermisosEmpresariales(): array
    {
        return [
            'permissions' => fn (Relation $consulta): Relation => PermisosRoles::limitarCatalogoEmpresarial($consulta),
        ];
    }

    private function respuestaUltimoAdministrador(UltimoAdministradorDeEmpresaException $exception): JsonResponse
    {
        return response()->json([
            'message' => $exception->getMessage(),
            'code' => 'ultimo_administrador_requerido',
        ], 409);
    }
}
