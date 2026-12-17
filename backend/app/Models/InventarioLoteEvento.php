<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InventarioLoteEvento extends Model
{
    protected $table = 'inventario_lotes_eventos';

    protected $fillable = ['tipo', 'estado_anterior', 'estado_posterior', 'motivo'];

    protected function casts(): array
    {
        return ['empresa_id' => 'integer', 'lote_id' => 'integer', 'movimiento_id' => 'integer', 'usuario_id' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los eventos de lote son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los eventos de lote son inmutables.'));
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(InventarioLote::class, 'lote_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoInventario::class, 'movimiento_id');
    }
}
