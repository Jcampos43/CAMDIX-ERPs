<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PoliticaContable extends Model
{
    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_REEMPLAZADA = 'reemplazada';

    public const ESTADO_APROBADA = 'aprobada';

    protected $table = 'politicas_contables';

    protected $fillable = [
        'empresa_id', 'version', 'estado', 'configuracion', 'contabilizacion_definitiva_habilitada',
        'usuario_id', 'aprobada_por_usuario_id', 'aprobada_en', 'referencia_aprobacion',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'version' => 'integer',
            'configuracion' => 'array',
            'contabilizacion_definitiva_habilitada' => 'boolean',
            'usuario_id' => 'integer',
            'aprobada_por_usuario_id' => 'integer',
            'aprobada_en' => 'immutable_datetime',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function aprobadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobada_por_usuario_id');
    }
}
