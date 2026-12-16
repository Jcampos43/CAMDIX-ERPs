<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class LineaExtractoBancario extends Model
{
    protected $table = 'lineas_extracto_bancario';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'extracto_bancario_id' => 'integer',
            'numero_linea' => 'integer',
            'fecha' => 'date:Y-m-d',
            'importe' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las lÃ­neas de extracto son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las lÃ­neas de extracto no se eliminan.'));
    }

    public function extracto(): BelongsTo
    {
        return $this->belongsTo(ExtractoBancario::class, 'extracto_bancario_id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(ConciliacionBancaria::class, 'linea_extracto_bancario_id')->orderBy('id');
    }
}
