<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventarioSerie extends Model
{
    public const ESTADO_DISPONIBLE = 'disponible';

    public const ESTADO_DESPACHADA = 'despachada';

    public const ESTADO_EN_TRANSITO = 'en_transito';

    public const ESTADO_DEVUELTA_PROVEEDOR = 'devuelta_proveedor';

    public const ESTADO_CUARENTENA = 'cuarentena';

    public const ESTADO_BAJA = 'baja';

    public const ESTADO_FALTANTE = 'faltante';

    protected $table = 'inventario_series';

    protected $fillable = [
        'producto_id',
        'lote_id',
        'almacen_id',
        'numero_serie',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'producto_id' => 'integer',
            'lote_id' => 'integer',
            'almacen_id' => 'integer',
        ];
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(InventarioLote::class, 'lote_id');
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id')->withTrashed();
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventarioSerie::class, 'serie_id');
    }
}
