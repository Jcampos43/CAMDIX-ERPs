<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\User;
use App\Services\AutorizacionRolesService;
use App\Support\CatalogoPermisos;
use App\Support\PermisosRoles;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('roles.ver');
        $empresa = $this->empresaDelContexto($request);

        return response()->json([
            'roles' => Role::query()
                ->where('empresa_id', $empresa->getKey())
                ->where('guard_name', 'web')
                ->with($this->relacionPermisosEmpresariales())
                ->orderBy('name')
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function store(Request $request, AutorizacionRolesService $autorizacionRoles): JsonResponse
    {
        $this->authorize('roles.crear');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $datos = $request->validate([
            'empresa_id' => ['missing'],
            'codigo_sistema' => ['missing'],
            'guard_name' => ['missing'],
            'nombre' => [
                'required',
                'string',
                'max:160',
                Rule::unique('roles', 'name')->where(
                    fn (Builder $consulta) => $consulta
                        ->where('empresa_id', $empresa->getKey())
                        ->where('guard_name', 'web')
                ),
            ],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $rol = DB::transaction(function () use ($empresa, $actor, $datos, $autorizacionRoles): Role {
            Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $autorizacionRoles->verificarPermisoActivo($actor, $empresa, 'roles.crear');

            return Role::create([
                'name' => $datos['nombre'],
                'descripcion' => $datos['descripcion'] ?? null,
                'guard_name' => 'web',
                'empresa_id' => $empresa->getKey(),
                'codigo_sistema' => null,
            ]);
        });

        return response()->json([
            'message' => 'Rol creado correctamente.',
            'rol' => $this->cargarPermisosEmpresariales($rol),
        ], 201);
    }

    public function show(Request $request, string $rol): JsonResponse
    {
        $this->authorize('roles.ver');
        $empresa = $this->empresaDelContexto($request);
        $rol = $this->cargarPermisosEmpresariales($this->rolDeEmpresa($empresa, $rol));

        return response()->json(['rol' => $rol]);
    }

    public function update(
        Request $request,
        string $rol,
        AutorizacionRolesService $autorizacionRoles,
    ): JsonResponse {
        $this->authorize('roles.editar');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $rolActual = $this->rolDeEmpresa($empresa, $rol);
        $nombreReglas = $request->isMethod('put') ? ['required'] : ['sometimes'];

        $datos = $request->validate([
            'empresa_id' => ['missing'],
            'codigo_sistema' => ['missing'],
            'guard_name' => ['missing'],
            'nombre' => [
                ...$nombreReglas,
                'string',
                'max:160',
                Rule::unique('roles', 'name')
                    ->where(fn (Builder $consulta) => $consulta
                        ->where('empresa_id', $empresa->getKey())
                        ->where('guard_name', 'web'))
                    ->ignore($rolActual->getKey()),
            ],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $rolActualizado = DB::transaction(function () use (
            $empresa,
            $rolActual,
            $datos,
            $actor,
            $autorizacionRoles,
        ): Role {
            Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $autorizacionRoles->verificarPermisoActivo($actor, $empresa, 'roles.editar');
            $rolBloqueado = $this->rolDeEmpresa($empresa, (string) $rolActual->getKey(), bloquear: true);

            if (array_key_exists('nombre', $datos)) {
                $rolBloqueado->name = $datos['nombre'];
            }

            if (array_key_exists('descripcion', $datos)) {
                $rolBloqueado->descripcion = $datos['descripcion'];
            }

            $rolBloqueado->save();

            return $this->cargarPermisosEmpresariales($rolBloqueado);
        });

        return response()->json([
            'message' => 'Rol actualizado correctamente.',
            'rol' => $rolActualizado,
        ]);
    }

    public function destroy(
        Request $request,
        string $rol,
        AutorizacionRolesService $autorizacionRoles,
    ): JsonResponse {
        $this->authorize('roles.eliminar');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $rolActual = $this->rolDeEmpresa($empresa, $rol);
        $tablaAsignaciones = config('permission.table_names.model_has_roles', 'model_has_roles');
        $columnaRol = config('permission.column_names.role_pivot_key') ?: 'role_id';
        $columnaEmpresa = config('permission.column_names.team_foreign_key', 'empresa_id');

        $resultado = DB::transaction(function () use (
            $empresa,
            $rolActual,
            $actor,
            $autorizacionRoles,
            $tablaAsignaciones,
            $columnaRol,
            $columnaEmpresa
        ): string {
            Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $autorizacionRoles->verificarPermisoActivo($actor, $empresa, 'roles.eliminar');
            $rolBloqueado = $this->rolDeEmpresa($empresa, (string) $rolActual->getKey(), bloquear: true);

            if ($rolBloqueado->codigo_sistema !== null) {
                return 'rol_sistema_protegido';
            }

            $tieneAsignaciones = DB::table($tablaAsignaciones)
                ->where($columnaRol, $rolBloqueado->getKey())
                ->where($columnaEmpresa, $empresa->getKey())
                ->exists();

            if ($tieneAsignaciones) {
                return 'rol_asignado';
            }

            $rolBloqueado->delete();

            return 'eliminado';
        });

        if ($resultado !== 'eliminado') {
            return response()->json([
                'message' => $resultado === 'rol_sistema_protegido'
                    ? 'Los roles del sistema no se pueden eliminar.'
                    : 'Retire primero este rol de los usuarios de la empresa.',
                'code' => $resultado,
            ], 409);
        }

        return response()->json([
            'message' => 'Rol eliminado correctamente.',
        ]);
    }

    public function permisos(Request $request, string $rol): JsonResponse
    {
        $this->authorize('roles.ver');
        $empresa = $this->empresaDelContexto($request);
        $rol = $this->cargarPermisosEmpresariales($this->rolDeEmpresa($empresa, $rol));

        return response()->json([
            'rol_id' => $rol->getKey(),
            'permisos' => $rol->permissions,
        ]);
    }

    public function actualizarPermisos(
        Request $request,
        string $rol,
        AutorizacionRolesService $autorizacionRoles,
    ): JsonResponse {
        $this->authorize('roles.permisos.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $rolActual = $this->rolDeEmpresa($empresa, $rol);
        $tablaPermisos = config('permission.table_names.permissions', 'permissions');

        $datos = $request->validate([
            'empresa_id' => ['missing'],
            'permisos' => ['required', 'array'],
            'permisos.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists($tablaPermisos, 'id')
                    ->where(fn (Builder $consulta) => $consulta->where('guard_name', 'web')),
            ],
        ]);

        $idsPermisos = array_values(array_unique($datos['permisos']));

        if ($rolActual->codigo_sistema === 'administrador') {
            $permisosObligatorios = Permission::query()
                ->where('guard_name', 'web')
                ->whereIn('name', CatalogoPermisos::nombres())
                ->pluck('id')
                ->all();

            if (count($permisosObligatorios) !== count(CatalogoPermisos::nombres())) {
                return response()->json([
                    'message' => 'El catálogo de permisos administrativos no está completo.',
                    'code' => 'catalogo_administrativo_incompleto',
                ], 409);
            }

            $idsPermisos = array_values(array_unique([...$idsPermisos, ...$permisosObligatorios]));
        }

        $permisos = Permission::query()
            ->where('guard_name', 'web')
            ->whereKey($idsPermisos)
            ->get();

        $rolActualizado = DB::transaction(function () use (
            $empresa,
            $rolActual,
            $permisos,
            $actor,
            $autorizacionRoles,
        ): Role {
            Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $rolBloqueado = $this->rolDeEmpresa($empresa, (string) $rolActual->getKey(), bloquear: true);

            $permisosActuales = $rolBloqueado->permissions->modelKeys();
            $permisosNuevos = $permisos
                ->reject(fn (Permission $permiso): bool => in_array($permiso->getKey(), $permisosActuales, true))
                ->values();

            $autorizacionRoles->autorizarConcesionDePermisos(
                $actor,
                $empresa,
                $rolBloqueado,
                $permisosNuevos,
                $permisos,
            );

            $rolBloqueado->syncPermissions($permisos);

            return $this->cargarPermisosEmpresariales($rolBloqueado);
        });

        return response()->json([
            'message' => 'Permisos del rol actualizados correctamente.',
            'rol' => $rolActualizado,
        ]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');

        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial valido.');

        return $empresa;
    }

    private function rolDeEmpresa(Empresa $empresa, string $id, bool $bloquear = false): Role
    {
        $consulta = Role::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('guard_name', 'web')
            ->whereKey($id);

        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        return $consulta->firstOrFail();
    }

    /** @return array<string, \Closure(Relation): Relation> */
    private function relacionPermisosEmpresariales(): array
    {
        return [
            'permissions' => fn (Relation $consulta): Relation => PermisosRoles::limitarCatalogoEmpresarial($consulta),
        ];
    }

    private function cargarPermisosEmpresariales(Role $rol): Role
    {
        return $rol->load($this->relacionPermisosEmpresariales());
    }
}
