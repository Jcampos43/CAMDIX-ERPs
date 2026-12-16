<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditoriaSuscripcion;
use App\Models\ConfiguracionSaas;
use App\Models\Empresa;
use App\Models\PlanSuscripcion;
use App\Models\SuscripcionEmpresa;
use App\Services\SuscripcionSaasService;
use App\Services\VerificadorLimitesSuscripcionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SuscripcionesPlataformaController extends Controller
{
    public function planes(): JsonResponse
    {
        $planes = PlanSuscripcion::query()->orderBy('id')->get()->map(function (PlanSuscripcion $plan): array {
            $datos = $plan->toArray();

            if (($datos['limites'] ?? []) === []) {
                $datos['limites'] = (object) [];
            }

            return $datos;
        });

        return response()->json(['planes' => $planes]);
    }

    public function actualizarPlan(Request $request, PlanSuscripcion $plan, SuscripcionSaasService $suscripciones, VerificadorLimitesSuscripcionService $verificadorLimites): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'precio_mensual' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'precio_anual' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'moneda' => ['required', 'string', Rule::in(['PEN', 'USD'])],
            'limites' => ['present', 'array:usuarios,sucursales,almacenes,productos,documentos_mensuales,modulos'],
            'limites.usuarios' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'limites.sucursales' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'limites.almacenes' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'limites.productos' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'limites.documentos_mensuales' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'limites.modulos' => ['sometimes', 'nullable', 'array'],
            'limites.modulos.*' => ['string', 'distinct', Rule::in($verificadorLimites->modulos())],
            'activo' => ['required', 'boolean'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $motivo = $datos['motivo'];
        unset($datos['motivo']);

        $actualizado = $suscripciones->actualizarPlan($plan, $datos, $request->user(), $motivo);

        return response()->json(['message' => 'Plan actualizado y auditado.', 'plan' => $actualizado]);
    }

    public function configuracion(): JsonResponse
    {
        return response()->json(['configuracion' => ConfiguracionSaas::query()->findOrFail(1)]);
    }

    public function actualizarConfiguracion(Request $request, SuscripcionSaasService $suscripciones): JsonResponse
    {
        $datos = $request->validate([
            'dias_prueba' => ['required', 'integer', 'between:1,365'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $configuracion = $suscripciones->actualizarConfiguracion($datos, $request->user(), $datos['motivo']);

        return response()->json(['message' => 'Configuración de SaaS actualizada y auditada.', 'configuracion' => $configuracion]);
    }

    public function suscripciones(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'empresa_id' => ['sometimes', 'integer', 'exists:empresas,id'],
            'estado' => ['sometimes', Rule::in(['prueba', 'activa', 'vencida'])],
            'por_pagina' => ['sometimes', 'integer', 'between:10,100'],
        ]);
        $consulta = SuscripcionEmpresa::query()
            ->with(['empresa:id,razon_social,nombre_comercial', 'plan:id,codigo,nombre'])
            ->when(isset($filtros['empresa_id']), fn ($query) => $query->where('empresa_id', $filtros['empresa_id']))
            ->orderByDesc('fecha_inicio')->orderByDesc('id');

        if (isset($filtros['estado'])) {
            if ($filtros['estado'] === 'vencida') {
                $consulta->where('fecha_fin', '<=', now());
            } else {
                $consulta->where('estado', $filtros['estado'])->where('fecha_fin', '>', now());
            }
        }

        return response()->json(['suscripciones' => $consulta->paginate($filtros['por_pagina'] ?? 25)]);
    }

    public function auditorias(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'empresa_id' => ['sometimes', 'integer', 'exists:empresas,id'],
            'por_pagina' => ['sometimes', 'integer', 'between:10,100'],
        ]);

        return response()->json([
            'auditorias' => AuditoriaSuscripcion::query()
                ->with(['administrador:id,name,email', 'empresa:id,razon_social'])
                ->when(isset($filtros['empresa_id']), fn ($query) => $query->where('empresa_id', $filtros['empresa_id']))
                ->orderByDesc('created_at')->orderByDesc('id')
                ->paginate($filtros['por_pagina'] ?? 25),
        ]);
    }

    public function activar(Request $request, Empresa $empresa, SuscripcionSaasService $suscripciones): JsonResponse
    {
        return $this->guardarSuscripcion($request, $empresa, $suscripciones, false);
    }

    public function renovar(Request $request, Empresa $empresa, SuscripcionSaasService $suscripciones): JsonResponse
    {
        return $this->guardarSuscripcion($request, $empresa, $suscripciones, true);
    }

    private function guardarSuscripcion(Request $request, Empresa $empresa, SuscripcionSaasService $suscripciones, bool $renovar): JsonResponse
    {
        $datos = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:planes_suscripcion,id'],
            'periodicidad' => ['required', Rule::in(['mensual', 'anual'])],
            'clave_idempotencia' => ['required', 'uuid'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $plan = PlanSuscripcion::query()->findOrFail($datos['plan_id']);
        $suscripcion = $suscripciones->activar(
            $empresa,
            $plan,
            $datos['periodicidad'],
            $datos['clave_idempotencia'],
            $datos['motivo'],
            $request->user(),
            $renovar,
        );

        return response()->json([
            'message' => $renovar ? 'Renovación registrada.' : 'Suscripción activada.',
            'suscripcion' => $suscripcion->load(['empresa:id,razon_social', 'plan:id,codigo,nombre']),
        ], 201);
    }
}
