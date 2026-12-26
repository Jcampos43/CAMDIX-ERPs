<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class DocumentoSeguimientoImportacion extends Model
{
    protected $table = 'documentos_seguimientos_importacion';

    protected $fillable = [
        'empresa_id', 'seguimiento_importacion_id', 'usuario_id', 'tipo_documento', 'nombre_original',
        'tipo_mime', 'tamano_bytes', 'sha256', 'ruta_privada',
    ];

    protected $hidden = ['empresa_id', 'sha256', 'ruta_privada'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'seguimiento_importacion_id' => 'integer',
            'usuario_id' => 'integer',
            'tamano_bytes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los documentos del expediente son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los documentos del expediente no se eliminan.'));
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
