<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class DevolucionCompra extends Model
{
    protected $table = 'devoluciones_compra';

    protected $hidden = ['clave_idempotencia', 'hash_solicitud'];

    protected $fillable = [
        'orden_compra_id',
        'recepcion_compra_id',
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
            'orden_compra_id' => 'integer',
            'recepcion_compra_id' => 'integer',
            'serie_documento_id' => 'integer',
            'correlativo' => 'integer',
            'usuario_id' => 'integer',
            'fecha' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las devoluciones de compra son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las devoluciones de compra son inmutables.'));
    }

    public function ordenCompra(): BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class, 'orden_compra_id');
    }

    public function recepcion(): BelongsTo
    {
        return $this->belongsTo(RecepcionCompra::class, 'recepcion_compra_id');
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
        return $this->hasMany(DevolucionCompraDetalle::class, 'devolucion_compra_id');
    }

    public function reversion(): HasOne
    {
        return $this->hasOne(ReversionDevolucionCompra::class, 'devolucion_compra_id');
    }
}
