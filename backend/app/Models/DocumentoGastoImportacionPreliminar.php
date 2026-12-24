<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class DocumentoGastoImportacionPreliminar extends Model
{
    protected $table = 'documentos_gastos_importacion_preliminares';

    protected $fillable = [
        'empresa_id', 'gasto_importacion_preliminar_id', 'usuario_id', 'nombre_original',
        'tipo_mime', 'tamano_bytes', 'sha256', 'ruta_privada',
    ];

    protected $hidden = ['empresa_id', 'sha256', 'ruta_privada'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'gasto_importacion_preliminar_id' => 'integer',
            'usuario_id' => 'integer',
            'tamano_bytes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los documentos de gastos preliminares son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los documentos de gastos preliminares no se eliminan.'));
    }

    public function gasto(): BelongsTo
    {
        return $this->belongsTo(GastoImportacionPreliminar::class, 'gasto_importacion_preliminar_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
