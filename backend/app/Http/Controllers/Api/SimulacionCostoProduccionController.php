<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\SimulacionCostoProduccionPreliminar;
use App\Models\User;
use App\Services\SimulacionCostoProduccionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SimulacionCostoProduccionController extends Controller
{
    public function index(Request $request, string $orden, SimulacionCostoProduccionService $servicio): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.ver');
        $this->authorize('fabricacion.ordenes.costos.ver');
        $empresa = $this->empresaActual($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $historial = $servicio->historial($empresa, (int) $orden, $filtros['por_pagina'] ?? 20);
        $historial->getCollection()->transform(fn (SimulacionCostoProduccionPreliminar $simulacion): array => [
            'id' => $simulacion->getKey(),
            'orden_produccion_id' => $simulacion->orden_produccion_id,
            'version' => $simulacion->version,
            'politica_version' => $simulacion->politica_version,
            'estado' => $simulacion->estado,
            'snapshot' => $simulacion->snapshot,
            'created_at' => $simulacion->created_at?->toISOString(),
        ]);

        return response()->json(['simulaciones' => $historial]);
    }

    public function store(Request $request, string $orden, SimulacionCostoProduccionService $servicio): JsonResponse
    {
        $this->authorize('fabricacion.ordenes.ver');
        $this->authorize('fabricacion.ordenes.costos.ver');
        $this->authorize('fabricacion.ordenes.planificar');
        $empresa = $this->empresaActual($request);
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'clave_idempotencia' => ['required', 'uuid', 'max:90'],
            'unidades_procesadas' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'unidades_buenas' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'capacidad_normal_unidades' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'mano_obra_directa_importe' => ['sometimes', 'string', 'regex:/^\d{1,20}(?:\.\d{1,10})?$/'],
            'indirectos_variables_importe' => ['sometimes', 'string', 'regex:/^\d{1,20}(?:\.\d{1,10})?$/'],
            'indirectos_fijos_incurridos_importe' => ['sometimes', 'string', 'regex:/^\d{1,20}(?:\.\d{1,10})?$/'],
            'merma_normal_importe' => ['sometimes', 'string', 'regex:/^\d{1,20}(?:\.\d{1,10})?$/'],
            'merma_anormal_importe' => ['sometimes', 'string', 'regex:/^\d{1,20}(?:\.\d{1,10})?$/'],
            'otros_costos_anormales_importe' => ['sometimes', 'string', 'regex:/^\d{1,20}(?:\.\d{1,10})?$/'],
            'wip_inicial_importe' => ['sometimes', 'string', 'regex:/^\d{1,20}(?:\.\d{1,10})?$/'],
            'wip_final_importe' => ['sometimes', 'string', 'regex:/^\d{1,20}(?:\.\d{1,10})?$/'],
            'costo_estandar_unitario_importe' => ['sometimes', 'string', 'regex:/^\d{1,20}(?:\.\d{1,10})?$/'],
        ]);
        $claveIdempotencia = $datos['clave_idempotencia'];
        unset($datos['clave_idempotencia']);

        $resultado = $servicio->crear($empresa, $usuario, (int) $orden, $datos, $claveIdempotencia);
        $simulacion = $resultado['simulacion'];

        return response()->json([
            'message' => $resultado['repetida'] ? 'Se devolvio la simulacion registrada para esta clave de idempotencia.' : 'Simulacion preliminar guardada como snapshot inmutable.',
            'repetida' => $resultado['repetida'],
            'simulacion' => [
                'id' => $simulacion->getKey(),
                'orden_produccion_id' => $simulacion->orden_produccion_id,
                'version' => $simulacion->version,
                'politica_version' => $simulacion->politica_version,
                'estado' => $simulacion->estado,
                'snapshot' => $simulacion->snapshot,
                'created_at' => $simulacion->created_at?->toISOString(),
            ],
        ], $resultado['repetida'] ? 200 : 201);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial validado.');

        return $empresa;
    }
}
