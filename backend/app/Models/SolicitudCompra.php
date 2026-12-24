<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SolicitudCompra extends Model
{
    use SoftDeletes;

    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_APROBADA = 'aprobada';

    public const ESTADO_RECHAZADA = 'rechazada';

    public const ESTADO_CONVERTIDA = 'convertida';

    protected $table = 'solicitudes_compra';

    protected $fillable = ['estado', 'motivo', 'motivo_rechazo', 'enviado_at', 'aprobado_at', 'rechazado_at', 'convertido_at'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'usuario_solicita_id' => 'integer',
            'usuario_aprueba_id' => 'integer',
            'usuario_rechaza_id' => 'integer',
            'orden_compra_id' => 'integer',
            'enviado_at' => 'datetime',
            'aprobado_at' => 'datetime',
            'rechazado_at' => 'datetime',
            'convertido_at' => 'datetime',
        ];
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(SolicitudCompraDetalle::class, 'solicitud_compra_id');
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_solicita_id');
    }

    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_aprueba_id');
    }

    public function rechazador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_rechaza_id');
    }

    public function ordenCompra(): BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class, 'orden_compra_id');
    }
}
