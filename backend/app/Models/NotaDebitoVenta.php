<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class NotaDebitoVenta extends Model
{
    protected $table = 'notas_debito_venta';

    protected $hidden = ['clave_idempotencia', 'solicitud_hash'];

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'documento_financiero_venta_id' => 'integer',
            'cuenta_por_cobrar_id' => 'integer',
            'serie_documento_id' => 'integer',
            'correlativo' => 'integer',
            'usuario_registra_id' => 'integer',
            'fecha' => 'date:Y-m-d',
            'tipo_cambio' => 'decimal:10',
            'importe_total' => 'decimal:2',
            'importe_total_moneda_base' => 'decimal:2',
            'confirmado_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las notas de débito confirmadas son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las notas de débito confirmadas no se eliminan físicamente.'));
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(DocumentoFinancieroVenta::class, 'documento_financiero_venta_id');
    }

    public function cuentaPorCobrar(): BelongsTo
    {
        return $this->belongsTo(CuentaPorCobrar::class, 'cuenta_por_cobrar_id');
    }

    public function cuota(): HasOne
    {
        return $this->hasOne(CuentaPorCobrarCuota::class, 'nota_debito_venta_id');
    }

    public function usuarioRegistra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_registra_id');
    }

    public function serieDocumento(): BelongsTo
    {
        return $this->belongsTo(SerieDocumento::class, 'serie_documento_id');
    }

    public function reversion(): HasOne
    {
        return $this->hasOne(ReversionNotaDebitoVenta::class, 'nota_debito_venta_id');
    }
}
