<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class TransferenciaTesoreria extends Model
{
    protected $table = 'transferencias_tesoreria';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'caja_origen_id' => 'integer',
            'sesion_caja_origen_id' => 'integer',
            'cuenta_bancaria_origen_id' => 'integer',
            'caja_destino_id' => 'integer',
            'sesion_caja_destino_id' => 'integer',
            'cuenta_bancaria_destino_id' => 'integer',
            'usuario_registra_id' => 'integer',
            'fecha' => 'date',
            'tipo_cambio' => 'decimal:10',
            'moneda_destino' => 'string',
            'importe_destino' => 'decimal:2',
            'tipo_cambio_destino' => 'decimal:10',
            'importe_destino_moneda_base' => 'decimal:2',
            'tipo_cambio_conversion' => 'decimal:10',
            'diferencia_cambio' => 'decimal:2',
            'importe' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las transferencias de tesorería son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las transferencias de tesorería no se eliminan.'));
    }

    public function reversion(): HasOne
    {
        return $this->hasOne(ReversionTransferenciaTesoreria::class, 'transferencia_id');
    }
}
