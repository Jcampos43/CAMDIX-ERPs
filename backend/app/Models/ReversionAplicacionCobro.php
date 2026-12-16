<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ReversionAplicacionCobro extends Model
{
    protected $table = 'reversiones_aplicaciones_cobros';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'reembolso_id' => 'integer',
            'cobro_aplicacion_id' => 'integer',
            'fecha' => 'date:Y-m-d',
            'importe_operacion' => 'decimal:2',
            'importe_cuenta' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
            'diferencia_cambio' => 'decimal:2',
            'tipo_cambio_operacion' => 'decimal:10',
            'tipo_cambio_cuenta' => 'decimal:10',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las reversiones de aplicaciones son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las reversiones de aplicaciones no se eliminan.'));
    }

    public function reembolso(): BelongsTo
    {
        return $this->belongsTo(ReembolsoFinanciero::class, 'reembolso_id');
    }

    public function aplicacion(): BelongsTo
    {
        return $this->belongsTo(CobroAplicacion::class, 'cobro_aplicacion_id');
    }
}
