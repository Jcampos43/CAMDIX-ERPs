<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SeguimientoImportacionEvento extends Model
{
    protected $table = 'seguimiento_importacion_eventos';

    protected $fillable = [
        'seguimiento_importacion_id',
        'usuario_id',
        'estado',
        'nota',
        'clave_idempotencia',
        'solicitud_hash',
    ];

    protected $hidden = ['empresa_id', 'clave_idempotencia', 'solicitud_hash'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'seguimiento_importacion_id' => 'integer',
            'usuario_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los eventos de seguimiento son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los eventos de seguimiento no se eliminan.'));
    }

    public function seguimiento(): BelongsTo
    {
        return $this->belongsTo(SeguimientoImportacion::class, 'seguimiento_importacion_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
