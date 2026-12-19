<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrdenCompra extends Model
{
    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_APROBADA = 'aprobada';

    public const ESTADO_RECEPCION_PARCIAL = 'recepcion_parcial';

    public const ESTADO_RECIBIDA = 'recibida';

    public const ESTADO_ANULADA = 'anulada';

    protected $table = 'ordenes_compra';

    protected $fillable = [
        'tercero_id',
        'usuario_solicita_id',
        'usuario_aprueba_id',
        'usuario_anula_id',
        'numero',
        'fecha',
        'moneda',
        'estado',
        'subtotal',
        'observacion',
        'aprobado_at',
        'anulado_at',
        'motivo_anulacion',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'tercero_id' => 'integer',
            'usuario_solicita_id' => 'integer',
            'usuario_aprueba_id' => 'integer',
            'usuario_anula_id' => 'integer',
            'fecha' => 'date:Y-m-d',
            'subtotal' => 'decimal:10',
            'aprobado_at' => 'datetime',
            'anulado_at' => 'datetime',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Tercero::class, 'tercero_id')->withTrashed();
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_solicita_id');
    }

    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_aprueba_id');
    }

    public function anulador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_anula_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(CompraDetalle::class, 'orden_compra_id');
    }

    public function recepciones(): HasMany
    {
        return $this->hasMany(RecepcionCompra::class, 'orden_compra_id');
    }

    public function devoluciones(): HasMany
    {
        return $this->hasMany(DevolucionCompra::class, 'orden_compra_id');
    }
}
