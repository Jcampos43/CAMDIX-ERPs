<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Producto extends Model
{
    use SoftDeletes;

    protected $table = 'productos';

    protected $fillable = [
        'categoria_id',
        'unidad_medida_id',
        'codigo',
        'codigo_barras',
        'codigo_catalogo_sunat',
        'nombre',
        'descripcion',
        'tipo',
        'precio_venta',
        'precio_compra_referencial',
        'peso_unitario_kg',
        'volumen_unitario_m3',
        'tipo_afectacion_tributaria',
        'controla_existencias',
        'controla_lotes',
        'controla_vencimientos',
        'controla_series',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'categoria_id' => 'integer',
            'unidad_medida_id' => 'integer',
            'precio_venta' => 'decimal:2',
            'precio_compra_referencial' => 'decimal:2',
            'peso_unitario_kg' => 'decimal:6',
            'volumen_unitario_m3' => 'decimal:6',
            'controla_existencias' => 'boolean',
            'controla_lotes' => 'boolean',
            'controla_vencimientos' => 'boolean',
            'controla_series' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaProducto::class, 'categoria_id');
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_medida_id');
    }

    public function existencias(): HasMany
    {
        return $this->hasMany(ExistenciaAlmacen::class, 'producto_id');
    }

    public function movimientosInventario(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'producto_id');
    }

    public function lotesInventario(): HasMany
    {
        return $this->hasMany(InventarioLote::class, 'producto_id');
    }

    public function seriesInventario(): HasMany
    {
        return $this->hasMany(InventarioSerie::class, 'producto_id');
    }

    public function ajustesInventario(): HasMany
    {
        return $this->hasMany(AjusteInventario::class, 'producto_id');
    }

    public function detallesCompra(): HasMany
    {
        return $this->hasMany(CompraDetalle::class, 'producto_id');
    }

    public function detallesPedidoVenta(): HasMany
    {
        return $this->hasMany(PedidoVentaDetalle::class, 'producto_id');
    }

    public function preciosEnListas(): HasMany
    {
        return $this->hasMany(ListaPrecioDetalle::class, 'producto_id');
    }
}
