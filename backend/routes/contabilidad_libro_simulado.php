<?php

use App\Http\Controllers\Api\LibroSimuladoContableController;
use Illuminate\Support\Facades\Route;

return static function (): void {
    Route::middleware(['auth:sanctum', 'empresa.contexto', 'suscripcion.limites'])
        ->get('/contabilidad/reportes/libro-simulado', [LibroSimuladoContableController::class, 'mostrar'])
        ->name('contabilidad.reportes.libro-simulado');
};
