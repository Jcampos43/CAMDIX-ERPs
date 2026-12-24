<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class CierreInventarioEvento extends Model
{
    public $timestamps = false;

    protected $table = 'cierres_inventario_eventos';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los eventos de cierre de inventario son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los eventos de cierre de inventario son inmutables.'));
    }

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
