<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class PagoAplicacion extends Model
{
    protected $table = 'pago_aplicaciones';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'pago_id' => 'integer',
            'cuenta_por_pagar_id' => 'integer',
            'cuenta_por_pagar_cuota_id' => 'integer',
            'importe_operacion' => 'decimal:2',
            'importe_cuenta' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
            'diferencia_cambio' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las aplicaciones de pago son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las aplicaciones de pago no se eliminan.'));
    }

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'pago_id');
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaPorPagar::class, 'cuenta_por_pagar_id');
    }

    public function cuota(): BelongsTo
    {
        return $this->belongsTo(CuentaPorPagarCuota::class, 'cuenta_por_pagar_cuota_id');
    }

    public function reversiones(): HasMany
    {
        return $this->hasMany(ReversionAplicacionPago::class, 'pago_aplicacion_id');
    }
}
