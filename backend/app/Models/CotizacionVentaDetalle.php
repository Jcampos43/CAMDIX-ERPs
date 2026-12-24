<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CotizacionVentaDetalle extends Model
{
    protected $table = 'cotizacion_venta_detalles';

    protected $fillable = [
        'cotizacion_venta_id',
        'producto_id',
        'tipo_producto',
        'tipo_afectacion_tributaria',
        'codigo_producto',
        'nombre_producto',
        'simbolo_unidad',
        'codigo_unidad_sunat',
        'cantidad',
        'cantidad_bonificada',
        'precio_unitario',
        'subtotal',
        'porcentaje_descuento',
        'descuento',
        'descuento_documento',
        'base_imponible',
        'nombre_afectacion_tributaria',
        'porcentaje_impuesto',
        'impuesto',
        'total',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'cotizacion_venta_id' => 'integer',
            'producto_id' => 'integer',
            'cantidad' => 'decimal:6',
            'cantidad_bonificada' => 'decimal:6',
            'precio_unitario' => 'decimal:10',
            'subtotal' => 'decimal:10',
            'porcentaje_descuento' => 'decimal:4',
            'descuento' => 'decimal:10',
            'descuento_documento' => 'decimal:10',
            'base_imponible' => 'decimal:10',
            'porcentaje_impuesto' => 'decimal:4',
            'impuesto' => 'decimal:10',
            'total' => 'decimal:10',
        ];
    }

    public function cotizacion(): BelongsTo
    {
        return $this->belongsTo(CotizacionVenta::class, 'cotizacion_venta_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }
}
