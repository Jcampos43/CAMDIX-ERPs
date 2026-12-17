<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class MovimientoInventarioLote extends Model
{
    protected $table = 'movimiento_inventario_lotes';

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'movimiento_id' => 'integer',
            'almacen_id' => 'integer',
            'producto_id' => 'integer',
            'lote_id' => 'integer',
            'cantidad' => 'decimal:6',
            'seleccion_manual' => 'boolean',
            'seleccionado_por' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('La trazabilidad de lotes es inmutable.'));
        static::deleting(fn (): never => throw new LogicException('La trazabilidad de lotes es inmutable.'));
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(InventarioLote::class, 'lote_id');
    }

    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoInventario::class, 'movimiento_id');
    }
}
