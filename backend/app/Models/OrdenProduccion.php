<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrdenProduccion extends Model
{
    public const ESTADO_PLANIFICADA = 'planificada';

    public const ESTADO_CANCELADA = 'cancelada';

    public const ESTADO_EN_PROCESO = 'en_proceso';

    protected $table = 'ordenes_produccion';

    protected $fillable = [
        'codigo', 'cantidad_objetivo', 'fecha_programada', 'estado',
        'formula_codigo_snapshot', 'formula_nombre_snapshot', 'version_numero_snapshot',
        'version_rendimiento_snapshot',
        'producto_codigo_snapshot', 'producto_nombre_snapshot',
        'unidad_codigo_snapshot', 'unidad_simbolo_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'formula_produccion_id' => 'integer',
            'formula_version_id' => 'integer',
            'producto_id' => 'integer',
            'unidad_medida_id' => 'integer',
            'usuario_id' => 'integer',
            'cantidad_objetivo' => 'decimal:6',
            'version_rendimiento_snapshot' => 'decimal:6',
            'fecha_programada' => 'date:Y-m-d',
        ];
    }

    public function formula(): BelongsTo
    {
        return $this->belongsTo(FormulaProduccion::class, 'formula_produccion_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(FormulaProduccionVersion::class, 'formula_version_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_medida_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function componentes(): HasMany
    {
        return $this->hasMany(OrdenProduccionComponente::class, 'orden_produccion_id')->orderBy('numero_linea');
    }

    public function cancelacion(): HasOne
    {
        return $this->hasOne(OrdenProduccionCancelacion::class, 'orden_produccion_id');
    }

    public function reservasMateriales(): HasMany
    {
        return $this->hasMany(ReservaMaterialProduccion::class, 'orden_produccion_id')->orderBy('id');
    }

    public function resultadosPreliminares(): HasMany
    {
        return $this->hasMany(ResultadoPreliminarProduccion::class, 'orden_produccion_id')->orderBy('id');
    }
}
