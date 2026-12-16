<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class ReversionMovimientoManualTesoreria extends Model
{
    protected $table = 'reversiones_movimientos_manuales';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'movimiento_manual_id' => 'integer',
            'caja_id' => 'integer',
            'sesion_caja_id' => 'integer',
            'cuenta_bancaria_id' => 'integer',
            'usuario_registra_id' => 'integer',
            'fecha' => 'date',
            'tipo_cambio' => 'decimal:10',
            'importe' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
            'revertido_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las reversiones de movimientos manuales son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las reversiones de movimientos manuales no se eliminan.'));
    }
}
