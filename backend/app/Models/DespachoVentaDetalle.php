<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class DespachoVentaDetalle extends Model
{
    protected $table = 'despacho_venta_detalles';

    protected $fillable = [
        'despacho_venta_id',
        'pedido_venta_detalle_id',
        'operacion_inventario_id',
        'cantidad',
        'cantidad_cobrable',
        'cantidad_bonificada',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'despacho_venta_id' => 'integer',
            'pedido_venta_detalle_id' => 'integer',
            'operacion_inventario_id' => 'integer',
            'cantidad' => 'decimal:6',
            'cantidad_cobrable' => 'decimal:6',
            'cantidad_bonificada' => 'decimal:6',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los detalles de despacho son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los detalles de despacho son inmutables.'));
    }

    public function despacho(): BelongsTo
    {
        return $this->belongsTo(DespachoVenta::class, 'despacho_venta_id');
    }

    public function detallePedido(): BelongsTo
    {
        return $this->belongsTo(PedidoVentaDetalle::class, 'pedido_venta_detalle_id');
    }

    public function operacionInventario(): BelongsTo
    {
        return $this->belongsTo(OperacionInventario::class, 'operacion_inventario_id');
    }

    public function devoluciones(): HasMany
    {
        return $this->hasMany(DevolucionVentaDetalle::class, 'despacho_venta_detalle_id');
    }
}
