<?php

namespace Tests\Feature;

use App\Http\Middleware\EstablecerContextoEmpresa;
use App\Http\Middleware\VerificarAdministradorPlataforma;
use Illuminate\Auth\Middleware\Authenticate;
use Tests\TestCase;

class ApiRouteMiddlewareTest extends TestCase
{
    public function test_todas_las_rutas_api_tienen_el_ambito_de_autenticacion_esperado(): void
    {
        $publicas = [
            'api/auth/register',
            'api/auth/login',
            'api/auth/forgot-password',
            'api/auth/reset-password',
            'api/plataforma/auth/login',
            'api/invitaciones-empresa/aceptar',
            'api/invitaciones-empresa/consultar',
        ];

        $previasAlContexto = [
            'api/auth/logout',
            'api/auth/me',
            'api/auth/password',
            'api/auth/sesiones',
            'api/auth/sesiones/{sesion}',
            'api/user',
            'api/empresas',
            'api/empresa-activa',
            'api/invitaciones-empresa/aceptar-cuenta',
        ];

        $rutas = collect(app('router')->getRoutes())
            ->filter(static fn ($ruta): bool => str_starts_with($ruta->uri(), 'api/'));

        $this->assertNotEmpty($rutas, 'Debe haber rutas API registradas para comprobar.');

        foreach ($rutas as $ruta) {
            $uri = $ruta->uri();
            $middleware = app('router')->gatherRouteMiddleware($ruta);
            $autenticacion = array_search(Authenticate::class.':sanctum', $middleware, true);
            $contextoEmpresa = array_search(EstablecerContextoEmpresa::class, $middleware, true);
            $contextoPlataforma = array_search(VerificarAdministradorPlataforma::class, $middleware, true);

            if (in_array($uri, $publicas, true)) {
                $this->assertFalse($autenticacion !== false || $contextoEmpresa !== false || $contextoPlataforma !== false, $uri.' no debe exigir autenticación ni contexto.');

                continue;
            }

            if (str_starts_with($uri, 'api/plataforma/')) {
                $this->assertNotFalse($autenticacion, $uri.' debe exigir Sanctum.');
                $this->assertNotFalse($contextoPlataforma, $uri.' debe exigir el contexto de operador de plataforma.');
                $this->assertLessThan($contextoPlataforma, $autenticacion, $uri.' debe autenticar antes de validar al operador de plataforma.');
                $this->assertFalse($contextoEmpresa !== false, $uri.' no debe usar el contexto empresarial.');

                continue;
            }

            if (in_array($uri, $previasAlContexto, true)) {
                $this->assertNotFalse($autenticacion, $uri.' debe exigir Sanctum.');
                $this->assertFalse($contextoEmpresa !== false, $uri.' debe poder ejecutarse antes de seleccionar una empresa.');
                $this->assertFalse($contextoPlataforma !== false, $uri.' no debe usar el contexto de plataforma.');

                continue;
            }

            $this->assertNotFalse($autenticacion, $uri.' debe exigir Sanctum.');
            $this->assertNotFalse($contextoEmpresa, $uri.' debe exigir el contexto empresarial.');
            $this->assertLessThan($contextoEmpresa, $autenticacion, $uri.' debe autenticar antes de establecer el contexto empresarial.');
            $this->assertFalse($contextoPlataforma !== false, $uri.' no debe usar el contexto de plataforma.');
        }
    }
}
