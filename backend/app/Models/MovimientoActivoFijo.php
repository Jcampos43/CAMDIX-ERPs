<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class MovimientoActivoFijo extends Model
{
    public $timestamps = false;

    protected $table = 'movimientos_activos_fijos';

    protected $fillable = [
        'empresa_id', 'activo_fijo_id', 'tipo', 'fecha', 'sucursal_origen_id', 'almacen_origen_id',
        'sucursal_destino_id', 'almacen_destino_id', 'motivo', 'clave_idempotencia', 'solicitud_hash',
        'movimiento_origen_id', 'usuario_id',
    ];

    protected $hidden = ['empresa_id', 'solicitud_hash'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'activo_fijo_id' => 'integer',
            'fecha' => 'date:Y-m-d',
            'sucursal_origen_id' => 'integer',
            'almacen_origen_id' => 'integer',
            'sucursal_destino_id' => 'integer',
            'almacen_destino_id' => 'integer',
            'movimiento_origen_id' => 'integer',
            'usuario_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los movimientos de activos fijos son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los movimientos de activos fijos no se eliminan.'));
    }

    public function activo(): BelongsTo
    {
        return $this->belongsTo(ActivoFijo::class, 'activo_fijo_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function origen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'movimiento_origen_id');
    }
}
