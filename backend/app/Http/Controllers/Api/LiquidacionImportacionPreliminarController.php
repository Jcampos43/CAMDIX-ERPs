<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\LiquidacionImportacionPreliminarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LiquidacionImportacionPreliminarController extends Controller
{
    public function index(Request $request, string $embarque, LiquidacionImportacionPreliminarService $liquidaciones): JsonResponse
    {
        $this->authorize('compras.importaciones.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json([
            'liquidaciones_importacion_preliminares' => $liquidaciones->listar(
                $this->empresaActual($request),
                (int) $embarque,
                (int) ($filtros['por_pagina'] ?? 20),
            ),
        ]);
    }

    public function store(Request $request, string $embarque, LiquidacionImportacionPreliminarService $liquidaciones): JsonResponse
    {
        $this->authorize('compras.importaciones.gestionar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'usuario_id' => ['prohibited'],
            'seguimiento_importacion_id' => ['prohibited'],
            'snapshot' => ['prohibited'],
            'estado' => ['prohibited'],
            'version' => ['prohibited'],
            'clave_idempotencia' => ['required', 'uuid'],
        ]);

        $resultado = $liquidaciones->simular(
            $this->empresaActual($request),
            $request->user(),
            (int) $embarque,
            (string) $datos['clave_idempotencia'],
        );

        return response()->json([
            'message' => $resultado['creada']
                ? 'Liquidación preliminar versionada y guardada; no genera efectos financieros ni contables.'
                : 'La simulación idempotente ya había sido registrada.',
            'liquidacion_importacion_preliminar' => $liquidaciones->representar($resultado['liquidacion']),
        ], $resultado['creada'] ? 201 : 200);
    }

    public function show(Request $request, string $embarque, string $liquidacion, LiquidacionImportacionPreliminarService $liquidaciones): JsonResponse
    {
        $this->authorize('compras.importaciones.ver');
        $request->validate(['empresa_id' => ['prohibited']]);

        return response()->json([
            'liquidacion_importacion_preliminar' => $liquidaciones->representar(
                $liquidaciones->buscar($this->empresaActual($request), (int) $embarque, (int) $liquidacion),
            ),
        ]);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial validado.');

        return $empresa;
    }
}
