<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class FormulaProduccion extends Model
{
    use SoftDeletes;

    protected $table = 'formulas_produccion';

    protected $fillable = ['codigo', 'nombre', 'descripcion', 'activo'];

    protected function casts(): array
    {
        return ['empresa_id' => 'integer', 'producto_id' => 'integer', 'activo' => 'boolean'];
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }

    public function versiones(): HasMany
    {
        return $this->hasMany(FormulaProduccionVersion::class, 'formula_id')->orderByDesc('numero_version');
    }

    public function versionActual(): HasOne
    {
        return $this->hasOne(FormulaProduccionVersion::class, 'formula_id')
            ->ofMany(
                ['numero_version' => 'max', 'id' => 'max'],
                fn ($consulta) => $consulta->where('estado', 'publicada'),
            );
    }
}
