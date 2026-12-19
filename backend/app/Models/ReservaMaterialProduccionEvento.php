<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ReservaMaterialProduccionEvento extends Model
{
    public $timestamps = false;

    protected $table = 'reservas_materiales_produccion_eventos';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'reserva_material_id' => 'integer',
            'usuario_id' => 'integer',
            'cantidad' => 'decimal:6',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los eventos de reservas de materiales son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los eventos de reservas de materiales son inmutables.'));
    }

    public function reserva(): BelongsTo
    {
        return $this->belongsTo(ReservaMaterialProduccion::class, 'reserva_material_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
