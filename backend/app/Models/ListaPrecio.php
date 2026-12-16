<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ListaPrecio extends Model
{
    use SoftDeletes;

    protected $table = 'listas_precios';

    protected $fillable = ['codigo', 'nombre', 'moneda', 'vigente_desde', 'vigente_hasta', 'activo'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'vigente_desde' => 'date:Y-m-d',
            'vigente_hasta' => 'date:Y-m-d',
            'activo' => 'boolean',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(ListaPrecioDetalle::class, 'lista_precio_id');
    }

    public function pedidosVenta(): HasMany
    {
        return $this->hasMany(PedidoVenta::class, 'lista_precio_id');
    }
}
