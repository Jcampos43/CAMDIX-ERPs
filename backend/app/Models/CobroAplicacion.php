<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class CobroAplicacion extends Model
{
    protected $table = 'cobro_aplicaciones';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'cobro_id' => 'integer',
            'cuenta_por_cobrar_id' => 'integer',
            'cuenta_por_cobrar_cuota_id' => 'integer',
            'importe_operacion' => 'decimal:2',
            'importe_cuenta' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
            'diferencia_cambio' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las aplicaciones de cobro son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las aplicaciones de cobro no se eliminan.'));
    }

    public function cobro(): BelongsTo
    {
        return $this->belongsTo(Cobro::class, 'cobro_id');
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaPorCobrar::class, 'cuenta_por_cobrar_id');
    }

    public function cuota(): BelongsTo
    {
        return $this->belongsTo(CuentaPorCobrarCuota::class, 'cuenta_por_cobrar_cuota_id');
    }

    public function reversiones(): HasMany
    {
        return $this->hasMany(ReversionAplicacionCobro::class, 'cobro_aplicacion_id');
    }
}
