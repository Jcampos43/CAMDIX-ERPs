<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class ReversionDevolucionCompra extends Model
{
    protected $table = 'reversiones_devolucion_compra';

    protected $hidden = ['clave_idempotencia', 'hash_solicitud'];

    protected $fillable = [
        'empresa_id',
        'devolucion_compra_id',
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
            'devolucion_compra_id' => 'integer',
            'serie_documento_id' => 'integer',
            'correlativo' => 'integer',
            'usuario_id' => 'integer',
            'fecha' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las reversiones de devoluciones de compra son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las reversiones de devoluciones de compra son inmutables.'));
    }

    public function devolucion(): BelongsTo
    {
        return $this->belongsTo(DevolucionCompra::class, 'devolucion_compra_id');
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
        return $this->hasMany(ReversionDevolucionCompraDetalle::class, 'reversion_devolucion_compra_id');
    }
}
