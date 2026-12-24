<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class SimulacionCostoProduccionPreliminar extends Model
{
    protected $table = 'simulaciones_costos_produccion_preliminares';

    protected $fillable = [
        'empresa_id', 'orden_produccion_id', 'usuario_id', 'version', 'politica_version',
        'estado', 'clave_idempotencia', 'hash_solicitud', 'hash_snapshot', 'snapshot', 'created_at',
    ];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'orden_produccion_id' => 'integer',
            'usuario_id' => 'integer',
            'version' => 'integer',
            'politica_version' => 'integer',
            'snapshot' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las simulaciones de costo de produccion son snapshots inmutables.'));
        static::deleting(fn (): never => throw new LogicException('El historial de simulaciones de costo de produccion se conserva.'));
    }
}
