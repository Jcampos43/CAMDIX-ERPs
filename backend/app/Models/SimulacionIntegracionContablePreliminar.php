<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class SimulacionIntegracionContablePreliminar extends Model
{
    protected $table = 'simulaciones_integracion_contable_preliminares';

    protected $fillable = [
        'empresa_id', 'regla_integracion_contable_preliminar_id', 'version', 'clave_idempotencia',
        'hash_solicitud', 'hash_regla', 'hash_cuentas', 'fecha_supuesto', 'codigo_moneda', 'importe_referencia',
        'descripcion_hipotetica', 'snapshot_regla', 'lineas_snapshot', 'usuario_crea_id',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'regla_integracion_contable_preliminar_id' => 'integer',
            'version' => 'integer',
            'importe_referencia' => 'decimal:2',
            'snapshot_regla' => 'array',
            'lineas_snapshot' => 'array',
            'usuario_crea_id' => 'integer',
            'fecha_supuesto' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Los snapshots de simulación contable son inmutables.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Los snapshots de simulación contable conservan historial y no se eliminan.');
        });
    }
}
