<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LiquidacionImportacionPreliminar extends Model
{
    protected $table = 'liquidaciones_importacion_preliminares';

    protected $fillable = [
        'empresa_id',
        'seguimiento_importacion_id',
        'usuario_id',
        'version',
        'clave_idempotencia',
        'solicitud_hash',
        'estado',
        'snapshot',
    ];

    protected $hidden = ['empresa_id', 'clave_idempotencia', 'solicitud_hash'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'seguimiento_importacion_id' => 'integer',
            'usuario_id' => 'integer',
            'version' => 'integer',
            'snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las simulaciones preliminares de importación son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las simulaciones preliminares se conservan como historial.'));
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
