<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\ReversionDevolucionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReversionDevolucionVentaController extends Controller
{
    public function __construct(private readonly ReversionDevolucionService $reversiones) {}

    public function store(Request $request, string $pedido, string $despacho, string $devolucion): JsonResponse
    {
        $this->authorize('ventas.devoluciones.revertir');
        $empresa = $this->empresaDelContexto($request);
        $pedidoActual = $empresa->pedidosVenta()->whereKey($pedido)->firstOrFail();
        $despachoActual = $pedidoActual->despachos()->whereKey($despacho)->firstOrFail();
        $devolucionActual = $despachoActual->devoluciones()->whereKey($devolucion)->firstOrFail();
        $datos = $request->validate([
            'clave_idempotencia' => ['required', 'uuid'],
            'observacion' => ['sometimes', 'nullable', 'string', 'max:500'],
            'empresa_id' => ['prohibited'],
            'numero' => ['prohibited'],
            'fecha' => ['prohibited'],
            'almacen_id' => ['prohibited'],
            'producto_id' => ['prohibited'],
            'cantidad' => ['prohibited'],
            'detalles' => ['prohibited'],
            'costo_unitario' => ['prohibited'],
            'importe' => ['prohibited'],
        ]);

        $resultado = $this->reversiones->revertirVenta(
            $empresa,
            $request->user(),
            (int) $pedidoActual->getKey(),
            (int) $despachoActual->getKey(),
            (int) $devolucionActual->getKey(),
            $datos,
        );

        return response()->json([
            'message' => $resultado['repetida'] ? 'La reversión ya había sido registrada.' : 'La devolución fue revertida mediante movimientos compensatorios.',
            'devolucion' => $resultado['devolucion'],
            'reversion' => $resultado['reversion'],
        ], $resultado['repetida'] ? 200 : 201);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }
}
