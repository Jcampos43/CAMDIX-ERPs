<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class InventarioReservaAsignacion extends Model
{
    protected $table = 'inventario_reserva_asignaciones';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'reserva_id' => 'integer',
            'producto_id' => 'integer',
            'almacen_id' => 'integer',
            'lote_id' => 'integer',
            'serie_id' => 'integer',
            'cantidad_reservada' => 'decimal:6',
            'cantidad_consumida' => 'decimal:6',
            'cantidad_liberada' => 'decimal:6',
            'seleccion_manual' => 'boolean',
            'seleccionado_por' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las asignaciones solo se actualizan mediante el servicio transaccional.'));
        static::deleting(fn (): never => throw new LogicException('Las asignaciones de reservas son historial y no se eliminan.'));
    }

    public function reserva(): BelongsTo
    {
        return $this->belongsTo(InventarioReserva::class, 'reserva_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id')->withTrashed();
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(InventarioLote::class, 'lote_id');
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(InventarioSerie::class, 'serie_id');
    }

    public function seleccionadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seleccionado_por');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(InventarioReservaEventoAsignacion::class, 'asignacion_id')->orderBy('id');
    }
}
