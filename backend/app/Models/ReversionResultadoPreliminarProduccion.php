<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ReversionResultadoPreliminarProduccion extends Model
{
    protected $table = 'reversiones_resultados_preliminares_produccion';

    protected $fillable = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'resultado_id' => 'integer',
            'usuario_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las reversiones de resultados preliminares son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las reversiones de resultados preliminares se conservan como historial.'));
    }

    public function resultado(): BelongsTo
    {
        return $this->belongsTo(ResultadoPreliminarProduccion::class, 'resultado_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
