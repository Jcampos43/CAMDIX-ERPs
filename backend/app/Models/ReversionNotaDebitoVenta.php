<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ReversionNotaDebitoVenta extends Model
{
    protected $table = 'reversiones_notas_debito_venta';

    protected $hidden = ['clave_idempotencia', 'solicitud_hash'];

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'nota_debito_venta_id' => 'integer',
            'usuario_registra_id' => 'integer',
            'fecha' => 'date:Y-m-d',
            'revertido_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las reversiones de notas de débito son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las reversiones de notas de débito no se eliminan.'));
    }

    public function nota(): BelongsTo
    {
        return $this->belongsTo(NotaDebitoVenta::class, 'nota_debito_venta_id');
    }

    public function usuarioRegistra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_registra_id');
    }
}
