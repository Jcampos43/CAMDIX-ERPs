<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\UltimoAdministradorDeEmpresaException;
use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\User;
use App\Services\AutorizacionRolesService;
use App\Services\ProteccionAdministradorService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

class UsuarioController extends Controller
{
    /** Listar miembros de la empresa activa sin exponer asignaciones de otras empresas. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('usuarios.roles.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'activo' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $consulta = $empresa->empresaUsuarios()
            ->with(['usuario:id,name,email'])
            ->orderBy('id');

        if (array_key_exists('activo', $filtros)) {
            $consulta->where('activo', (bool) $filtros['activo']);
        }

        $membresias = $consulta->paginate($filtros['por_pagina'] ?? 25);

        return response()->json([
            'usuarios' => $membresias->getCollection()
                ->map(fn (EmpresaUsuario $membresia): array => $this->representarMembresia($membresia))
                ->values(),
            'paginacion' => [
                'pagina_actual' => $membresias->currentPage(),
                'por_pagina' => $membresias->perPage(),
                'total' => $membresias->total(),
                'ultima_pagina' => $membresias->lastPage(),
            ],
        ]);
    }

    /** Consultar un miembro, incluida una membresía inactiva que se deba reactivar. */
    public function show(Request $request, string $usuario): JsonResponse
    {
        $this->authorize('usuarios.roles.ver');
        $empresa = $this->empresaDelContexto($request);
        $membresia = $this->membresiaDeEmpresa($empresa, $usuario);

        return response()->json([
            'membresia' => $this->representarMembresia($membresia),
        ]);
    }

    /**
     * Devolver únicamente la relación con la empresa activa. El endpoint no revela
     * las otras empresas a las que la misma cuenta pudiera pertenecer.
     */
    public function empresas(Request $request, string $usuario): JsonResponse
    {
        $this->authorize('usuarios.roles.ver');
        $empresa = $this->empresaDelContexto($request);
        $membresia = $this->membresiaDeEmpresa($empresa, $usuario);

        return response()->json([
            'empresas' => [[
                'id' => $empresa->getKey(),
                'razon_social' => $empresa->razon_social,
                'membresia_activa' => (bool) $membresia->activo,
            ]],
        ]);
    }

