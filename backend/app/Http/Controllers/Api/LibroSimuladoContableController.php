<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\LibroSimuladoContableService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibroSimuladoContableController extends Controller
{
    public function __construct(private readonly LibroSimuladoContableService $libro) {}

    public function mostrar(Request $request): JsonResponse
    {
        $this->authorize('contabilidad.reglas_integracion.ver');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'tipo' => ['required', 'string', 'in:diario,mayor,balanza'],
            'simulacion_ids' => ['required', 'array', 'min:1', 'max:100'],
            'simulacion_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'cuenta_contable_id' => ['required_if:tipo,mayor', 'prohibited_unless:tipo,mayor', 'integer', 'min:1'],
            'publicar' => ['prohibited'],
            'contabilizar' => ['prohibited'],
        ]);

        return response()->json([
            'libro_simulado' => $this->libro->generar(
                $this->empresaActual($request),
                $datos['tipo'],
                array_map('intval', $datos['simulacion_ids']),
                isset($datos['cuenta_contable_id']) ? (int) $datos['cuenta_contable_id'] : null,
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
