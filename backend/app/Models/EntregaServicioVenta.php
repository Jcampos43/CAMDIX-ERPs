<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class EntregaServicioVenta extends Model
{
    protected $table = 'entregas_servicio_venta';

    protected $fillable = ['pedido_venta_id', 'usuario_id', 'numero', 'fecha', 'observacion'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'pedido_venta_id' => 'integer',
            'usuario_id' => 'integer',
            'fecha' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las entregas de servicios de venta son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las entregas de servicios de venta son inmutables.'));
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(PedidoVenta::class, 'pedido_venta_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(EntregaServicioVentaDetalle::class, 'entrega_servicio_venta_id');
    }
}
