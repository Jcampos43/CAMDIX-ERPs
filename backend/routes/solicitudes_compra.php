<?php

use App\Http\Controllers\Api\SolicitudCompraController;
use Illuminate\Support\Facades\Route;

return static function (): void {
    Route::middleware(['auth:sanctum', 'empresa.contexto', 'suscripcion.escritura', 'suscripcion.limites'])->group(function (): void {
        Route::get('/solicitudes-compra', [SolicitudCompraController::class, 'index']);
        Route::post('/solicitudes-compra', [SolicitudCompraController::class, 'store']);
        Route::get('/solicitudes-compra/{solicitud}', [SolicitudCompraController::class, 'show'])->whereNumber('solicitud');
        Route::put('/solicitudes-compra/{solicitud}', [SolicitudCompraController::class, 'update'])->whereNumber('solicitud');
        Route::patch('/solicitudes-compra/{solicitud}', [SolicitudCompraController::class, 'update'])->whereNumber('solicitud');
        Route::delete('/solicitudes-compra/{solicitud}', [SolicitudCompraController::class, 'destruir'])->whereNumber('solicitud');
        Route::post('/solicitudes-compra/{solicitud}/enviar', [SolicitudCompraController::class, 'enviar'])->whereNumber('solicitud');
        Route::post('/solicitudes-compra/{solicitud}/aprobar', [SolicitudCompraController::class, 'aprobar'])->whereNumber('solicitud');
        Route::post('/solicitudes-compra/{solicitud}/rechazar', [SolicitudCompraController::class, 'rechazar'])->whereNumber('solicitud');
        Route::post('/solicitudes-compra/{solicitud}/convertir', [SolicitudCompraController::class, 'convertir'])->whereNumber('solicitud');
    });
};
