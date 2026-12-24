<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudCompraDetalle extends Model
{
    protected $table = 'solicitudes_compra_detalles';

    protected $fillable = ['producto_id', 'unidad_medida_id', 'cantidad_requerida', 'observacion'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'solicitud_compra_id' => 'integer',
            'producto_id' => 'integer',
            'unidad_medida_id' => 'integer',
            'cantidad_requerida' => 'decimal:6',
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudCompra::class, 'solicitud_compra_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_medida_id');
    }
}
