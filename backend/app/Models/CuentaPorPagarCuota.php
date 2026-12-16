<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class CuentaPorPagarCuota extends Model
{
    protected $table = 'cuenta_por_pagar_cuotas';

    protected $fillable = [
        'cuenta_por_pagar_id',
        'numero',
        'fecha_vencimiento',
        'porcentaje',
        'importe',
        'importe_moneda_base',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'cuenta_por_pagar_id' => 'integer',
            'numero' => 'integer',
            'fecha_vencimiento' => 'date:Y-m-d',
            'porcentaje' => 'decimal:4',
            'importe' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los vencimientos reconocidos son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los vencimientos reconocidos no se eliminan físicamente.'));
    }

    public function cuentaPorPagar(): BelongsTo
    {
        return $this->belongsTo(CuentaPorPagar::class, 'cuenta_por_pagar_id');
    }

    public function aplicaciones(): HasMany
    {
        return $this->hasMany(PagoAplicacion::class, 'cuenta_por_pagar_cuota_id');
    }
}
