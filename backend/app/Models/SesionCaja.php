<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class SesionCaja extends Model
{
    public const ESTADO_ABIERTA = 'abierta';

    public const ESTADO_CERRADA = 'cerrada';

    protected $table = 'sesiones_caja';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'caja_id' => 'integer',
            'usuario_apertura_id' => 'integer',
            'usuario_cierre_id' => 'integer',
            'abierta_at' => 'datetime',
            'cerrada_at' => 'datetime',
            'tipo_cambio_apertura' => 'decimal:10',
            'importe_apertura' => 'decimal:2',
            'importe_apertura_moneda_base' => 'decimal:2',
            'importe_esperado_cierre' => 'decimal:2',
            'importe_declarado_cierre' => 'decimal:2',
            'diferencia_cierre' => 'decimal:2',
            'tipo_cambio_cierre' => 'decimal:10',
            'importe_esperado_cierre_moneda_base' => 'decimal:2',
            'importe_declarado_cierre_moneda_base' => 'decimal:2',
            'diferencia_cierre_moneda_base' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $sesion): void {
            $cambiosPermitidos = [
                'estado', 'usuario_cierre_id', 'cerrada_at', 'importe_esperado_cierre',
                'importe_declarado_cierre', 'diferencia_cierre', 'tipo_cambio_cierre',
                'importe_esperado_cierre_moneda_base', 'importe_declarado_cierre_moneda_base',
                'diferencia_cierre_moneda_base', 'updated_at',
            ];
            $cambios = array_keys($sesion->getDirty());
            if ($sesion->getOriginal('estado') !== self::ESTADO_ABIERTA
                || $sesion->estado !== self::ESTADO_CERRADA
                || array_diff($cambios, $cambiosPermitidos) !== []) {
                throw new LogicException('Una sesión de caja solo puede cerrarse una vez y conservar su apertura.');
            }
        });
        static::deleting(fn (): never => throw new LogicException('Las sesiones de caja no se eliminan físicamente.'));
    }

    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class, 'caja_id');
    }

    public function usuarioApertura(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_apertura_id');
    }

    public function usuarioCierre(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_cierre_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoTesoreria::class, 'sesion_caja_id');
    }
}
