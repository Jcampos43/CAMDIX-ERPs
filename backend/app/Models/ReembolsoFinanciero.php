<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class ReembolsoFinanciero extends Model
{
    protected $table = 'reembolsos_financieros';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'cobro_id' => 'integer',
            'pago_id' => 'integer',
            'caja_id' => 'integer',
            'sesion_caja_id' => 'integer',
            'cuenta_bancaria_id' => 'integer',
            'usuario_registra_id' => 'integer',
            'fecha' => 'date:Y-m-d',
            'tipo_cambio' => 'decimal:10',
            'importe' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
            'diferencia_cambio' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los reembolsos financieros son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los reembolsos financieros no se eliminan.'));
    }

    public function cobro(): BelongsTo
    {
        return $this->belongsTo(Cobro::class, 'cobro_id');
    }

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'pago_id');
    }

    public function usuarioRegistra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_registra_id');
    }

    public function movimiento(): HasOne
    {
        return $this->hasOne(MovimientoTesoreria::class, 'reembolso_id');
    }

    public function reversionesAplicacionesCobros(): HasMany
    {
        return $this->hasMany(ReversionAplicacionCobro::class, 'reembolso_id');
    }

    public function reversionesAplicacionesPagos(): HasMany
    {
        return $this->hasMany(ReversionAplicacionPago::class, 'reembolso_id');
    }
}
