<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ReversionDevolucionVentaDetalle extends Model
{
    protected $table = 'reversion_devolucion_venta_detalles';

    protected $fillable = [
        'empresa_id',
        'devolucion_venta_id',
        'devolucion_venta_detalle_id',
        'operacion_inventario_id',
        'cantidad',
        'cantidad_bonificada',
        'costo_unitario',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'reversion_devolucion_venta_id' => 'integer',
            'devolucion_venta_id' => 'integer',
            'devolucion_venta_detalle_id' => 'integer',
            'operacion_inventario_id' => 'integer',
            'cantidad' => 'decimal:6',
            'cantidad_bonificada' => 'decimal:6',
            'costo_unitario' => 'decimal:10',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las líneas de reversión de venta son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las líneas de reversión de venta son inmutables.'));
    }

    public function reversion(): BelongsTo
    {
        return $this->belongsTo(ReversionDevolucionVenta::class, 'reversion_devolucion_venta_id');
    }

    public function detalleDevolucion(): BelongsTo
    {
        return $this->belongsTo(DevolucionVentaDetalle::class, 'devolucion_venta_detalle_id');
    }

    public function operacionInventario(): BelongsTo
    {
        return $this->belongsTo(OperacionInventario::class, 'operacion_inventario_id');
    }
}
