<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CancelacionComprobanteContableBorrador extends Model
{
    public $timestamps = false;

    protected $table = 'cancelaciones_comprobantes_contables_borrador';

    protected $hidden = ['empresa_id', 'clave_idempotencia', 'solicitud_hash'];

    protected $fillable = [
        'empresa_id',
        'comprobante_contable_borrador_id',
        'usuario_id',
        'motivo',
        'clave_idempotencia',
        'solicitud_hash',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'comprobante_contable_borrador_id' => 'integer',
            'usuario_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('La auditoria de cancelacion de comprobantes preliminares es inmutable.'));
        static::deleting(fn (): never => throw new LogicException('La auditoria de cancelacion de comprobantes preliminares no se elimina.'));
    }

    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(ComprobanteContableBorrador::class, 'comprobante_contable_borrador_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
