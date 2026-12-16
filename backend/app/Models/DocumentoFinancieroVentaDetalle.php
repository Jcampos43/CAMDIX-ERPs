<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class DocumentoFinancieroVentaDetalle extends Model
{
    protected $table = 'documento_financiero_venta_detalles';

    protected $fillable = [
        'documento_financiero_venta_id',
        'pedido_venta_detalle_id',
        'codigo_producto',
        'nombre_producto',
        'simbolo_unidad',
        'codigo_unidad_sunat',
        'cantidad',
        'precio_unitario',
        'subtotal',
        'descuento',
        'descuento_documento',
        'base_imponible',
        'tipo_afectacion_tributaria',
        'nombre_afectacion_tributaria',
        'porcentaje_impuesto',
        'impuesto',
        'total',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'documento_financiero_venta_id' => 'integer',
            'pedido_venta_detalle_id' => 'integer',
            'cantidad' => 'decimal:6',
            'precio_unitario' => 'decimal:10',
            'subtotal' => 'decimal:2',
            'descuento' => 'decimal:2',
            'descuento_documento' => 'decimal:2',
            'base_imponible' => 'decimal:2',
            'porcentaje_impuesto' => 'decimal:4',
            'impuesto' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los detalles de documentos financieros son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los detalles de documentos financieros no se eliminan.'));
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(DocumentoFinancieroVenta::class, 'documento_financiero_venta_id');
    }

    public function detallePedido(): BelongsTo
    {
        return $this->belongsTo(PedidoVentaDetalle::class, 'pedido_venta_detalle_id');
    }
}
