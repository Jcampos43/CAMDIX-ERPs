<?php

use App\Http\Controllers\Api\BonificacionVentaController;
use Illuminate\Support\Facades\Route;

return static function (): void {
    Route::middleware(['auth:sanctum', 'empresa.contexto'])
        ->get('/ventas/{pedido}/bonificaciones', [BonificacionVentaController::class, 'show']);
};
