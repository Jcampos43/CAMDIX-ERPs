<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\InvitacionEmpresa;
use App\Models\User;
use App\Services\InvitacionEmpresaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvitacionEmpresaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('usuarios.roles.gestionar');
        $empresa = $this->empresaActual($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $invitaciones = InvitacionEmpresa::query()->where('empresa_id', $empresa->getKey())
            ->with(['rol:id,name', 'creador:id,name,email'])->orderByDesc('id')
            ->paginate((int) ($datos['por_pagina'] ?? 25));

        $invitaciones->through(fn (InvitacionEmpresa $invitacion): array => $this->representar($invitacion));

        return response()->json(['invitaciones' => $invitaciones]);
    }

    public function store(Request $request, InvitacionEmpresaService $invitaciones): JsonResponse
    {
        $this->authorize('usuarios.roles.gestionar');
        $request->validate(['empresa_id' => ['prohibited']]);
        $datos = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'rol_id' => ['required', 'integer', 'min:1'],
        ]);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $resultado = $invitaciones->invitar($this->empresaActual($request), $actor, $datos['email'], (int) $datos['rol_id']);

        return response()->json([
            'message' => 'Invitación enviada por correo. El enlace vence en siete días y solo puede utilizarse una vez.',
            'invitacion' => $this->representar($resultado['invitacion']),
        ], 202);
    }

    public function destroy(Request $request, string $invitacion, InvitacionEmpresaService $servicio): JsonResponse
    {
        $this->authorize('usuarios.roles.gestionar');
        $request->validate(['empresa_id' => ['prohibited']]);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $servicio->revocar($this->empresaActual($request), $actor, (int) $invitacion);

        return response()->json(['message' => 'Invitación revocada.']);
    }

    public function consultar(Request $request, InvitacionEmpresaService $servicio): JsonResponse
    {
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'token' => ['required', 'string', 'size:64'],
        ]);

        return response()->json(['invitacion' => $servicio->consultar($datos['token'])]);
    }

    public function aceptarNuevaCuenta(Request $request, InvitacionEmpresaService $servicio): JsonResponse
    {
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'token' => ['required', 'string', 'size:64'],
            'nombre' => ['required', 'string', 'max:160'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'password_confirmation' => ['required', 'string', 'min:12'],
        ]);
        $resultado = $servicio->aceptarNuevaCuenta($datos['token'], $datos['nombre'], $datos['password']);

        return response()->json([
            'message' => 'Cuenta creada y membresía aceptada. Inicia sesión para continuar.',
            'membresia' => $resultado,
        ], 201);
    }

    public function aceptarCuentaExistente(Request $request, InvitacionEmpresaService $servicio): JsonResponse
    {
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'token' => ['required', 'string', 'size:64'],
        ]);
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);
        $resultado = $servicio->aceptarCuentaExistente($datos['token'], $usuario);

        return response()->json([
            'message' => 'Invitación aceptada. Ya puedes cambiar a la empresa desde tu cuenta.',
            'membresia' => $resultado,
        ]);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    /** @return array<string, mixed> */
    private function representar(InvitacionEmpresa $invitacion): array
    {
        return [
            'id' => (int) $invitacion->getKey(),
            'email' => $invitacion->email,
            'rol' => [
                'id' => $invitacion->rol_id === null ? null : (int) $invitacion->rol_id,
                'nombre' => $invitacion->rol?->name ?? $invitacion->rol_nombre,
            ],
            'rol_disponible' => $invitacion->rol !== null,
            'creador' => ['id' => (int) $invitacion->creador->getKey(), 'nombre' => $invitacion->creador->name],
            'expira_en' => $invitacion->expira_en->toISOString(),
            'aceptada_en' => $invitacion->aceptada_en?->toISOString(),
            'revocada_en' => $invitacion->revocada_en?->toISOString(),
            'pendiente' => $invitacion->estaPendiente(),
        ];
    }
}
