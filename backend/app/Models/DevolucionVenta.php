<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class DevolucionVenta extends Model
{
    protected $table = 'devoluciones_venta';

    protected $hidden = ['clave_idempotencia', 'hash_solicitud'];

    protected $fillable = [
        'pedido_venta_id',
        'despacho_venta_id',
        'serie_documento_id',
        'correlativo',
        'usuario_id',
        'numero',
        'clave_idempotencia',
        'hash_solicitud',
        'fecha',
        'observacion',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'pedido_venta_id' => 'integer',
            'despacho_venta_id' => 'integer',
            'serie_documento_id' => 'integer',
            'correlativo' => 'integer',
            'usuario_id' => 'integer',
            'fecha' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las devoluciones de venta son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las devoluciones de venta son inmutables.'));
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(PedidoVenta::class, 'pedido_venta_id');
    }

    public function despacho(): BelongsTo
    {
        return $this->belongsTo(DespachoVenta::class, 'despacho_venta_id');
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(SerieDocumento::class, 'serie_documento_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DevolucionVentaDetalle::class, 'devolucion_venta_id');
    }

    public function reversion(): HasOne
    {
        return $this->hasOne(ReversionDevolucionVenta::class, 'devolucion_venta_id');
    }

    public function notaCreditoVenta(): HasOne
    {
        return $this->hasOne(NotaCreditoVenta::class, 'devolucion_venta_id');
    }
}
