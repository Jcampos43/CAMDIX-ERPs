<?php

namespace App\Http\Middleware;

use App\Models\Empresa;
use App\Services\VerificadorLimitesSuscripcionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class VerificarLimitesSaas
{
    public function __construct(private readonly VerificadorLimitesSuscripcionService $limites) {}

    public function handle(Request $request, Closure $next): Response
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 500, 'No se estableció el contexto empresarial antes de validar los límites del plan.');

        $this->limites->verificarModulo($empresa, $request);
        $capacidad = $this->limites->capacidadDeSolicitud($empresa, $request);
        if ($capacidad === null) {
            return $next($request);
        }

        return DB::transaction(function () use ($empresa, $capacidad, $request, $next): Response {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $this->limites->exigirCapacidad($empresaBloqueada, $capacidad['clave'], $capacidad['incremento']);

            return $next($request);
        });
    }
}
