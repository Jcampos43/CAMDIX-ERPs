<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class NotaVenta extends Model
{
    protected $table = 'notas_venta';

    protected $fillable = [
        'pedido_venta_id',
        'serie_documento_id',
        'correlativo',
        'numero',
        'emitida_at',
        'usuario_emite_id',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'pedido_venta_id' => 'integer',
            'serie_documento_id' => 'integer',
            'correlativo' => 'integer',
            'usuario_emite_id' => 'integer',
            'emitida_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las notas de venta son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las notas de venta son inmutables.'));
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(PedidoVenta::class, 'pedido_venta_id');
    }

    public function serieDocumento(): BelongsTo
    {
        return $this->belongsTo(SerieDocumento::class, 'serie_documento_id');
    }

    public function usuarioEmite(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_emite_id');
    }
}
