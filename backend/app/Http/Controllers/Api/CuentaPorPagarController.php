<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CuentaPorPagar;
use App\Models\Empresa;
use App\Services\LiquidacionFinancieraService;
use App\Services\VisibilidadOrigenTesoreriaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CuentaPorPagarController extends Controller
{
    public function __construct(
        private readonly LiquidacionFinancieraService $saldos,
        private readonly VisibilidadOrigenTesoreriaService $visibilidadOrigen,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('cuentas_por_pagar.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'proveedor_id' => ['sometimes', 'integer', 'min:1'],
            'moneda' => ['sometimes', Rule::in(['PEN', 'USD'])],
            'vencimiento_desde' => ['sometimes', 'date_format:Y-m-d'],
            'vencimiento_hasta' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:vencimiento_desde'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = CuentaPorPagar::query()
            ->where('empresa_id', $empresa->getKey())
            ->with(['proveedor', 'facturaProveedor.ordenCompra', 'cuotas.aplicaciones.pago.reversion'])
            ->orderByDesc('reconocida_at')
            ->orderByDesc('id');

        if (isset($filtros['proveedor_id'])) {
            $consulta->where('proveedor_id', $filtros['proveedor_id']);
        }
        if (isset($filtros['moneda'])) {
            $consulta->where('moneda', $filtros['moneda']);
        }
        if (isset($filtros['vencimiento_desde']) || isset($filtros['vencimiento_hasta'])) {
            $consulta->whereHas('cuotas', function ($cuotas) use ($filtros): void {
                if (isset($filtros['vencimiento_desde'])) {
                    $cuotas->whereDate('fecha_vencimiento', '>=', $filtros['vencimiento_desde']);
                }
                if (isset($filtros['vencimiento_hasta'])) {
                    $cuotas->whereDate('fecha_vencimiento', '<=', $filtros['vencimiento_hasta']);
                }
            });
        }

        $paginado = $consulta->paginate($filtros['por_pagina'] ?? 20);
        $paginado->getCollection()->each(function (CuentaPorPagar $cuenta) use ($request): void {
            $this->saldos->anexarSaldoCuenta($cuenta);
            $this->visibilidadOrigen->aplicar($cuenta, $request->user());
        });

        return response()->json(['cuentas_por_pagar' => $paginado]);
    }

    public function show(Request $request, string $cuenta): JsonResponse
    {
        $this->authorize('cuentas_por_pagar.ver');

        $registro = $this->saldos->anexarSaldoCuenta(CuentaPorPagar::query()
            ->where('empresa_id', $this->empresaDelContexto($request)->getKey())
            ->with(['proveedor', 'facturaProveedor.detalles.recepcion', 'cuotas.aplicaciones.pago.reversion'])
            ->whereKey($cuenta)
            ->firstOrFail());
        $this->visibilidadOrigen->aplicar($registro, $request->user());

        return response()->json(['cuenta_por_pagar' => $registro]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }
}
