<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InventarioReservaEventoAsignacion extends Model
{
    public $timestamps = false;

    protected $table = 'inventario_reserva_evento_asignaciones';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'evento_id' => 'integer',
            'asignacion_id' => 'integer',
            'producto_id' => 'integer',
            'lote_id' => 'integer',
            'serie_id' => 'integer',
            'cantidad' => 'decimal:6',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('El detalle histórico de una reserva es inmutable.'));
        static::deleting(fn (): never => throw new LogicException('El detalle histórico de una reserva no se elimina.'));
    }

    public function evento(): BelongsTo
    {
        return $this->belongsTo(InventarioReservaEvento::class, 'evento_id');
    }

    public function asignacion(): BelongsTo
    {
        return $this->belongsTo(InventarioReservaAsignacion::class, 'asignacion_id');
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(InventarioLote::class, 'lote_id');
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(InventarioSerie::class, 'serie_id');
    }
}
