<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class MovimientoTesoreria extends Model
{
    protected $table = 'movimientos_tesoreria';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'caja_id' => 'integer',
            'sesion_caja_id' => 'integer',
            'cuenta_bancaria_id' => 'integer',
            'cobro_id' => 'integer',
            'pago_id' => 'integer',
            'reversion_cobro_id' => 'integer',
            'reversion_pago_id' => 'integer',
            'reembolso_id' => 'integer',
            'movimiento_manual_id' => 'integer',
            'transferencia_id' => 'integer',
            'reversion_movimiento_manual_id' => 'integer',
            'reversion_transferencia_id' => 'integer',
            'usuario_registra_id' => 'integer',
            'fecha' => 'datetime',
            'tipo_cambio' => 'decimal:10',
            'importe' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los movimientos de tesorería son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los movimientos de tesorería no se eliminan.'));
    }

    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class, 'caja_id');
    }

    public function sesionCaja(): BelongsTo
    {
        return $this->belongsTo(SesionCaja::class, 'sesion_caja_id');
    }

    public function cuentaBancaria(): BelongsTo
    {
        return $this->belongsTo(CuentaBancaria::class, 'cuenta_bancaria_id');
    }

    public function cobro(): BelongsTo
    {
        return $this->belongsTo(Cobro::class, 'cobro_id');
    }

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'pago_id');
    }

    public function reembolso(): BelongsTo
    {
        return $this->belongsTo(ReembolsoFinanciero::class, 'reembolso_id');
    }

    public function movimientoManual(): BelongsTo
    {
        return $this->belongsTo(MovimientoManualTesoreria::class, 'movimiento_manual_id');
    }

    public function transferencia(): BelongsTo
    {
        return $this->belongsTo(TransferenciaTesoreria::class, 'transferencia_id');
    }

    public function reversionMovimientoManual(): BelongsTo
    {
        return $this->belongsTo(ReversionMovimientoManualTesoreria::class, 'reversion_movimiento_manual_id');
    }

    public function reversionTransferencia(): BelongsTo
    {
        return $this->belongsTo(ReversionTransferenciaTesoreria::class, 'reversion_transferencia_id');
    }
}
