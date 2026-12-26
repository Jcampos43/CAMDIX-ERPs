<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\InventarioRecalculoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventarioRecalculoController extends Controller
{
    public function __construct(private readonly InventarioRecalculoService $servicio) {}

    public function candidatos(Request $request): JsonResponse
    {
        $this->authorize('inventario.recalculos.simular');
        $empresa = $this->empresaActual($request);
        $filtros = $this->validarFiltros($request, $empresa);

        return response()->json($this->servicio->listar($empresa, $filtros));
    }

    public function historial(Request $request): JsonResponse
    {
        $this->authorize('inventario.recalculos.simular');
        $empresa = $this->empresaActual($request);

        return response()->json($this->servicio->historial($empresa, $this->validarFiltros($request, $empresa)));
    }

    public function detalleHistorial(Request $request, int $recalculo): JsonResponse
    {
        $this->authorize('inventario.recalculos.simular');
        $empresa = $this->empresaActual($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'page' => ['nullable', 'integer', 'min:1'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json($this->servicio->detalleHistorial($empresa, $recalculo, $filtros));
    }

    public function simular(Request $request): JsonResponse
    {
        $this->authorize('inventario.recalculos.simular');
        $empresa = $this->empresaActual($request);
        $datos = $this->validarSolicitud($request, $empresa);

        return response()->json([
            'simulacion' => $this->servicio->simular($empresa, $request->user(), $datos),
        ]);
    }

    public function aplicar(Request $request): JsonResponse
    {
        $this->authorize('inventario.recalculos.ejecutar');
        $empresa = $this->empresaActual($request);
        $datos = $this->validarSolicitud($request, $empresa, true);

        return response()->json([
            'recalculo' => $this->servicio->aplicar($empresa, $request->user(), $datos),
        ]);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 404);

        return $empresa;
    }

    /** @return array<string, mixed> */
    private function validarFiltros(Request $request, Empresa $empresa): array
    {
        return $request->validate([
            'empresa_id' => ['prohibited'],
            'producto_id' => ['nullable', 'integer', Rule::exists('productos', 'id')->where('empresa_id', $empresa->getKey())],
            'almacen_id' => ['nullable', 'integer', Rule::exists('almacenes', 'id')->where('empresa_id', $empresa->getKey())],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'page' => ['nullable', 'integer', 'min:1'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
    }

    /** @return array{operacion_inventario_id:int, fecha_efectiva:string, motivo:string, clave_idempotencia:string} */
    private function validarSolicitud(Request $request, Empresa $empresa, bool $exigirHashProyeccion = false): array
    {
        $reglas = [
            'empresa_id' => ['prohibited'],
            'operacion_inventario_id' => [
                'required',
                'integer',
                Rule::exists('operaciones_inventario', 'id')->where('empresa_id', $empresa->getKey()),
            ],
            'fecha_efectiva' => ['required', 'date'],
            'motivo' => ['required', 'string', 'min:10', 'max:500'],
            'clave_idempotencia' => ['required', 'uuid'],
        ];
        if ($exigirHashProyeccion) {
            $reglas['hash_proyeccion'] = ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/'];
        }

        return $request->validate($reglas);
    }
}
