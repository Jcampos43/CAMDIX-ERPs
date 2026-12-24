<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class GastoImportacionPreliminar extends Model
{
    protected $table = 'gastos_importacion_preliminares';

    protected $fillable = [
        'seguimiento_importacion_id',
        'usuario_id',
        'concepto',
        'referencia_documental',
        'fecha_referencia',
        'moneda',
        'importe_referencial',
        'base_distribucion',
        'base_valor_moneda',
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
            'fecha_referencia' => 'date:Y-m-d',
            'importe_referencial' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los gastos preliminares son inmutables; registra una nueva referencia corregida.'));
        static::deleting(fn (): never => throw new LogicException('Los gastos preliminares se conservan como historial operativo.'));
    }

    public function seguimiento(): BelongsTo
    {
        return $this->belongsTo(SeguimientoImportacion::class, 'seguimiento_importacion_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function distribuciones(): HasMany
    {
        return $this->hasMany(GastoImportacionDistribucionPreliminar::class, 'gasto_importacion_preliminar_id')
            ->where('empresa_id', $this->empresa_id)
            ->orderBy('id');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(DocumentoGastoImportacionPreliminar::class, 'gasto_importacion_preliminar_id')
            ->where('empresa_id', $this->empresa_id)
            ->orderBy('id');
    }
}
