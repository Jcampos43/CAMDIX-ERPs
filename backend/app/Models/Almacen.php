<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Almacen extends Model
{
    use SoftDeletes;

    protected $table = 'almacenes';

    protected $fillable = [
        'sucursal_id',
        'codigo',
        'nombre',
        'direccion',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'sucursal_id' => 'integer',
            'activo' => 'boolean',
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

    public function existencias(): HasMany
    {
        return $this->hasMany(ExistenciaAlmacen::class, 'almacen_id');
    }

    public function movimientosInventario(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'almacen_id');
    }

    public function ajustesInventario(): HasMany
    {
        return $this->hasMany(AjusteInventario::class, 'almacen_id');
    }

    public function recepcionesCompra(): HasMany
    {
        return $this->hasMany(RecepcionCompra::class, 'almacen_id');
    }

    public function despachosVenta(): HasMany
    {
        return $this->hasMany(DespachoVenta::class, 'almacen_id');
    }
}
