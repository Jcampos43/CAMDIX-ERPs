<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListaPrecioDetalle extends Model
{
    protected $table = 'lista_precio_detalles';

    protected $fillable = ['producto_id', 'precio_unitario'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'lista_precio_id' => 'integer',
            'producto_id' => 'integer',
            'precio_unitario' => 'decimal:2',
        ];
    }

    public function lista(): BelongsTo
    {
        return $this->belongsTo(ListaPrecio::class, 'lista_precio_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }
}
