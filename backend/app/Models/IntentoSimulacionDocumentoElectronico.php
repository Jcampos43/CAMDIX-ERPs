<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntentoSimulacionDocumentoElectronico extends Model
{
    protected $table = 'intentos_simulacion_documentos_electronicos';

    protected $fillable = [
        'empresa_id',
        'simulacion_documento_electronico_id',
        'usuario_id',
        'numero_intento',
        'clave_reintento_hash',
        'estado',
        'referencia_simulada',
        'codigo_simulado',
        'mensaje_simulado',
        'hash_respuesta_sintetica',
        'es_simulacion',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'simulacion_documento_electronico_id' => 'integer',
            'usuario_id' => 'integer',
            'numero_intento' => 'integer',
            'es_simulacion' => 'boolean',
        ];
    }

    public function simulacion(): BelongsTo
    {
        return $this->belongsTo(SimulacionDocumentoElectronico::class, 'simulacion_documento_electronico_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
