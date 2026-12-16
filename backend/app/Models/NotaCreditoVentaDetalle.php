<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class NotaCreditoVentaDetalle extends Model
{
    protected $table = 'nota_credito_venta_detalles';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'nota_credito_venta_id' => 'integer',
            'devolucion_venta_id' => 'integer',
            'devolucion_venta_detalle_id' => 'integer',
            'documento_financiero_venta_id' => 'integer',
            'documento_financiero_venta_detalle_id' => 'integer',
            'cuenta_por_cobrar_id' => 'integer',
            'cantidad' => 'decimal:6',
            'importe_total' => 'decimal:2',
            'importe_total_moneda_base' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los detalles de notas de crédito son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los detalles de notas de crédito no se eliminan.'));
    }

    public function nota(): BelongsTo
    {
        return $this->belongsTo(NotaCreditoVenta::class, 'nota_credito_venta_id');
    }

    public function detalleDevolucion(): BelongsTo
    {
        return $this->belongsTo(DevolucionVentaDetalle::class, 'devolucion_venta_detalle_id');
    }

    public function detalleDocumento(): BelongsTo
    {
        return $this->belongsTo(DocumentoFinancieroVentaDetalle::class, 'documento_financiero_venta_detalle_id');
    }

    public function cuentaPorCobrar(): BelongsTo
    {
        return $this->belongsTo(CuentaPorCobrar::class, 'cuenta_por_cobrar_id');
    }
}
