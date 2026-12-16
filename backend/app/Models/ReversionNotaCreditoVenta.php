<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ReversionNotaCreditoVenta extends Model
{
    protected $table = 'reversiones_notas_credito_venta';

    protected $hidden = ['clave_idempotencia', 'solicitud_hash'];

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'nota_credito_venta_id' => 'integer',
            'usuario_registra_id' => 'integer',
            'fecha' => 'date:Y-m-d',
            'revertido_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las reversiones de notas de crédito son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las reversiones de notas de crédito no se eliminan.'));
    }

    public function nota(): BelongsTo
    {
        return $this->belongsTo(NotaCreditoVenta::class, 'nota_credito_venta_id');
    }

    public function usuarioRegistra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_registra_id');
    }
}
