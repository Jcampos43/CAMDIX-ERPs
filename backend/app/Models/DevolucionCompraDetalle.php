<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class DevolucionCompraDetalle extends Model
{
    protected $table = 'devolucion_compra_detalles';

    protected $fillable = [
        'devolucion_compra_id',
        'recepcion_compra_id',
        'recepcion_compra_detalle_id',
        'operacion_inventario_id',
        'cantidad',
        'costo_unitario',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'devolucion_compra_id' => 'integer',
            'recepcion_compra_id' => 'integer',
            'recepcion_compra_detalle_id' => 'integer',
            'operacion_inventario_id' => 'integer',
            'cantidad' => 'decimal:6',
            'costo_unitario' => 'decimal:10',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los detalles de devolución de compra son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los detalles de devolución de compra son inmutables.'));
    }

    public function devolucion(): BelongsTo
    {
        return $this->belongsTo(DevolucionCompra::class, 'devolucion_compra_id');
    }

    public function detalleRecepcion(): BelongsTo
    {
        return $this->belongsTo(RecepcionCompraDetalle::class, 'recepcion_compra_detalle_id');
    }

    public function operacionInventario(): BelongsTo
    {
        return $this->belongsTo(OperacionInventario::class, 'operacion_inventario_id');
    }
}
