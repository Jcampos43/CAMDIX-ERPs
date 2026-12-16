<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FacturaProveedorCuota extends Model
{
    protected $table = 'factura_proveedor_cuotas';

    protected $fillable = [
        'factura_proveedor_id',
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
            'factura_proveedor_id' => 'integer',
            'numero' => 'integer',
            'fecha_vencimiento' => 'date:Y-m-d',
            'porcentaje' => 'decimal:4',
            'importe' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        $validarFacturaEditable = function (FacturaProveedorCuota $cuota): void {
            if ($cuota->factura()->value('estado') === FacturaProveedor::ESTADO_CONFIRMADA) {
                throw new LogicException('No se modifican los vencimientos de una factura confirmada.');
            }
        };

        static::creating($validarFacturaEditable);
        static::updating($validarFacturaEditable);
        static::deleting($validarFacturaEditable);
    }

    public function factura(): BelongsTo
    {
        return $this->belongsTo(FacturaProveedor::class, 'factura_proveedor_id');
    }
}
