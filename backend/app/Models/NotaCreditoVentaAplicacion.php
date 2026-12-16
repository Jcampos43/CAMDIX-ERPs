<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class NotaCreditoVentaAplicacion extends Model
{
    protected $table = 'nota_credito_venta_aplicaciones';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'nota_credito_venta_id' => 'integer',
            'cuenta_por_cobrar_id' => 'integer',
            'cuenta_por_cobrar_cuota_id' => 'integer',
            'importe_cuenta' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
            'diferencia_cambio' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las aplicaciones de notas de crédito son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las aplicaciones de notas de crédito no se eliminan.'));
    }

    public function nota(): BelongsTo
    {
        return $this->belongsTo(NotaCreditoVenta::class, 'nota_credito_venta_id');
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaPorCobrar::class, 'cuenta_por_cobrar_id');
    }

    public function cuota(): BelongsTo
    {
        return $this->belongsTo(CuentaPorCobrarCuota::class, 'cuenta_por_cobrar_cuota_id');
    }
}
