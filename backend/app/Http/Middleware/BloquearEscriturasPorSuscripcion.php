<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Api\CotizacionVentaController;
use App\Models\Empresa;
use App\Services\SuscripcionSaasService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BloquearEscriturasPorSuscripcion
{
    public function __construct(private readonly SuscripcionSaasService $suscripciones) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('suscripciones.bloquear_escrituras_vencidas', true)
            || in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)
            || $request->route()?->getActionName() === CotizacionVentaController::class.'@previsualizar') {
            return $next($request);
        }

        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 500, 'No se estableció el contexto empresarial antes de validar la suscripción.');

        $this->suscripciones->exigirEscritura($empresa);

        return $next($request);
    }
}
