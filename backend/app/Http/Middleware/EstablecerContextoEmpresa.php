<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\EmpresaActivaService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

class EstablecerContextoEmpresa
{
    public function __construct(
        private readonly EmpresaActivaService $servicio,
        private readonly PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * Establecer el contexto empresarial validado para esta solicitud.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario instanceof User) {
            return response()->json([
                'message' => 'Autenticacion requerida.',
                'code' => 'autenticacion_requerida',
            ], 401);
        }

        $token = $this->servicio->tokenPersistente($usuario);

        if (! $token) {
            return $this->respuestaTokenApiRequerido();
        }

        $empresa = $this->servicio->resolverEmpresaDelToken($usuario, $token);

        if (! $empresa) {
            return response()->json([
                'message' => 'Este token no tiene una empresa activa disponible.',
                'code' => 'empresa_activa_requerida',
            ], 409);
        }

        $request->attributes->set('empresa_actual', $empresa);

        $teamIdAnterior = $this->permissionRegistrar->getPermissionsTeamId();

        try {
            $this->permissionRegistrar->setPermissionsTeamId($empresa->getKey());
            $this->limpiarRelacionesSpatie($usuario);

            return $next($request);
        } finally {
            $this->permissionRegistrar->setPermissionsTeamId($teamIdAnterior);
            $this->limpiarRelacionesSpatie($usuario);
        }
    }

    private function limpiarRelacionesSpatie(User $usuario): void
    {
        $usuario->unsetRelation('roles')->unsetRelation('permissions');
    }

    private function respuestaTokenApiRequerido(): JsonResponse
    {
        return response()->json([
            'message' => 'Esta operacion requiere un token API persistente de Sanctum.',
            'code' => 'token_api_requerido',
        ], 409);
    }
}
