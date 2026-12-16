<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SuscripcionSaasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SuscripcionEmpresaController extends Controller
{
    public function show(Request $request, SuscripcionSaasService $suscripciones): JsonResponse
    {
        return response()->json(['suscripcion' => $suscripciones->estado($request->attributes->get('empresa_actual'))]);
    }
}
