<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

class EmpresaActivaService
{
    /**
     * Obtener el token persistente que autentico la solicitud.
     */
    public function tokenPersistente(User $usuario): ?PersonalAccessToken
    {
        $token = $usuario->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return null;
        }

        if (
            $token->tokenable_type !== $usuario->getMorphClass()
            || (string) $token->tokenable_id !== (string) $usuario->getKey()
        ) {
            return null;
        }

        return $token;
    }

    /**
     * Resolver una empresa activa a la que el usuario pertenece activamente.
     */
    public function buscarEmpresaDisponible(User $usuario, int $empresaId): ?Empresa
    {
        return $usuario->empresas()
            ->where('empresas.id', $empresaId)
            ->where('empresas.activo', true)
            ->wherePivot('activo', true)
            ->first();
    }

    /**
     * Resolver y volver a validar la empresa seleccionada por un token.
     */
    public function resolverEmpresaDelToken(
        User $usuario,
        PersonalAccessToken $token
    ): ?Empresa {
        if (
            $token->tokenable_type !== $usuario->getMorphClass()
            || (string) $token->tokenable_id !== (string) $usuario->getKey()
        ) {
            return null;
        }

        if (! $token->empresa_id) {
            return null;
        }

        $empresa = $this->buscarEmpresaDisponible($usuario, (int) $token->empresa_id);

        if (! $empresa) {
            $token->forceFill(['empresa_id' => null])->save();
        }

        return $empresa;
    }
}
