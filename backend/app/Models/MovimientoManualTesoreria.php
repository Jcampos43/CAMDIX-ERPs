<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class MovimientoManualTesoreria extends Model
{
    protected $table = 'movimientos_manuales_tesoreria';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'caja_id' => 'integer',
            'sesion_caja_id' => 'integer',
            'cuenta_bancaria_id' => 'integer',
            'usuario_registra_id' => 'integer',
            'fecha' => 'date',
            'tipo_cambio' => 'decimal:10',
            'importe' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los movimientos manuales de tesorería son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los movimientos manuales de tesorería no se eliminan.'));
    }

    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class);
    }

    public function sesionCaja(): BelongsTo
    {
        return $this->belongsTo(SesionCaja::class);
    }

    public function cuentaBancaria(): BelongsTo
    {
        return $this->belongsTo(CuentaBancaria::class);
    }

    public function reversion(): HasOne
    {
        return $this->hasOne(ReversionMovimientoManualTesoreria::class, 'movimiento_manual_id');
    }
}
