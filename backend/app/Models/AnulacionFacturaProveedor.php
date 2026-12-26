<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AnulacionFacturaProveedor extends Model
{
    public $timestamps = false;

    protected $table = 'anulaciones_facturas_proveedor';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'factura_proveedor_id' => 'integer',
            'usuario_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las anulaciones de facturas de proveedor son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las anulaciones de facturas de proveedor son inmutables.'));
    }

    public function factura(): BelongsTo
    {
        return $this->belongsTo(FacturaProveedor::class, 'factura_proveedor_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
