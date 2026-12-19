<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class ReservaMaterialProduccion extends Model
{
    protected $table = 'reservas_materiales_produccion';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'orden_produccion_id' => 'integer',
            'componente_id' => 'integer',
            'producto_id' => 'integer',
            'almacen_id' => 'integer',
            'usuario_id' => 'integer',
            'cantidad_reservada' => 'decimal:6',
            'cantidad_consumida' => 'decimal:6',
            'cantidad_mermada' => 'decimal:6',
            'cantidad_liberada' => 'decimal:6',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las reservas de materiales solo se actualizan mediante el servicio transaccional.'));
        static::deleting(fn (): never => throw new LogicException('Las reservas de materiales son historial operativo y no se eliminan.'));
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(OrdenProduccion::class, 'orden_produccion_id');
    }

    public function componente(): BelongsTo
    {
        return $this->belongsTo(OrdenProduccionComponente::class, 'componente_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id')->withTrashed();
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(ReservaMaterialProduccionEvento::class, 'reserva_material_id')->orderBy('id');
    }
}
