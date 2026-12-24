<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\PrevisualizacionCostosContablesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PrevisualizacionCostosContablesController extends Controller
{
    public function produccion(
        Request $request,
        string $orden,
        PrevisualizacionCostosContablesService $servicio,
    ): JsonResponse {
        $this->authorize('fabricacion.ordenes.ver');
        $this->authorize('fabricacion.ordenes.costos.ver');
        $empresa = $this->empresaActual($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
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

        return response()->json(['previsualizacion' => $servicio->produccion($empresa, (int) $orden, $datos)]);
    }

    public function importacion(Request $request, PrevisualizacionCostosContablesService $servicio): JsonResponse
    {
        $this->authorize('compras.ver');
        $this->authorize('compras.facturas.ver');
        $empresa = $this->empresaActual($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'lineas_destino' => ['required', 'array', 'min:1', 'max:100'],
            'lineas_destino.*.referencia' => ['required', 'string', 'max:80'],
            'lineas_destino.*.base_valor' => ['sometimes', 'string', 'regex:/^\d{1,20}(?:\.\d{1,10})?$/'],
            'lineas_destino.*.base_cantidad' => ['sometimes', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'lineas_destino.*.base_peso' => ['sometimes', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'lineas_destino.*.base_volumen' => ['sometimes', 'string', 'regex:/^\d{1,16}(?:\.\d{1,6})?$/'],
            'conceptos_costos' => ['required', 'array', 'min:1', 'max:100'],
            'conceptos_costos.*.tipo' => ['required', 'string', Rule::in([
                'flete', 'seguro', 'derechos_arancelarios', 'tributo_recuperable',
                'tributo_no_recuperable', 'manipulacion', 'almacenamiento',
                'administrativo', 'financiero', 'venta', 'diferencia_cambio', 'otro',
            ])],
            'conceptos_costos.*.importe' => ['required', 'string', 'regex:/^\d{1,20}(?:\.\d{1,10})?$/'],
            'conceptos_costos.*.moneda' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'conceptos_costos.*.tipo_cambio' => ['sometimes', 'string', 'regex:/^\d{1,10}(?:\.\d{1,10})?$/'],
            'conceptos_costos.*.fecha_reconocimiento' => ['required', 'date_format:Y-m-d'],
            'conceptos_costos.*.base_distribucion' => ['sometimes', 'string', 'in:valor,cantidad,peso,volumen'],
            'conceptos_costos.*.directamente_atribuible' => ['required', 'boolean'],
            'conceptos_costos.*.necesario_para_proceso_siguiente' => ['sometimes', 'boolean'],
        ]);
        $datos['conceptos_costos'] = $this->normalizarCostos($datos['conceptos_costos']);

        return response()->json(['previsualizacion' => $servicio->importacion($empresa, $datos)]);
    }

    public function importacionDesdeEmbarque(
        Request $request,
        string $embarque,
        PrevisualizacionCostosContablesService $servicio,
    ): JsonResponse {
        $this->authorize('compras.ver');
        $this->authorize('compras.facturas.ver');
        $this->authorize('compras.importaciones.ver');
        $empresa = $this->empresaActual($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'lineas_destino' => ['prohibited'],
            'conceptos_costos' => ['required', 'array', 'min:1', 'max:100'],
            'conceptos_costos.*.tipo' => ['required', 'string', Rule::in([
                'flete', 'seguro', 'derechos_arancelarios', 'tributo_recuperable',
                'tributo_no_recuperable', 'manipulacion', 'almacenamiento',
                'administrativo', 'financiero', 'venta', 'diferencia_cambio', 'otro',
            ])],
            'conceptos_costos.*.importe' => ['required', 'string', 'regex:/^\d{1,20}(?:\.\d{1,10})?$/'],
            'conceptos_costos.*.moneda' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'conceptos_costos.*.tipo_cambio' => ['sometimes', 'string', 'regex:/^\d{1,10}(?:\.\d{1,10})?$/'],
            'conceptos_costos.*.fecha_reconocimiento' => ['required', 'date_format:Y-m-d'],
            'conceptos_costos.*.base_distribucion' => ['sometimes', 'string', 'in:valor,cantidad,peso,volumen'],
            'conceptos_costos.*.directamente_atribuible' => ['required', 'boolean'],
            'conceptos_costos.*.necesario_para_proceso_siguiente' => ['sometimes', 'boolean'],
        ]);
        $datos['conceptos_costos'] = $this->normalizarCostos($datos['conceptos_costos']);

        return response()->json([
            'previsualizacion' => $servicio->importacionDesdeEmbarque($empresa, (int) $embarque, $datos),
        ]);
    }

    /** @param list<array<string, mixed>> $costos */
    private function normalizarCostos(array $costos): array
    {
        foreach ($costos as &$costo) {
            foreach (['directamente_atribuible', 'necesario_para_proceso_siguiente'] as $campoBooleano) {
                if (array_key_exists($campoBooleano, $costo)) {
                    $costo[$campoBooleano] = filter_var($costo[$campoBooleano], FILTER_VALIDATE_BOOLEAN);
                }
            }
        }
        unset($costo);

        return $costos;
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial validado.');

        return $empresa;
    }
}
