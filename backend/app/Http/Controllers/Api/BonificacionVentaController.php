<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DevolucionVentaDetalle;
use App\Models\Empresa;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BonificacionVentaController extends Controller
{
    public function show(Request $request, string $pedido): JsonResponse
    {
        $this->authorize('ventas.ver');
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        $pedidoActual = $empresa->pedidosVenta()
            ->with(['detalles', 'documentosFinancieros.detalles'])
            ->whereKey($pedido)
            ->firstOrFail();

        $ids = $pedidoActual->detalles->modelKeys();
        $devoluciones = DevolucionVentaDetalle::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereHas('detalleDespacho', fn ($consulta) => $consulta->whereIn('pedido_venta_detalle_id', $ids))
            ->whereHas('devolucion', fn ($consulta) => $consulta->whereDoesntHave('reversion'))
            ->with('detalleDespacho')
            ->get();

        $cantidadesDevueltas = [];
        foreach ($devoluciones as $devolucion) {
            $detalleId = (int) $devolucion->detalleDespacho->pedido_venta_detalle_id;
            $total = BigDecimal::of((string) ($cantidadesDevueltas[$detalleId]['total'] ?? '0'))
                ->plus((string) $devolucion->cantidad)->toScale(6, RoundingMode::HalfUp);
            $bonificada = BigDecimal::of((string) ($cantidadesDevueltas[$detalleId]['bonificada'] ?? '0'))
                ->plus((string) $devolucion->cantidad_bonificada)->toScale(6, RoundingMode::HalfUp);
            $cantidadesDevueltas[$detalleId] = [
                'total' => (string) $total,
                'bonificada' => (string) $bonificada,
                'cobrable' => (string) $total->minus($bonificada)->toScale(6, RoundingMode::HalfUp),
            ];
        }

        $facturadas = [];
        foreach ($pedidoActual->documentosFinancieros as $documento) {
            foreach ($documento->detalles as $detalle) {
                $id = (int) $detalle->pedido_venta_detalle_id;
                $facturadas[$id] = BigDecimal::of((string) ($facturadas[$id] ?? '0'))
                    ->plus((string) $detalle->cantidad)->toScale(6, RoundingMode::HalfUp);
            }
        }

        $lineas = $pedidoActual->detalles->map(function ($detalle) use ($cantidadesDevueltas, $facturadas): array {
            $cantidadTotal = BigDecimal::of((string) $detalle->cantidad)->toScale(6, RoundingMode::HalfUp);
            $cantidadBonificada = BigDecimal::of((string) $detalle->cantidad_bonificada)->toScale(6, RoundingMode::HalfUp);
            $cantidadCobrable = $cantidadTotal->minus($cantidadBonificada)->toScale(6, RoundingMode::HalfUp);
            $devueltas = $cantidadesDevueltas[(int) $detalle->getKey()] ?? ['total' => '0', 'cobrable' => '0', 'bonificada' => '0'];
            $entregadaCobrable = BigDecimal::of((string) ($detalle->tipo_producto === 'servicio'
                ? $detalle->cantidad_cobrable_atendida
                : $detalle->cantidad_cobrable_despachada))->toScale(6, RoundingMode::HalfUp);
            $pendienteFacturar = BigDecimal::max(
                BigDecimal::zero()->toScale(6),
                $entregadaCobrable->minus((string) $devueltas['cobrable'])->minus((string) ($facturadas[(int) $detalle->getKey()] ?? '0')),
            )->toScale(6, RoundingMode::HalfUp);

            return [
                'pedido_venta_detalle_id' => (int) $detalle->getKey(),
                'producto_id' => (int) $detalle->producto_id,
                'tipo_producto' => $detalle->tipo_producto,
                'codigo_producto' => $detalle->codigo_producto,
                'nombre_producto' => $detalle->nombre_producto,
                'cantidad_total' => (string) $cantidadTotal,
                'cantidad_bonificada' => (string) $cantidadBonificada,
                'cantidad_cobrable' => (string) $cantidadCobrable,
                'cantidad_despachada_total' => (string) $detalle->cantidad_despachada,
                'cantidad_cobrable_despachada' => (string) $detalle->cantidad_cobrable_despachada,
                'cantidad_bonificada_despachada' => (string) $detalle->cantidad_bonificada_despachada,
                'cantidad_atendida_total' => (string) $detalle->cantidad_atendida,
                'cantidad_cobrable_atendida' => (string) $detalle->cantidad_cobrable_atendida,
                'cantidad_bonificada_atendida' => (string) $detalle->cantidad_bonificada_atendida,
                'cantidad_facturada' => (string) ($facturadas[(int) $detalle->getKey()] ?? '0.000000'),
                'cantidad_devuelta_total' => $devueltas['total'],
                'cantidad_devuelta_cobrable' => $devueltas['cobrable'],
                'cantidad_devuelta_bonificada' => $devueltas['bonificada'],
                'cantidad_cobrable_pendiente_facturar' => (string) $pendienteFacturar,
            ];
        })->values();

        return response()->json([
            'naturaleza' => 'comercial_no_fiscal',
            'pedido_venta_id' => (int) $pedidoActual->getKey(),
            'lineas' => $lineas,
        ]);
    }
}
