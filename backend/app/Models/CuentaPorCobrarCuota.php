<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class CuentaPorCobrarCuota extends Model
{
    protected $table = 'cuentas_por_cobrar_cuotas';

    protected $fillable = ['cuenta_por_cobrar_id', 'numero', 'fecha_vencimiento', 'porcentaje', 'importe', 'importe_moneda_base'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'cuenta_por_cobrar_id' => 'integer',
            'numero' => 'integer',
            'fecha_vencimiento' => 'date:Y-m-d',
            'porcentaje' => 'decimal:4',
            'importe' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los vencimientos originales son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los vencimientos originales no se eliminan.'));
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaPorCobrar::class, 'cuenta_por_cobrar_id');
    }

    public function aplicaciones(): HasMany
    {
        return $this->hasMany(CobroAplicacion::class, 'cuenta_por_cobrar_cuota_id');
    }

    public function aplicacionesNotasCredito(): HasMany
    {
        return $this->hasMany(NotaCreditoVentaAplicacion::class, 'cuenta_por_cobrar_cuota_id');
    }

    public function notaDebitoVenta(): BelongsTo
    {
        return $this->belongsTo(NotaDebitoVenta::class, 'nota_debito_venta_id');
    }
}
