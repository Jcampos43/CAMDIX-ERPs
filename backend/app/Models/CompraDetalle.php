<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompraDetalle extends Model
{
    protected $table = 'compra_detalles';

    protected $fillable = [
        'orden_compra_id',
        'producto_id',
        'codigo_producto',
        'nombre_producto',
        'simbolo_unidad',
        'cantidad',
        'cantidad_recibida',
        'precio_unitario',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'orden_compra_id' => 'integer',
            'producto_id' => 'integer',
            'cantidad' => 'decimal:6',
            'cantidad_recibida' => 'decimal:6',
            'precio_unitario' => 'decimal:10',
            'subtotal' => 'decimal:10',
        ];
    }

    public function ordenCompra(): BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class, 'orden_compra_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    public function recepciones(): HasMany
    {
        return $this->hasMany(RecepcionCompraDetalle::class, 'compra_detalle_id');
    }
}
