<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SerieDocumento extends Model
{
    protected $table = 'series_documentos';

    protected $fillable = [
        'tipo_documento',
        'codigo_serie',
        'longitud_correlativo',
        'predeterminada',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'ultimo_correlativo' => 'integer',
            'longitud_correlativo' => 'integer',
            'predeterminada' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }
}
