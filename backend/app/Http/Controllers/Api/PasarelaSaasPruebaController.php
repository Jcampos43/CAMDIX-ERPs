<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EventoPasarelaSaasPrueba;
use App\Services\SimuladorPasarelaSaasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PasarelaSaasPruebaController extends Controller
{
    public function estado(): JsonResponse
    {
        return response()->json(['simulador' => [
            'habilitado' => app()->environment(['local', 'testing'])
                && (bool) config('saas_simulador.habilitado', false)
                && strlen((string) config('saas_simulador.clave_firma', '')) >= 32
                && (array) config('saas_simulador.empresas_permitidas', []) !== []
                && strtolower((string) config(
                    'database.connections.'.config('database.default').'.database',
                    '',
                )) !== 'camdix_erp',
            'solo_local' => true,
            'sin_cobros' => true,
        ]]);
    }

    public function simular(Request $request, SimuladorPasarelaSaasService $simulador): JsonResponse
    {
        $datos = $request->validate([
            'evento_id' => ['required', 'uuid'],
            'tipo_evento' => ['required', Rule::in(['suscripcion.renovada', 'suscripcion.cancelada'])],
            'empresa_id' => ['required', 'integer', 'exists:empresas,id'],
            'plan_id' => ['required_if:tipo_evento,suscripcion.renovada', 'prohibited_unless:tipo_evento,suscripcion.renovada', 'integer', 'exists:planes_suscripcion,id'],
            'periodicidad' => ['required_if:tipo_evento,suscripcion.renovada', 'prohibited_unless:tipo_evento,suscripcion.renovada', Rule::in(['mensual', 'anual'])],
            'suscripcion_empresa_id' => ['required_if:tipo_evento,suscripcion.cancelada', 'prohibited_unless:tipo_evento,suscripcion.cancelada', 'integer'],
            'modo_cancelacion' => ['required_if:tipo_evento,suscripcion.cancelada', 'prohibited_unless:tipo_evento,suscripcion.cancelada', Rule::in(['fin_periodo', 'inmediata'])],
        ]);
        $resultado = $simulador->simular($datos, $request->user());

        return response()->json(['message' => $resultado['mensaje'], 'evento' => $resultado], $resultado['repetido'] ? 200 : 201);
    }

    public function webhook(Request $request, SimuladorPasarelaSaasService $simulador): JsonResponse
    {
        $firma = (string) $request->header('X-Saas-Prueba-Firma', '');
        $firma = str_starts_with($firma, 'sha256=') ? substr($firma, 7) : $firma;
        $resultado = $simulador->procesarWebhook($request->getContent(), $firma, $request->user());

        return response()->json(['message' => $resultado['mensaje'], 'evento' => $resultado], $resultado['repetido'] ? 200 : 201);
    }

    public function eventos(Request $request, SimuladorPasarelaSaasService $simulador): JsonResponse
    {
        $simulador->exigirDisponible();
        $datos = $request->validate([
            'empresa_id' => ['required', 'integer', 'exists:empresas,id'],
            'por_pagina' => ['sometimes', 'integer', 'between:10,100'],
        ]);
        $simulador->exigirEmpresaPermitida((int) $datos['empresa_id']);

        $eventos = EventoPasarelaSaasPrueba::query()
            ->where('empresa_id', $datos['empresa_id'])
            ->orderByDesc('id')
            ->paginate($datos['por_pagina'] ?? 25)
            ->through(fn (EventoPasarelaSaasPrueba $evento): array => [
                'id' => $evento->getKey(),
                'evento_id' => $evento->evento_id,
                'tipo_evento' => $evento->tipo_evento,
                'suscripcion_empresa_id' => $evento->suscripcion_empresa_id,
                'resultado' => $evento->resultado,
                'procesado_en' => $evento->procesado_en,
            ]);

        return response()->json(['eventos' => $eventos]);
    }
}
