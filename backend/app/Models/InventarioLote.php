<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventarioLote extends Model
{
    public const ESTADO_DISPONIBLE = 'disponible';

    public const ESTADO_CUARENTENA = 'cuarentena';

    public const ESTADO_BAJA = 'baja';

    protected $table = 'inventario_lotes';

    protected $fillable = [
        'producto_id',
        'codigo_lote',
        'fecha_ingreso',
        'fecha_vencimiento',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'producto_id' => 'integer',
            'fecha_ingreso' => 'date:Y-m-d',
            'fecha_vencimiento' => 'date:Y-m-d',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    public function saldos(): HasMany
    {
        return $this->hasMany(InventarioLoteSaldo::class, 'lote_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventarioLote::class, 'lote_id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(InventarioLoteEvento::class, 'lote_id');
    }
}
