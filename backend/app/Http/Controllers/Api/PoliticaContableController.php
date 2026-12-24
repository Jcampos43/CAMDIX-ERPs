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
            'configuracion' => ['required', 'array:importaciones,produccion'],
            'configuracion.importaciones' => ['sometimes', 'array:base_distribucion_por_defecto,bases_distribucion_disponibles,tributo_no_recuperable,costos_directamente_atribuibles,almacenamiento_necesario_proceso,otros_costos'],
            'configuracion.importaciones.base_distribucion_por_defecto' => ['sometimes', 'string', 'in:valor,cantidad,peso,volumen'],
            'configuracion.importaciones.bases_distribucion_disponibles' => ['sometimes', 'array', 'min:1', 'max:4', 'distinct:strict'],
            'configuracion.importaciones.bases_distribucion_disponibles.*' => ['required', 'string', 'distinct:strict', 'in:valor,cantidad,peso,volumen'],
            'configuracion.importaciones.tributo_no_recuperable' => ['sometimes', 'string', 'in:incluir_si_directamente_atribuible,excluir_solo_analisis'],
            'configuracion.importaciones.costos_directamente_atribuibles' => ['sometimes', 'array', 'max:4', 'distinct:strict'],
            'configuracion.importaciones.costos_directamente_atribuibles.*' => ['required', 'string', 'distinct:strict', 'in:flete,seguro,derechos_arancelarios,manipulacion'],
            'configuracion.importaciones.almacenamiento_necesario_proceso' => ['sometimes', 'boolean'],
            'configuracion.importaciones.otros_costos' => ['sometimes', 'string', 'in:requiere_evidencia_de_atribucion_directa,excluir_solo_analisis'],
            'configuracion.produccion' => ['sometimes', 'array:metodo_costeo,indirectos_fijos,merma_normal,merma_anormal,wip,variaciones'],
            'configuracion.produccion.metodo_costeo' => ['sometimes', 'string', 'in:absorcion,variable_solo_analisis'],
            'configuracion.produccion.indirectos_fijos' => ['sometimes', 'string', 'in:capacidad_normal,actividad_real_solo_analisis'],
            'configuracion.produccion.merma_normal' => ['sometimes', 'string', 'in:distribuir_en_produccion_conforme,excluir_solo_analisis'],
            'configuracion.produccion.merma_anormal' => ['sometimes', 'string', 'in:excluir_del_costo_de_inventario,separar_para_revision'],
            'configuracion.produccion.wip' => ['sometimes', 'string', 'in:costos_reales_por_etapa_documentada,sin_wip_declarado'],
            'configuracion.produccion.variaciones' => ['sometimes', 'string', 'in:revision_manual_sin_ajuste_automatico,comparacion_estandar_solo_analisis'],
        ]);
        if (($datos['configuracion']['importaciones'] ?? []) === [] && ($datos['configuracion']['produccion'] ?? []) === []) {
            throw ValidationException::withMessages(['configuracion' => 'Indica al menos una configuracion empresarial para guardar.']);
        }
        if (array_key_exists('almacenamiento_necesario_proceso', $datos['configuracion']['importaciones'] ?? [])) {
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
