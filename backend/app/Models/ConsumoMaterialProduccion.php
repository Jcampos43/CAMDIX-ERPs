<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ConsumoMaterialProduccion extends Model
{
    public $timestamps = false;

    protected $table = 'consumos_materiales_produccion';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'orden_produccion_id' => 'integer',
            'componente_id' => 'integer',
            'reserva_material_id' => 'integer',
            'producto_id' => 'integer',
            'almacen_id' => 'integer',
            'usuario_id' => 'integer',
            'movimiento_id' => 'integer',
            'cantidad' => 'decimal:6',
            'costo_unitario_snapshot' => 'decimal:10',
            'costo_total_snapshot' => 'decimal:10',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los consumos reales de fabricacion son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los consumos reales de fabricacion son historial operativo.'));
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(OrdenProduccion::class, 'orden_produccion_id');
    }

    public function reserva(): BelongsTo
    {
        return $this->belongsTo(ReservaMaterialProduccion::class, 'reserva_material_id');
    }

    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoInventario::class, 'movimiento_id');
    }
}
