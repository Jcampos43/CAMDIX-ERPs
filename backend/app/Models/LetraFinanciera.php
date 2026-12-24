<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

abstract class LetraFinanciera extends Model
{
    protected $fillable = [
        'cuenta_id',
        'cuota_id',
        'numero',
        'fecha_emision',
        'fecha_vencimiento',
        'moneda',
        'tipo_cambio',
        'importe',
        'importe_moneda_base',
        'estado',
        'aceptada_at',
        'protestada_at',
        'anulada_at',
        'motivo_ultimo_evento',
        'historial',
        'usuario_registra_id',
        'usuario_ultima_accion_id',
        'clave_idempotencia',
        'solicitud_hash',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'cuenta_id' => 'integer',
            'cuota_id' => 'integer',
            'fecha_emision' => 'date:Y-m-d',
            'fecha_vencimiento' => 'date:Y-m-d',
            'tipo_cambio' => 'decimal:10',
            'importe' => 'decimal:2',
            'importe_moneda_base' => 'decimal:2',
            'aceptada_at' => 'datetime',
            'protestada_at' => 'datetime',
            'anulada_at' => 'datetime',
            'historial' => 'array',
            'usuario_registra_id' => 'integer',
            'usuario_ultima_accion_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn (): never => throw new LogicException('Las letras registradas no se eliminan físicamente.'));
    }
}
