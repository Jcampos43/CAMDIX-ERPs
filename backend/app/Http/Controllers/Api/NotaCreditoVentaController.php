<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\NotaCreditoVenta;
use App\Services\NotaCreditoVentaService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class NotaCreditoVentaController extends Controller
{
    public function __construct(private readonly NotaCreditoVentaService $notas) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'tercero_id' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $consulta = $empresa->notasCreditoVenta()
            ->with(['cliente', 'devolucion', 'reversion', 'usuarioRegistra', 'detalles', 'aplicaciones'])
            ->orderByDesc('fecha')
            ->orderByDesc('id');
        if (isset($filtros['tercero_id'])) {
            $consulta->where('tercero_id', $filtros['tercero_id']);
        }
        $paginado = $consulta->paginate($filtros['por_pagina'] ?? 20);
        $paginado->getCollection()->each(fn (NotaCreditoVenta $nota) => $this->notas->anexarSaldoFavor($nota));

        return response()->json(['notas_credito' => $paginado]);
    }

    public function emitir(Request $request, string $devolucion): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.registrar_ajustes');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'motivo' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        try {
            $nota = $this->notas->emitir($this->empresaDelContexto($request), $request->user(), (int) $devolucion, $datos);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La devolución ya fue liquidada o la clave ya se utilizó.']);
        }

        return response()->json([
            'message' => 'Nota de crédito comercial no fiscal emitida; el saldo se aplicó a la deuda disponible y el excedente queda como saldo a favor.',
            'nota_credito' => $nota,
        ], $nota->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, string $nota): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.ver');
        $notaActual = $this->empresaDelContexto($request)->notasCreditoVenta()
            ->with(['cliente', 'devolucion', 'reversion.usuarioRegistra', 'usuarioRegistra', 'detalles', 'aplicaciones.cuenta', 'aplicaciones.cuota'])
            ->whereKey($nota)
            ->firstOrFail();
        $this->notas->anexarSaldoFavor($notaActual);

        return response()->json(['nota_credito' => $notaActual]);
    }

    public function aplicar(Request $request, string $nota): JsonResponse
    {
        $this->authorize('cuentas_por_cobrar.registrar_ajustes');
        $datos = $request->all();
        try {
            $aplicaciones = $this->notas->aplicarSaldoFavor(
                $this->empresaDelContexto($request),
                $request->user(),
                (int) $nota,
                $datos,
            );
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La aplicación ya fue registrada con esta clave.']);
        }

        $status = collect($aplicaciones)->contains(fn ($aplicacion): bool => $aplicacion->wasRecentlyCreated) ? 201 : 200;

        return response()->json(['message' => 'Saldo a favor aplicado a las cuentas seleccionadas.', 'aplicaciones' => $aplicaciones], $status);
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
            $reversion = $this->notas->revertir($this->empresaDelContexto($request), $request->user(), (int) $nota, $datos);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La nota ya fue revertida o la clave ya se utilizó.']);
        }

        return response()->json(['message' => 'Nota de crédito revertida; las obligaciones vinculadas se recalcularon sin borrar historial.', 'reversion' => $reversion], 201);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }
}
