<?php

use App\Http\Middleware\AgregarCabecerasSeguridad;
use App\Http\Middleware\BloquearEscriturasPorSuscripcion;
use App\Http\Middleware\EstablecerContextoEmpresa;
use App\Http\Middleware\VerificarAdministradorPlataforma;
use App\Http\Middleware\VerificarLimitesSaas;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AgregarCabecerasSeguridad::class);
        $middleware->alias([
            'empresa.contexto' => EstablecerContextoEmpresa::class,
            'plataforma.operador' => VerificarAdministradorPlataforma::class,
            'suscripcion.escritura' => BloquearEscriturasPorSuscripcion::class,
            'suscripcion.limites' => VerificarLimitesSaas::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
