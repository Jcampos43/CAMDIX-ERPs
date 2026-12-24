<?php

use App\Http\Controllers\Api\InvitacionEmpresaController;
use Illuminate\Support\Facades\Route;

return static function (): void {
    Route::post('/invitaciones-empresa/aceptar', [InvitacionEmpresaController::class, 'aceptarNuevaCuenta'])
        ->middleware('throttle:10,1');
    Route::get('/invitaciones-empresa/consultar', [InvitacionEmpresaController::class, 'consultar'])
        ->middleware('throttle:30,1');
    Route::post('/invitaciones-empresa/aceptar-cuenta', [InvitacionEmpresaController::class, 'aceptarCuentaExistente'])
        ->middleware('auth:sanctum');

    Route::middleware(['auth:sanctum', 'empresa.contexto', 'suscripcion.escritura', 'suscripcion.limites'])->group(function (): void {
        Route::get('/invitaciones-empresa', [InvitacionEmpresaController::class, 'index']);
        Route::post('/invitaciones-empresa', [InvitacionEmpresaController::class, 'store']);
        Route::delete('/invitaciones-empresa/{invitacion}', [InvitacionEmpresaController::class, 'destroy'])
            ->whereNumber('invitacion');
    });
};
