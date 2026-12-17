<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FormulaProduccionVersion extends Model
{
    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_PUBLICADA = 'publicada';

    public const ESTADO_REEMPLAZADA = 'reemplazada';

    protected $table = 'formulas_produccion_versiones';

    protected $fillable = [
        'numero_version', 'rendimiento', 'unidad_medida_id', 'estado', 'observacion', 'publicada_at', 'publicada_por',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'formula_id' => 'integer',
            'numero_version' => 'integer',
            'rendimiento' => 'decimal:6',
            'unidad_medida_id' => 'integer',
            'publicada_por' => 'integer',
            'publicada_at' => 'datetime',
        ];
    }

    public function formula(): BelongsTo
    {
        return $this->belongsTo(FormulaProduccion::class, 'formula_id');
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_medida_id');
    }

    public function componentes(): HasMany
    {
        return $this->hasMany(FormulaProduccionComponente::class, 'version_id')->orderBy('numero_linea');
    }
}
