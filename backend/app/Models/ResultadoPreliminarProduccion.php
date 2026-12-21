<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class ResultadoPreliminarProduccion extends Model
{
    protected $table = 'resultados_preliminares_produccion';

    protected $fillable = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'orden_produccion_id' => 'integer',
            'usuario_id' => 'integer',
            'cantidad' => 'decimal:6',
            'fecha_produccion' => 'date:Y-m-d',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los resultados preliminares de produccion son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los resultados preliminares de produccion se conservan como historial.'));
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(OrdenProduccion::class, 'orden_produccion_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function reversion(): HasOne
    {
        return $this->hasOne(ReversionResultadoPreliminarProduccion::class, 'resultado_id', 'id');
    }
}
