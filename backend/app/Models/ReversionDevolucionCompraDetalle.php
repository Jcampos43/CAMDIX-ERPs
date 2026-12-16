<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ReversionDevolucionCompraDetalle extends Model
{
    protected $table = 'reversion_devolucion_compra_detalles';

    protected $fillable = [
        'empresa_id',
        'devolucion_compra_id',
        'devolucion_compra_detalle_id',
        'operacion_inventario_id',
        'cantidad',
        'costo_unitario',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'reversion_devolucion_compra_id' => 'integer',
            'devolucion_compra_id' => 'integer',
            'devolucion_compra_detalle_id' => 'integer',
            'operacion_inventario_id' => 'integer',
            'cantidad' => 'decimal:6',
            'costo_unitario' => 'decimal:10',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las líneas de reversión de compra son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las líneas de reversión de compra son inmutables.'));
    }

    public function reversion(): BelongsTo
    {
        return $this->belongsTo(ReversionDevolucionCompra::class, 'reversion_devolucion_compra_id');
    }

    public function detalleDevolucion(): BelongsTo
    {
        return $this->belongsTo(DevolucionCompraDetalle::class, 'devolucion_compra_detalle_id');
    }

    public function operacionInventario(): BelongsTo
    {
        return $this->belongsTo(OperacionInventario::class, 'operacion_inventario_id');
    }
}
