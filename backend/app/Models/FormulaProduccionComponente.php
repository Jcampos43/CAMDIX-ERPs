<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormulaProduccionComponente extends Model
{
    protected $table = 'formulas_produccion_componentes';

    protected $fillable = ['numero_linea', 'producto_id', 'cantidad', 'merma_porcentaje'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'version_id' => 'integer',
            'numero_linea' => 'integer',
            'producto_id' => 'integer',
            'cantidad' => 'decimal:6',
            'merma_porcentaje' => 'decimal:4',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(FormulaProduccionVersion::class, 'version_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }
}
