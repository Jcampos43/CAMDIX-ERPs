<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class RecepcionTrasladoInventario extends Model
{
    protected $table = 'traslados_inventario_recepciones';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'traslado_id' => 'integer',
            'operacion_id' => 'integer',
            'movimiento_id' => 'integer',
            'usuario_id' => 'integer',
            'cantidad' => 'decimal:6',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las recepciones de traslados son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las recepciones de traslados son inmutables.'));
    }

    public function traslado(): BelongsTo
    {
        return $this->belongsTo(TrasladoInventario::class, 'traslado_id');
    }

    public function operacion(): BelongsTo
    {
        return $this->belongsTo(OperacionInventario::class, 'operacion_id');
    }

    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoInventario::class, 'movimiento_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
