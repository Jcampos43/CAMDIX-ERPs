<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FacturaProveedorDetalle extends Model
{
    protected $table = 'factura_proveedor_detalles';

    protected $fillable = [
        'factura_proveedor_id',
        'recepcion_compra_id',
        'compra_detalle_id',
        'cantidad',
        'importe',
        'importe_moneda_base',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'factura_proveedor_id' => 'integer',
            'recepcion_compra_id' => 'integer',
            'compra_detalle_id' => 'integer',
            'cantidad' => 'decimal:6',
            'importe' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FacturaProveedorDetalle $detalle): void {
            if ($detalle->factura()?->value('estado') === FacturaProveedor::ESTADO_CONFIRMADA) {
                throw new LogicException('No se modifican los detalles de una factura confirmada.');
            }
        });

        static::updating(function (FacturaProveedorDetalle $detalle): void {
            if ($detalle->factura()->value('estado') === FacturaProveedor::ESTADO_CONFIRMADA) {
                throw new LogicException('No se modifican los detalles de una factura confirmada.');
            }
        });

        static::deleting(function (FacturaProveedorDetalle $detalle): void {
            if ($detalle->factura()->value('estado') === FacturaProveedor::ESTADO_CONFIRMADA) {
                throw new LogicException('No se eliminan los detalles de una factura confirmada.');
            }
        });
    }

    public function factura(): BelongsTo
    {
        return $this->belongsTo(FacturaProveedor::class, 'factura_proveedor_id');
    }

    public function recepcion(): BelongsTo
    {
        return $this->belongsTo(RecepcionCompra::class, 'recepcion_compra_id');
    }

    public function detalleCompra(): BelongsTo
    {
        return $this->belongsTo(CompraDetalle::class, 'compra_detalle_id');
    }
}
