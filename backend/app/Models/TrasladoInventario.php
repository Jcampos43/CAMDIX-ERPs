<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrasladoInventario extends Model
{
    public const ESTADO_EN_TRANSITO = 'en_transito';

    public const ESTADO_RECIBIDO_PARCIAL = 'recibido_parcial';

    public const ESTADO_RECIBIDO = 'recibido';

    protected $table = 'traslados_inventario';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'operacion_salida_id' => 'integer',
            'movimiento_salida_id' => 'integer',
            'almacen_origen_id' => 'integer',
            'almacen_destino_id' => 'integer',
            'producto_id' => 'integer',
            'usuario_id' => 'integer',
            'cantidad_enviada' => 'decimal:6',
            'cantidad_recibida' => 'decimal:6',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function operacionSalida(): BelongsTo
    {
        return $this->belongsTo(OperacionInventario::class, 'operacion_salida_id');
    }

    public function movimientoSalida(): BelongsTo
    {
        return $this->belongsTo(MovimientoInventario::class, 'movimiento_salida_id');
    }

    public function almacenOrigen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_origen_id')->withTrashed();
    }

    public function almacenDestino(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_destino_id')->withTrashed();
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function recepciones(): HasMany
    {
        return $this->hasMany(RecepcionTrasladoInventario::class, 'traslado_id')->orderBy('id');
    }
}
