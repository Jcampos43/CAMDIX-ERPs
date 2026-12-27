<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SimulacionDocumentoElectronico extends Model
{
    protected $table = 'simulaciones_documentos_electronicos';

    protected $fillable = [
        'empresa_id',
        'documento_financiero_venta_id',
        'usuario_id',
        'version',
        'clave_idempotencia_hash',
        'hash_entrada',
        'hash_firma_prueba',
        'huella_certificado_prueba',
        'estado',
        'referencia_simulada',
        'cantidad_intentos',
        'es_simulacion',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'documento_financiero_venta_id' => 'integer',
            'usuario_id' => 'integer',
            'version' => 'integer',
            'cantidad_intentos' => 'integer',
            'es_simulacion' => 'boolean',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function documentoFinancieroVenta(): BelongsTo
    {
        return $this->belongsTo(DocumentoFinancieroVenta::class, 'documento_financiero_venta_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function intentos(): HasMany
    {
        return $this->hasMany(IntentoSimulacionDocumentoElectronico::class, 'simulacion_documento_electronico_id')
            ->orderBy('numero_intento');
    }
}
