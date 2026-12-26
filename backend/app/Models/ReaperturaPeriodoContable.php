<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ReaperturaPeriodoContable extends Model
{
    public $timestamps = false;

    protected $table = 'reaperturas_periodos_contables';

    protected $hidden = ['clave_idempotencia', 'solicitud_hash'];

    protected $fillable = [
        'empresa_id',
        'periodo_contable_id',
        'usuario_id',
        'usuario_cierra_previo_id',
        'motivo',
        'clave_idempotencia',
        'solicitud_hash',
        'cerrado_previo_en',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'periodo_contable_id' => 'integer',
            'usuario_id' => 'integer',
            'usuario_cierra_previo_id' => 'integer',
            'cerrado_previo_en' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('El historial de reaperturas es inmutable.'));
        static::deleting(fn (): never => throw new LogicException('El historial de reaperturas no se elimina.'));
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoContable::class, 'periodo_contable_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function usuarioCierrePrevio(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_cierra_previo_id');
    }
}
