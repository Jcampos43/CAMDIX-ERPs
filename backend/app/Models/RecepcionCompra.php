<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class RecepcionCompra extends Model
{
    protected $table = 'recepciones_compra';

    protected $fillable = [
        'orden_compra_id',
        'almacen_id',
        'usuario_id',
        'numero',
        'fecha',
        'documento_tipo_proveedor',
        'documento_serie_proveedor',
        'documento_numero_proveedor',
        'fecha_documento_proveedor',
        'observacion',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'orden_compra_id' => 'integer',
            'almacen_id' => 'integer',
            'usuario_id' => 'integer',
            'fecha' => 'date:Y-m-d',
            'fecha_documento_proveedor' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las recepciones de compra son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las recepciones de compra son inmutables.'));
    }

    public function ordenCompra(): BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class, 'orden_compra_id');
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id')->withTrashed();
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(RecepcionCompraDetalle::class, 'recepcion_compra_id');
    }

    public function devoluciones(): HasMany
    {
        return $this->hasMany(DevolucionCompra::class, 'recepcion_compra_id');
    }
}
