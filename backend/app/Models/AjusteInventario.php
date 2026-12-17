<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AjusteInventario extends Model
{
    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_APROBADO = 'aprobado';

    public const ESTADO_RECHAZADO = 'rechazado';

    protected $table = 'ajustes_inventario';

    protected $fillable = [
        'almacen_id',
        'producto_id',
        'solicitado_por',
        'cantidad_sistema',
        'cantidad_contada',
        'costo_unitario',
        'estado',
        'observacion',
        'motivo_rechazo',
        'aprobado_por',
        'rechazado_por',
        'aprobado_at',
        'rechazado_at',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'almacen_id' => 'integer',
            'producto_id' => 'integer',
            'solicitado_por' => 'integer',
            'aprobado_por' => 'integer',
            'rechazado_por' => 'integer',
            'operacion_id' => 'integer',
            'cantidad_sistema' => 'decimal:6',
            'cantidad_contada' => 'decimal:6',
            'costo_unitario' => 'decimal:10',
            'aprobado_at' => 'datetime',
            'rechazado_at' => 'datetime',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id')->withTrashed();
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitado_por');
    }

    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    public function rechazador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rechazado_por');
    }

    public function lotesContados(): HasMany
    {
        return $this->hasMany(AjusteInventarioLote::class, 'ajuste_id');
    }

    public function seriesContadas(): HasMany
    {
        return $this->hasMany(AjusteInventarioSerie::class, 'ajuste_id');
    }

    public function operacion(): BelongsTo
    {
        return $this->belongsTo(OperacionInventario::class, 'operacion_id');
    }
}