    /** Incorporar una cuenta existente a la empresa activa con un rol autorizado. */
    public function store(
        Request $request,
        ProteccionAdministradorService $proteccionAdministrador,
        AutorizacionRolesService $autorizacionRoles,
    ): JsonResponse {
        $this->authorize('usuarios.roles.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $datos = $request->validate([
            'empresa_id' => ['missing'],
            'usuario_id' => ['missing'],
            'activo' => ['missing'],
            'rol' => ['missing'],
            'rol_id' => ['required', 'integer', 'min:1'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        $usuario = User::query()
            ->whereRaw('LOWER(email) = ?', [strtolower(trim($datos['email']))])
            ->first();

        abort_if($usuario === null, 404, 'No se encontró una cuenta registrada con ese correo.');

        $rol = Role::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('guard_name', 'web')
            ->whereKey($datos['rol_id'])
            ->firstOrFail();

        try {
            $membresia = $proteccionAdministrador->ejecutar(
                $empresa,
                function (Empresa $empresaBloqueada) use (
                    $actor,
                    $usuario,
                    $rol,
                    $autorizacionRoles,
                ): EmpresaUsuario {
                    $autorizacionRoles->verificarPermisoActivo(
                        $actor,
                        $empresaBloqueada,
                        'usuarios.roles.gestionar',
                    );

                    $usuarioBloqueado = User::query()
                        ->whereKey($usuario->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    $membresiaExistente = $empresaBloqueada->empresaUsuarios()
                        ->where('user_id', $usuarioBloqueado->getKey())
                        ->exists();

                    if ($membresiaExistente) {
                        throw new HttpResponseException($this->respuestaMembresiaExistente());
                    }

                    $rolBloqueado = Role::query()
                        ->where('empresa_id', $empresaBloqueada->getKey())
                        ->where('guard_name', 'web')
                        ->whereKey($rol->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    $autorizacionRoles->autorizarAsignacionDeRol($actor, $empresaBloqueada, $rolBloqueado);

                    $membresia = $empresaBloqueada->empresaUsuarios()->create([
                        'user_id' => $usuarioBloqueado->getKey(),
                        // Se conserva solo como dato legado; la autorización usa Spatie.
                        'rol' => 'usuario',
                        'activo' => true,
                    ]);

                    $usuarioBloqueado->unsetRelation('roles')->unsetRelation('permissions');
                    $usuarioBloqueado->assignRole($rolBloqueado);

                    return $membresia->load('usuario:id,name,email');
                }
            );
        } catch (UltimoAdministradorDeEmpresaException $exception) {
            return $this->respuestaUltimoAdministrador($exception);
        } catch (UniqueConstraintViolationException $exception) {
            // La clave única de empresa_usuario es la última barrera ante una carrera.
            if ($empresa->empresaUsuarios()->where('user_id', $usuario->getKey())->exists()) {
                return $this->respuestaMembresiaExistente();
            }

            throw $exception;
        }

        return response()->json([
            'message' => 'Usuario incorporado correctamente.',
            'membresia' => $this->representarMembresia($membresia),
        ], 201);
    }

    /** Cambiar el estado de una membresía sin alterar sus roles empresariales. */
    public function actualizarMembresia(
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
            'usuario_id' => ['missing'],
            'rol_id' => ['missing'],
            'rol' => ['missing'],
            'activo' => ['required', 'boolean'],
        ]);

        try {
            $membresia = $proteccionAdministrador->ejecutar(
                $empresa,
                function (Empresa $empresaBloqueada) use (
                    $actor,
                    $usuario,
                    $datos,
                    $autorizacionRoles,
                ): EmpresaUsuario {
                    $autorizacionRoles->verificarPermisoActivo(
                        $actor,
                        $empresaBloqueada,
                        'usuarios.roles.gestionar',
                    );

                    $membresia = $empresaBloqueada->empresaUsuarios()
                        ->where('user_id', $usuario)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $membresia->activo = (bool) $datos['activo'];
                    $membresia->save();

                    return $membresia->load('usuario:id,name,email');
                }
            );
        } catch (UltimoAdministradorDeEmpresaException $exception) {
            return $this->respuestaUltimoAdministrador($exception);
        }

        return response()->json([
            'message' => 'Membresía actualizada correctamente.',
            'membresia' => $this->representarMembresia($membresia),
        ]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');

        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function membresiaDeEmpresa(Empresa $empresa, string $usuario): EmpresaUsuario
    {
        return $empresa->empresaUsuarios()
            ->with(['usuario:id,name,email'])
            ->where('user_id', $usuario)
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function representarMembresia(EmpresaUsuario $membresia): array
    {
        $usuario = $membresia->usuario;

        return [
            'usuario' => [
                'id' => $usuario->getKey(),
                'nombre' => $usuario->name,
                'correo' => $usuario->email,
            ],
            'membresia' => [
                'activa' => (bool) $membresia->activo,
                'creada_en' => $membresia->created_at?->toISOString(),
                'actualizada_en' => $membresia->updated_at?->toISOString(),
            ],
        ];
    }

    private function respuestaUltimoAdministrador(UltimoAdministradorDeEmpresaException $exception): JsonResponse
    {
        return response()->json([
            'message' => $exception->getMessage(),
            'code' => 'ultimo_administrador_requerido',
        ], 409);
    }

    private function respuestaMembresiaExistente(): JsonResponse
    {
        return response()->json([
            'message' => 'La cuenta ya tiene una membresía en esta empresa.',
            'code' => 'membresia_existente',
        ], 409);
    }
}
