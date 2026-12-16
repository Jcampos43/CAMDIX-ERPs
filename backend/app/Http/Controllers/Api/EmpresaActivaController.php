<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmpresaActivaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmpresaActivaController extends Controller
{
    /**
     * Seleccionar una empresa para el token que autentico la solicitud.
     */
    public function update(Request $request, EmpresaActivaService $servicio): JsonResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $token = $servicio->tokenPersistente($usuario);

        if (! $token) {
            return $this->respuestaTokenApiRequerido();
        }

        $datosValidados = $request->validate([
            'empresa_id' => ['required', 'integer', 'min:1'],
        ]);

        $empresa = $servicio->buscarEmpresaDisponible(
            $usuario,
            (int) $datosValidados['empresa_id']
        );

        if (! $empresa) {
            return response()->json([
                'message' => 'La empresa solicitada no esta disponible para este usuario.',
                'code' => 'empresa_no_disponible',
            ], 404);
        }

        $token->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return response()->json([
            'message' => 'Empresa activa actualizada para este token.',
            'empresa' => $empresa,
        ]);
    }

    /**
     * Consultar la empresa activa del token que autentico la solicitud.
     */
    public function show(Request $request, EmpresaActivaService $servicio): JsonResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $token = $servicio->tokenPersistente($usuario);

        if (! $token) {
            return $this->respuestaTokenApiRequerido();
        }

        $empresa = $servicio->resolverEmpresaDelToken($usuario, $token);

        if (! $empresa) {
            return $this->respuestaEmpresaActivaRequerida();
        }

        return response()->json([
            'empresa' => $empresa,
        ]);
    }

    /**
     * Limpiar la empresa activa del token actual.
     */
    public function destroy(Request $request, EmpresaActivaService $servicio): JsonResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $token = $servicio->tokenPersistente($usuario);

        if (! $token) {
            return $this->respuestaTokenApiRequerido();
        }

        $token->forceFill(['empresa_id' => null])->save();

        return response()->json([
            'message' => 'Empresa activa eliminada de este token.',
        ]);
    }

    private function respuestaTokenApiRequerido(): JsonResponse
    {
        return response()->json([
            'message' => 'Esta operacion requiere un token API persistente de Sanctum.',
            'code' => 'token_api_requerido',
        ], 409);
    }

    private function respuestaEmpresaActivaRequerida(): JsonResponse
    {
        return response()->json([
            'message' => 'Este token no tiene una empresa activa disponible.',
            'code' => 'empresa_activa_requerida',
        ], 409);
    }
}
