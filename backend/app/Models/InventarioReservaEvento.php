<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class InventarioReservaEvento extends Model
{
    public $timestamps = false;

    protected $table = 'inventario_reserva_eventos';

    protected $fillable = [
        'reserva_id',
        'operacion_inventario_id',
        'usuario_id',
        'tipo',
        'cantidad',
        'clave_idempotencia',
        'hash_solicitud',
        'motivo',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'reserva_id' => 'integer',
            'operacion_inventario_id' => 'integer',
            'usuario_id' => 'integer',
            'cantidad' => 'decimal:6',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los eventos de reservas son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los eventos de reservas son inmutables.'));
    }

    public function reserva(): BelongsTo
    {
        return $this->belongsTo(InventarioReserva::class, 'reserva_id');
    }

    public function operacionInventario(): BelongsTo
    {
        return $this->belongsTo(OperacionInventario::class, 'operacion_inventario_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(InventarioReservaEventoAsignacion::class, 'evento_id')->orderBy('id');
    }
}
