<?php

namespace App\Http\Middleware;

use App\Models\AdministradorPlataforma;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class VerificarAdministradorPlataforma
{
    public function handle(Request $request, \Closure $next): Response
    {
        $operador = $request->user();

        abort_unless($operador instanceof AdministradorPlataforma, 403, 'Se requiere una cuenta de administración de plataforma.');

        $token = $operador->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken && $token->empresa_id === null, 401, 'Se requiere un token API de plataforma.');

        if (! $operador->newQuery()->whereKey($operador->getKey())->where('activo', true)->exists()) {
            $operador->tokens()->delete();

            abort(403, 'La cuenta de plataforma está inactiva.');
        }

        return $next($request);
    }
}
