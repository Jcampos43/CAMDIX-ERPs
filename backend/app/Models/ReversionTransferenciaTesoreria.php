<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class ReversionTransferenciaTesoreria extends Model
{
    protected $table = 'reversiones_transferencias_tesoreria';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'transferencia_id' => 'integer',
            'caja_origen_id' => 'integer',
            'sesion_caja_origen_id' => 'integer',
            'cuenta_bancaria_origen_id' => 'integer',
            'caja_destino_id' => 'integer',
            'sesion_caja_destino_id' => 'integer',
            'cuenta_bancaria_destino_id' => 'integer',
            'usuario_registra_id' => 'integer',
            'fecha' => 'date',
            'moneda' => 'string',
            'tipo_cambio' => 'decimal:10',
            'moneda_destino' => 'string',
            'importe_destino' => 'decimal:2',
            'tipo_cambio_destino' => 'decimal:10',
            'importe_destino_moneda_base' => 'decimal:2',
            'tipo_cambio_conversion' => 'decimal:10',
            'diferencia_cambio' => 'decimal:2',
            'importe' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
            'revertido_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las reversiones de transferencias son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las reversiones de transferencias no se eliminan.'));
    }
}
