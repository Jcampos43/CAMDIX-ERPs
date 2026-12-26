<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ComprobanteContableBorrador extends Model
{
    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_CANCELADO = 'cancelado';

    protected $table = 'comprobantes_contables_borrador';

    protected $fillable = [
        'empresa_id', 'periodo_contable_id', 'fecha', 'codigo_moneda', 'glosa',
        'estado', 'clave_idempotencia', 'hash_solicitud', 'usuario_crea_id',
    ];

    protected $hidden = ['empresa_id', 'clave_idempotencia', 'hash_solicitud'];

    protected function casts(): array
    {
        return ['empresa_id' => 'integer', 'periodo_contable_id' => 'integer', 'fecha' => 'date:Y-m-d', 'usuario_crea_id' => 'integer'];
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoContable::class, 'periodo_contable_id');
    }

    public function lineas(): HasMany
    {
        return $this->hasMany(ComprobanteContableBorradorLinea::class, 'comprobante_contable_borrador_id')->orderBy('numero_linea');
    }

    public function cancelacion(): HasOne
    {
        return $this->hasOne(CancelacionComprobanteContableBorrador::class, 'comprobante_contable_borrador_id');
    }
}
