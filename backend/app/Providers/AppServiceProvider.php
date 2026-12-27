<?php

namespace App\Providers;

use App\Contracts\PasarelaSaasPruebaAdapter;
use App\Services\SimuladorPasarelaSaasAdapter;
use App\Support\PermisosPorEmpresaRegistrar;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\PermissionRegistrar;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PasarelaSaasPruebaAdapter::class, SimuladorPasarelaSaasAdapter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->singleton(PermissionRegistrar::class, PermisosPorEmpresaRegistrar::class);

        ResetPassword::createUrlUsing(function ($usuario, string $token): string {
            $base = rtrim((string) config('app.frontend_url'), '/');
            $parametros = http_build_query([
                'accion' => 'restablecer-contrasena',
                'token' => $token,
                'email' => $usuario->getEmailForPasswordReset(),
            ], '', '&', PHP_QUERY_RFC3986);

            return $base.'/?'.$parametros;
        });

        RateLimiter::for('auth-publico', function (Request $request): Limit {
            $ruta = $request->route()?->uri() ?? 'auth';

            return Limit::perMinute(5)->by($ruta.'|'.$request->ip());
        });

        RateLimiter::for('auth-plataforma', function (Request $request): array {
            return [Limit::perMinute(5)->by('ip:'.$request->ip())];
        });

        RateLimiter::for('auth-password', function (Request $request): Limit {
            $usuario = $request->user();
            $cuenta = $usuario
                ? $usuario->getMorphClass().'|'.$usuario->getAuthIdentifier()
                : 'ip|'.$request->ip();

            return Limit::perMinute(5)->by('auth-password:'.hash('sha256', $cuenta));
        });
    }
}
