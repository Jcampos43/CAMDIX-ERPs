<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotaVentaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('ventas.ver');
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'desde' => ['sometimes', 'date_format:Y-m-d'],
            'hasta' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $empresa = $this->empresaActual($request);
        $consulta = $empresa->notasVenta()
            ->with(['serieDocumento', 'usuarioEmite', 'pedido.cliente', 'pedido.detalles', 'pedido.cuotas'])
            ->orderByDesc('emitida_at')
            ->orderByDesc('id');

        if (isset($filtros['buscar'])) {
            $consulta->where('numero', 'like', '%'.$filtros['buscar'].'%');
        }
        if (isset($filtros['desde'])) {
            $inicioUtc = CarbonImmutable::createFromFormat('!Y-m-d', $filtros['desde'], $empresa->zona_horaria)
                ->utc()
                ->format('Y-m-d H:i:s');
            $consulta->where('emitida_at', '>=', $inicioUtc);
        }
        if (isset($filtros['hasta'])) {
            $finExclusivoUtc = CarbonImmutable::createFromFormat('!Y-m-d', $filtros['hasta'], $empresa->zona_horaria)
                ->addDay()
                ->utc()
                ->format('Y-m-d H:i:s');
            $consulta->where('emitida_at', '<', $finExclusivoUtc);
        }

        return response()->json(['notas_venta' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function show(Request $request, string $nota): JsonResponse
    {
        $this->authorize('ventas.ver');

        return response()->json(['nota_venta' => $this->empresaActual($request)->notasVenta()
            ->with(['serieDocumento', 'usuarioEmite', 'pedido.cliente', 'pedido.detalles', 'pedido.cuotas'])
            ->whereKey($nota)
            ->firstOrFail()]);
    }

    public function porPedido(Request $request, string $pedido): JsonResponse
    {
        $this->authorize('ventas.ver');

        return response()->json(['nota_venta' => $this->empresaActual($request)->notasVenta()
            ->with(['serieDocumento', 'usuarioEmite', 'pedido.cliente', 'pedido.detalles', 'pedido.cuotas'])
            ->where('pedido_venta_id', $pedido)
            ->firstOrFail()]);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }
}
