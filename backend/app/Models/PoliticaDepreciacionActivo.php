<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PoliticaDepreciacionActivo extends Model
{
    public $timestamps = false;

    protected $table = 'politicas_depreciacion_activos';

    protected $fillable = [
        'empresa_id', 'activo_fijo_id', 'version', 'metodo', 'vida_util_meses', 'tasa_periodica_porcentaje', 'valor_residual',
        'inicio_periodo', 'vigente_desde', 'usuario_id',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'activo_fijo_id' => 'integer',
            'version' => 'integer',
            'vida_util_meses' => 'integer',
            'tasa_periodica_porcentaje' => 'decimal:2',
            'valor_residual' => 'decimal:2',
            'vigente_desde' => 'date:Y-m-d',
            'usuario_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las políticas de depreciación son versiones inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las políticas de depreciación no se eliminan.'));
    }

    public function activo(): BelongsTo
    {
        return $this->belongsTo(ActivoFijo::class, 'activo_fijo_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
