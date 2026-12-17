<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class MovimientoInventario extends Model
{
    protected $table = 'movimientos_inventario';

    protected $fillable = [
        'almacen_id',
        'producto_id',
        'tipo',
        'cantidad',
        'costo_unitario',
        'costo_total',
        'cantidad_anterior',
        'cantidad_posterior',
        'costo_promedio_anterior',
        'costo_promedio_posterior',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'operacion_id' => 'integer',
            'almacen_id' => 'integer',
            'producto_id' => 'integer',
            'cantidad' => 'decimal:6',
            'costo_unitario' => 'decimal:10',
            'costo_total' => 'decimal:10',
            'cantidad_anterior' => 'decimal:6',
            'cantidad_posterior' => 'decimal:6',
            'costo_promedio_anterior' => 'decimal:10',
            'costo_promedio_posterior' => 'decimal:10',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los movimientos de inventario son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los movimientos de inventario son inmutables.'));
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function operacion(): BelongsTo
    {
        return $this->belongsTo(OperacionInventario::class, 'operacion_id');
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id')->withTrashed();
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    public function asignacionesLotes(): HasMany
    {
        return $this->hasMany(MovimientoInventarioLote::class, 'movimiento_id');
    }

    public function asignacionesSeries(): HasMany
    {
        return $this->hasMany(MovimientoInventarioSerie::class, 'movimiento_id');
    }
}
