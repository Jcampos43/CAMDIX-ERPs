<?php

namespace App\Providers;

use App\Services\FacturacionElectronica\AdaptadorElectronicoDePrueba;
use App\Services\FacturacionElectronica\AdaptadorMemoriaElectronicaDePrueba;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class CpePruebaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AdaptadorElectronicoDePrueba::class, function (): AdaptadorElectronicoDePrueba {
            $secuencia = config('cpe_prueba.secuencia_estados', ['aceptado_simulado']);
            if (! is_array($secuencia)) {
                $secuencia = ['aceptado_simulado'];
            }

            return new AdaptadorMemoriaElectronicaDePrueba(array_values($secuencia));
        });
    }

    public function boot(): void
    {
        if (! $this->app->environment(['local', 'testing'])) {
            return;
        }

        Route::middleware('api')
            ->prefix('api')
            ->group(base_path('routes/cpe_prueba.php'));
    }
}
