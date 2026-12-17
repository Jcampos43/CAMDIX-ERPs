<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AjusteInventarioSerie extends Model
{
    protected $table = 'ajustes_inventario_series';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'ajuste_id' => 'integer',
            'almacen_id' => 'integer',
            'producto_id' => 'integer',
            'serie_id' => 'integer',
            'almacen_sistema_id' => 'integer',
            'lote_sistema_id' => 'integer',
            'contada' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('El snapshot de series del conteo es inmutable.'));
        static::deleting(fn (): never => throw new LogicException('El snapshot de series del conteo es inmutable.'));
    }

    public function ajuste(): BelongsTo
    {
        return $this->belongsTo(AjusteInventario::class, 'ajuste_id');
    }
}
