<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\NotaVenta;
use App\Models\PedidoVenta;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

class NotaVentaService
{
    public function __construct(private readonly NumeracionDocumentoVentaService $numeracion) {}

    /**
     * Emite una única nota interna después de completar el pedido.
     * Debe invocarse dentro de la transacción que registra la última entrega.
     */
    public function emitir(Empresa $empresa, PedidoVenta $pedido, User $usuario): NotaVenta
    {
        if (DB::connection()->transactionLevel() < 1) {
            throw new LogicException('La nota de venta debe emitirse dentro de la transacción de cumplimiento del pedido.');
        }

        $pedidoBloqueado = $empresa->pedidosVenta()
            ->whereKey($pedido->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if ($pedidoBloqueado->estado !== PedidoVenta::ESTADO_DESPACHADO) {
            abort(409, 'La nota de venta interna se emite cuando el pedido queda completamente atendido.');
        }

        $existente = $empresa->notasVenta()
            ->where('pedido_venta_id', $pedidoBloqueado->getKey())
            ->lockForUpdate()
            ->first();

        if ($existente !== null) {
            return $existente;
        }

        $numeracion = $this->numeracion->reservar($empresa, 'nota_venta');

        return $empresa->notasVenta()->create([
            'pedido_venta_id' => $pedidoBloqueado->getKey(),
            'serie_documento_id' => $numeracion['serie_documento_id'],
            'correlativo' => $numeracion['correlativo'],
            'numero' => $numeracion['numero'],
            'emitida_at' => now(),
            'usuario_emite_id' => $usuario->getKey(),
        ]);
    }
}
