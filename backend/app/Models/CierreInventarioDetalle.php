<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class CierreInventarioDetalle extends Model
{
    protected $table = 'cierres_inventario_detalles';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los detalles de cierre de inventario son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los detalles de cierre de inventario son inmutables.'));
    }

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }
}
