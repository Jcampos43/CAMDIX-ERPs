<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class CuentaPorPagar extends Model
{
    protected $table = 'cuentas_por_pagar';

    protected $fillable = [
        'factura_proveedor_id',
        'proveedor_id',
        'moneda',
        'tipo_cambio',
        'total',
        'total_moneda_base',
        'reconocida_at',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'factura_proveedor_id' => 'integer',
            'proveedor_id' => 'integer',
            'tipo_cambio' => 'decimal:8',
            'total' => 'decimal:2',
            'total_moneda_base' => 'decimal:2',
            'reconocida_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las cuentas por pagar son registros financieros inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las cuentas por pagar no se eliminan físicamente.'));
    }

    public function facturaProveedor(): BelongsTo
    {
        return $this->belongsTo(FacturaProveedor::class, 'factura_proveedor_id');
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Tercero::class, 'proveedor_id');
    }

    public function cuotas(): HasMany
    {
        return $this->hasMany(CuentaPorPagarCuota::class, 'cuenta_por_pagar_id');
    }
}
