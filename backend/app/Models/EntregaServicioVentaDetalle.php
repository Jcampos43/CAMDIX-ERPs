<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class EntregaServicioVentaDetalle extends Model
{
    protected $table = 'entrega_servicio_venta_detalles';

    protected $fillable = ['entrega_servicio_venta_id', 'pedido_venta_detalle_id', 'cantidad', 'cantidad_cobrable', 'cantidad_bonificada'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'entrega_servicio_venta_id' => 'integer',
            'pedido_venta_detalle_id' => 'integer',
            'cantidad' => 'decimal:6',
            'cantidad_cobrable' => 'decimal:6',
            'cantidad_bonificada' => 'decimal:6',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los detalles de entrega de servicios son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los detalles de entrega de servicios son inmutables.'));
    }

    public function entrega(): BelongsTo
    {
        return $this->belongsTo(EntregaServicioVenta::class, 'entrega_servicio_venta_id');
    }

    public function detallePedido(): BelongsTo
    {
        return $this->belongsTo(PedidoVentaDetalle::class, 'pedido_venta_detalle_id');
    }
}
