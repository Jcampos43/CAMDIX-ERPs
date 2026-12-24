<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivoFijo extends Model
{
    protected $table = 'activos_fijos';

    protected $hidden = ['empresa_id'];

    protected $fillable = [
        'empresa_id', 'codigo', 'nombre', 'descripcion', 'categoria', 'fecha_adquisicion', 'moneda',
        'valor_adquisicion', 'estado', 'sucursal_id', 'almacen_id', 'fecha_baja', 'motivo_baja',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'fecha_adquisicion' => 'date:Y-m-d',
            'valor_adquisicion' => 'decimal:2',
            'sucursal_id' => 'integer',
            'almacen_id' => 'integer',
            'fecha_baja' => 'date:Y-m-d',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class, 'sucursal_id');
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id');
    }

    public function politicasDepreciacion(): HasMany
    {
        return $this->hasMany(PoliticaDepreciacionActivo::class, 'activo_fijo_id')->orderByDesc('version');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoActivoFijo::class, 'activo_fijo_id')->orderByDesc('id');
    }
}
