<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\User;
use App\Services\PoliticaContableService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PoliticaContableController extends Controller
{
    public function show(Request $request, PoliticaContableService $servicio): JsonResponse
    {
        $this->authorize('configuracion.ver');
        $request->validate(['empresa_id' => ['prohibited']]);

        return response()->json(['politica_contable' => $servicio->vigente($this->empresaActual($request))]);
    }

    public function store(Request $request, PoliticaContableService $servicio): JsonResponse
    {
        $this->authorize('configuracion.gestionar');
        $empresa = $this->empresaActual($request);
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'contabilizacion_definitiva_habilitada' => ['prohibited'],
            'aprobada' => ['prohibited'],
            'estado' => ['prohibited'],
            'configuracion' => ['required', 'array:importaciones'],
            'configuracion.importaciones' => ['required', 'array:base_distribucion_por_defecto,almacenamiento_necesario_proceso'],
            'configuracion.importaciones.base_distribucion_por_defecto' => ['sometimes', 'string', 'in:valor,cantidad,peso,volumen'],
            'configuracion.importaciones.almacenamiento_necesario_proceso' => ['sometimes', 'boolean'],
        ]);
        if (($datos['configuracion']['importaciones'] ?? []) === []) {
            throw ValidationException::withMessages(['configuracion.importaciones' => 'Indica al menos una configuracion de importaciones.']);
        }
        if (array_key_exists('almacenamiento_necesario_proceso', $datos['configuracion']['importaciones'])) {
            $datos['configuracion']['importaciones']['almacenamiento_necesario_proceso'] = filter_var(
                $datos['configuracion']['importaciones']['almacenamiento_necesario_proceso'],
                FILTER_VALIDATE_BOOLEAN
            );
        }

        $politica = $servicio->crearVersionBorrador($empresa, $usuario, $datos['configuracion']);

        return response()->json([
            'message' => 'Se guardo una nueva version de politica en borrador. No habilita contabilizacion definitiva.',
            'politica_contable' => [
                'version' => $politica->version,
                'estado' => $politica->estado,
                'configuracion' => $politica->configuracion,
                'contabilizacion_definitiva_habilitada' => false,
                'aprobada' => false,
            ],
        ], 201);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial validado.');

        return $empresa;
    }
}
