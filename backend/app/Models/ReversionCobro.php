<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class ReversionCobro extends Model
{
    protected $table = 'reversiones_cobros';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'cobro_id' => 'integer',
            'usuario_registra_id' => 'integer',
            'caja_id' => 'integer',
            'sesion_caja_id' => 'integer',
            'cuenta_bancaria_id' => 'integer',
            'fecha' => 'date:Y-m-d',
            'tipo_cambio' => 'decimal:10',
            'importe' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
            'diferencia_cambio' => 'decimal:2',
            'revertido_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las reversiones financieras son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las reversiones financieras no se eliminan.'));
    }

    public function cobro(): BelongsTo
    {
        return $this->belongsTo(Cobro::class, 'cobro_id');
    }

    public function usuarioRegistra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_registra_id');
    }

    public function movimiento(): HasOne
    {
        return $this->hasOne(MovimientoTesoreria::class, 'reversion_cobro_id');
    }
}
