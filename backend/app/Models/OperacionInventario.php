<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class OperacionInventario extends Model
{
    protected $table = 'operaciones_inventario';

    protected $fillable = [
        'usuario_id',
        'tipo',
        'fecha_efectiva',
        'referencia',
        'observacion',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'usuario_id' => 'integer',
            'fecha_efectiva' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las operaciones de inventario son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las operaciones de inventario son inmutables.'));
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'operacion_id');
    }
}
