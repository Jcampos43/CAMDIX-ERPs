<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class Pago extends Model
{
    protected $table = 'pagos';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'proveedor_id' => 'integer',
            'caja_id' => 'integer',
            'sesion_caja_id' => 'integer',
            'cuenta_bancaria_id' => 'integer',
            'medio_pago_id' => 'integer',
            'usuario_registra_id' => 'integer',
            'fecha' => 'date:Y-m-d',
            'tipo_cambio' => 'decimal:10',
            'importe_total' => 'decimal:2',
            'importe_total_moneda_base' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los pagos registrados son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los pagos no se eliminan físicamente.'));
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Tercero::class, 'proveedor_id')->withTrashed();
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

    public function medioPago(): BelongsTo
    {
        return $this->belongsTo(MedioPago::class, 'medio_pago_id');
    }

    public function usuarioRegistra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_registra_id');
    }

    public function aplicaciones(): HasMany
    {
        return $this->hasMany(PagoAplicacion::class, 'pago_id');
    }

    public function reversion(): HasOne
    {
        return $this->hasOne(ReversionPago::class, 'pago_id');
    }

    public function reembolsos(): HasMany
    {
        return $this->hasMany(ReembolsoFinanciero::class, 'pago_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoTesoreria::class, 'pago_id');
    }
}
