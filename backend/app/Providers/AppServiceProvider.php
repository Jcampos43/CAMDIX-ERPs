<?php

namespace App\Providers;

use App\Support\PermisosPorEmpresaRegistrar;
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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->singleton(PermissionRegistrar::class, PermisosPorEmpresaRegistrar::class);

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
