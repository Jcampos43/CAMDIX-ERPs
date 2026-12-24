<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\NotaDebitoVentaService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class NotaDebitoVentaController extends Controller
{
    public function __construct(private readonly NotaDebitoVentaService $notas) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.ver');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'documento_financiero_venta_id' => ['sometimes', 'integer', 'min:1'],
            'desde' => ['sometimes', 'date_format:Y-m-d'],
            'hasta' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $consulta = $this->empresaDelContexto($request)->notasDebitoVenta()
            ->with(['documento', 'cuentaPorCobrar', 'cuota', 'reversion', 'usuarioRegistra', 'serieDocumento'])
            ->orderByDesc('fecha')
            ->orderByDesc('id');
        if (isset($filtros['documento_financiero_venta_id'])) {
            $consulta->where('documento_financiero_venta_id', $filtros['documento_financiero_venta_id']);
        }
        if (isset($filtros['desde'])) {
            $consulta->whereDate('fecha', '>=', $filtros['desde']);
        }
        if (isset($filtros['hasta'])) {
            $consulta->whereDate('fecha', '<=', $filtros['hasta']);
        }

        return response()->json(['notas_debito' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function emitir(Request $request): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.registrar_ajustes');

        try {
            $nota = $this->notas->emitir($this->empresaDelContexto($request), $request->user(), $request->all());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La nota ya fue registrada con esta clave o el documento ya está numerado.']);
        }

        return response()->json([
            'message' => 'Nota de débito comercial interna registrada; se agregó un solo vencimiento a la cuenta por cobrar confirmada y no se generó comprobante fiscal.',
            'nota_debito' => $nota,
        ], $nota->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, string $nota): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.ver');
        $notaActual = $this->empresaDelContexto($request)->notasDebitoVenta()
            ->with(['documento', 'cuentaPorCobrar', 'cuota', 'reversion.usuarioRegistra', 'usuarioRegistra', 'serieDocumento'])
            ->whereKey($nota)
            ->firstOrFail();

        return response()->json(['nota_debito' => $notaActual]);
    }

    public function revertir(Request $request, string $nota): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.anular_ajustes');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        try {
            $reversion = $this->notas->revertir(
                $this->empresaDelContexto($request),
                $request->user(),
                (int) $nota,
                $datos,
            );
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La nota ya fue revertida o la clave ya se utilizó.']);
        }

        return response()->json([
            'message' => 'Nota de débito revertida; su vencimiento relacionado queda anulado sin borrar el historial.',
            'reversion' => $reversion,
        ], 201);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }
}
