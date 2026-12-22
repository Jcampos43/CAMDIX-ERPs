<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class MovimientoInventarioSerie extends Model
{
    protected $table = 'movimiento_inventario_series';

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'movimiento_id' => 'integer',
            'almacen_id' => 'integer',
            'producto_id' => 'integer',
            'serie_id' => 'integer',
            'seleccion_manual' => 'boolean',
            'seleccionado_por' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('La trazabilidad de series es inmutable.'));
        static::deleting(fn (): never => throw new LogicException('La trazabilidad de series es inmutable.'));
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(InventarioSerie::class, 'serie_id');
    }

    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoInventario::class, 'movimiento_id');
    }
}
