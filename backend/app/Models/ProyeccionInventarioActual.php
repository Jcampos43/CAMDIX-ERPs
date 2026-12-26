<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProyeccionInventarioActual extends Model
{
    protected $table = 'proyecciones_inventario_actuales';

    protected $fillable = [
        'empresa_id',
        'almacen_id',
        'producto_id',
        'recalculo_id',
        'version',
        'cantidad',
        'costo_promedio',
        'valor_total',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'almacen_id' => 'integer',
            'producto_id' => 'integer',
            'recalculo_id' => 'integer',
            'version' => 'integer',
            'cantidad' => 'decimal:6',
            'costo_promedio' => 'decimal:10',
            'valor_total' => 'decimal:10',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function recalculo(): BelongsTo
    {
        return $this->belongsTo(RecalculoInventario::class, 'recalculo_id');
    }
}
