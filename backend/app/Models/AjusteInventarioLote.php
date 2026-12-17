<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AjusteInventarioLote extends Model
{
    protected $table = 'ajustes_inventario_lotes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'ajuste_id' => 'integer',
            'almacen_id' => 'integer',
            'producto_id' => 'integer',
            'lote_id' => 'integer',
            'cantidad_sistema' => 'decimal:6',
            'cantidad_contada' => 'decimal:6',
            'fecha_ingreso' => 'date:Y-m-d',
            'fecha_vencimiento' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('El snapshot de lotes del conteo es inmutable.'));
        static::deleting(fn (): never => throw new LogicException('El snapshot de lotes del conteo es inmutable.'));
    }

    public function ajuste(): BelongsTo
    {
        return $this->belongsTo(AjusteInventario::class, 'ajuste_id');
    }
}
