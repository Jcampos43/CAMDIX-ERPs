<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class CuentaPorCobrar extends Model
{
    protected $table = 'cuentas_por_cobrar';

    protected $fillable = [
        'documento_financiero_venta_id',
        'tercero_id',
        'fecha_emision',
        'moneda',
        'tipo_cambio',
        'importe_total',
        'importe_total_moneda_base',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'documento_financiero_venta_id' => 'integer',
            'tercero_id' => 'integer',
            'fecha_emision' => 'date:Y-m-d',
            'tipo_cambio' => 'decimal:10',
            'importe_total' => 'decimal:2',
            'importe_total_moneda_base' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('El saldo original de una cuenta por cobrar es inmutable.'));
        static::deleting(fn (): never => throw new LogicException('Las cuentas por cobrar no se eliminan físicamente.'));
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(DocumentoFinancieroVenta::class, 'documento_financiero_venta_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Tercero::class, 'tercero_id')->withTrashed();
    }

    public function cuotas(): HasMany
    {
        return $this->hasMany(CuentaPorCobrarCuota::class, 'cuenta_por_cobrar_id')->orderBy('numero');
    }

    public function notasDebitoVenta(): HasMany
    {
        return $this->hasMany(NotaDebitoVenta::class, 'cuenta_por_cobrar_id');
    }
}
