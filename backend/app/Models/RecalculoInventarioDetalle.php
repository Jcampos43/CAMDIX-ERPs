<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecalculoInventarioDetalle extends Model
{
    protected $table = 'recalculo_inventario_detalles';

    protected $fillable = [
        'empresa_id',
        'recalculo_id',
        'movimiento_id',
        'almacen_id',
        'producto_id',
        'fecha_efectiva',
        'sentido',
        'cantidad',
        'cantidad_anterior',
        'cantidad_posterior',
        'costo_unitario',
        'costo_total',
        'costo_promedio_anterior',
        'costo_promedio_posterior',
        'diferencia_valorizada',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'recalculo_id' => 'integer',
            'movimiento_id' => 'integer',
            'almacen_id' => 'integer',
            'producto_id' => 'integer',
            'fecha_efectiva' => 'immutable_datetime',
            'cantidad' => 'decimal:6',
            'cantidad_anterior' => 'decimal:6',
            'cantidad_posterior' => 'decimal:6',
            'costo_unitario' => 'decimal:10',
            'costo_total' => 'decimal:10',
            'costo_promedio_anterior' => 'decimal:10',
            'costo_promedio_posterior' => 'decimal:10',
            'diferencia_valorizada' => 'decimal:10',
        ];
    }

    public function recalculo(): BelongsTo
    {
        return $this->belongsTo(RecalculoInventario::class, 'recalculo_id');
    }

    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoInventario::class, 'movimiento_id');
    }
}
