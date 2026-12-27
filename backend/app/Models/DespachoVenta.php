<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class DespachoVenta extends Model
{
    protected $table = 'despachos_venta';

    protected $fillable = [
        'pedido_venta_id',
        'almacen_id',
        'sucursal_id',
        'usuario_id',
        'numero',
        'fecha',
        'observacion',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'pedido_venta_id' => 'integer',
            'almacen_id' => 'integer',
            'sucursal_id' => 'integer',
            'usuario_id' => 'integer',
            'fecha' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los despachos de venta son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los despachos de venta son inmutables.'));
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(PedidoVenta::class, 'pedido_venta_id');
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id')->withTrashed();
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class, 'sucursal_id')->withTrashed();
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DespachoVentaDetalle::class, 'despacho_venta_id');
    }

    public function devoluciones(): HasMany
    {
        return $this->hasMany(DevolucionVenta::class, 'despacho_venta_id');
    }
}
