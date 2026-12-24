<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class DevolucionVentaDetalle extends Model
{
    protected $table = 'devolucion_venta_detalles';

    protected $fillable = [
        'devolucion_venta_id',
        'despacho_venta_id',
        'despacho_venta_detalle_id',
        'operacion_inventario_id',
        'cantidad',
        'cantidad_bonificada',
        'cantidad_facturada_disponible',
        'costo_unitario',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'devolucion_venta_id' => 'integer',
            'despacho_venta_id' => 'integer',
            'despacho_venta_detalle_id' => 'integer',
            'operacion_inventario_id' => 'integer',
            'cantidad' => 'decimal:6',
            'cantidad_bonificada' => 'decimal:6',
            'cantidad_facturada_disponible' => 'decimal:6',
            'costo_unitario' => 'decimal:10',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los detalles de devolución de venta son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los detalles de devolución de venta son inmutables.'));
    }

    public function devolucion(): BelongsTo
    {
        return $this->belongsTo(DevolucionVenta::class, 'devolucion_venta_id');
    }

    public function detalleDespacho(): BelongsTo
    {
        return $this->belongsTo(DespachoVentaDetalle::class, 'despacho_venta_detalle_id');
    }

    public function operacionInventario(): BelongsTo
    {
        return $this->belongsTo(OperacionInventario::class, 'operacion_inventario_id');
    }
}
