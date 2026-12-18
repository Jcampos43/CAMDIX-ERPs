<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrdenProduccionComponente extends Model
{
    protected $table = 'orden_produccion_componentes';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'orden_produccion_id' => 'integer',
            'formula_componente_id' => 'integer',
            'producto_id' => 'integer',
            'unidad_medida_id' => 'integer',
            'numero_linea' => 'integer',
            'cantidad_base' => 'decimal:6',
            'merma_porcentaje' => 'decimal:4',
            'cantidad_requerida' => 'decimal:6',
        ];
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(OrdenProduccion::class, 'orden_produccion_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_medida_id');
    }
}
