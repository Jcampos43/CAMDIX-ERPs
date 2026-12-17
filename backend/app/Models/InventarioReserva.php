<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class InventarioReserva extends Model
{
    protected $table = 'inventario_reservas';

    protected $fillable = [
        'pedido_venta_id',
        'pedido_venta_detalle_id',
        'almacen_id',
        'producto_id',
        'usuario_id',
        'cantidad_reservada',
        'cantidad_consumida',
        'cantidad_liberada',
        'estado',
        'clave_idempotencia',
        'hash_solicitud',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'pedido_venta_id' => 'integer',
            'pedido_venta_detalle_id' => 'integer',
            'almacen_id' => 'integer',
            'producto_id' => 'integer',
            'usuario_id' => 'integer',
            'cantidad_reservada' => 'decimal:6',
            'cantidad_consumida' => 'decimal:6',
            'cantidad_liberada' => 'decimal:6',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las reservas solo se actualizan mediante el servicio transaccional.'));
        static::deleting(fn (): never => throw new LogicException('Las reservas de inventario son historial operativo y no se eliminan.'));
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(PedidoVenta::class, 'pedido_venta_id');
    }

    public function detallePedido(): BelongsTo
    {
        return $this->belongsTo(PedidoVentaDetalle::class, 'pedido_venta_detalle_id');
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id')->withTrashed();
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(InventarioReservaEvento::class, 'reserva_id')->orderBy('id');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(InventarioReservaAsignacion::class, 'reserva_id')->orderBy('id');
    }
}
