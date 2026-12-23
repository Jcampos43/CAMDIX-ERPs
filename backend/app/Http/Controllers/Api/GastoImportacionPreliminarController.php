<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\GastoImportacionPreliminarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GastoImportacionPreliminarController extends Controller
{
    public function index(Request $request, string $embarque, GastoImportacionPreliminarService $gastos): JsonResponse
    {
        $this->authorize('compras.importaciones.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json([
            'gastos_importacion_preliminares' => $gastos->listar(
                $this->empresaActual($request),
                (int) $embarque,
                (int) ($filtros['por_pagina'] ?? 20),
            ),
        ]);
    }

    public function store(Request $request, string $embarque, GastoImportacionPreliminarService $gastos): JsonResponse
    {
        $this->authorize('compras.importaciones.gestionar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'usuario_id' => ['prohibited'],
            'seguimiento_importacion_id' => ['prohibited'],
            'base_distribucion' => ['prohibited'],
            'clave_idempotencia' => ['required', 'uuid'],
            'concepto' => ['required', 'string', 'max:200'],
            'referencia_documental' => ['sometimes', 'nullable', 'string', 'max:120'],
            'fecha_referencia' => ['required', 'date_format:Y-m-d'],
            'moneda' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'importe_referencial' => ['required', 'string', 'regex:/^\d{1,38}(?:\.\d{1,2})?$/'],
        ]);

        $resultado = $gastos->registrar(
            $this->empresaActual($request),
            $request->user(),
            (int) $embarque,
            $datos,
        );

        return response()->json([
            'message' => $resultado['creado']
                ? 'Gasto preliminar y distribución referencial registrados.'
                : 'La solicitud ya había sido procesada.',
            'gasto_importacion_preliminar' => $gastos->representar($resultado['gasto']),
        ], $resultado['creado'] ? 201 : 200);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial validado.');

        return $empresa;
    }
}
