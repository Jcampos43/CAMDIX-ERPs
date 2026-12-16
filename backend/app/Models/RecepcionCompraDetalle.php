<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class RecepcionCompraDetalle extends Model
{
    protected $table = 'recepcion_compra_detalles';

    protected $fillable = [
        'recepcion_compra_id',
        'compra_detalle_id',
        'operacion_inventario_id',
        'cantidad',
        'costo_unitario',
        'costo_total',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'recepcion_compra_id' => 'integer',
            'compra_detalle_id' => 'integer',
            'operacion_inventario_id' => 'integer',
            'cantidad' => 'decimal:6',
            'costo_unitario' => 'decimal:10',
            'costo_total' => 'decimal:10',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los detalles de recepción de compra son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los detalles de recepción de compra son inmutables.'));
    }

    public function recepcion(): BelongsTo
    {
        return $this->belongsTo(RecepcionCompra::class, 'recepcion_compra_id');
    }

    public function detalleCompra(): BelongsTo
    {
        return $this->belongsTo(CompraDetalle::class, 'compra_detalle_id');
    }

    public function operacionInventario(): BelongsTo
    {
        return $this->belongsTo(OperacionInventario::class, 'operacion_inventario_id');
    }

    public function devoluciones(): HasMany
    {
        return $this->hasMany(DevolucionCompraDetalle::class, 'recepcion_compra_detalle_id');
    }
}
