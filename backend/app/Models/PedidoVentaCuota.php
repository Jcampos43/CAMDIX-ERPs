<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PedidoVentaCuota extends Model
{
    protected $table = 'pedido_venta_cuotas';

    protected $fillable = [
        'pedido_venta_id',
        'numero',
        'fecha_vencimiento',
        'porcentaje',
        'importe',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $cuota) => $cuota->validarPedidoEnBorrador());
        static::updating(fn (self $cuota) => $cuota->validarPedidoEnBorrador());
        static::deleting(fn (self $cuota) => $cuota->validarPedidoEnBorrador());
    }

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'pedido_venta_id' => 'integer',
            'numero' => 'integer',
            'fecha_vencimiento' => 'date:Y-m-d',
            'porcentaje' => 'decimal:4',
            'importe' => 'decimal:10',
        ];
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(PedidoVenta::class, 'pedido_venta_id');
    }

    private function validarPedidoEnBorrador(): void
    {
        $estado = PedidoVenta::query()
            ->whereKey($this->pedido_venta_id)
            ->where('empresa_id', $this->empresa_id)
            ->value('estado');

        if ($estado !== PedidoVenta::ESTADO_BORRADOR) {
            throw new LogicException('El cronograma de pagos del pedido no es modificable fuera del estado borrador.');
        }
    }
}
