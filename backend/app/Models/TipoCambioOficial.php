<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TipoCambioOficial extends Model
{
    protected $table = 'tipos_cambio_oficiales';

    protected $fillable = [
        'fecha',
        'moneda_origen',
        'moneda_destino',
        'tasa_compra',
        'tasa_venta',
        'fuente',
        'url_fuente',
        'serie_compra',
        'serie_venta',
        'fecha_actualizacion',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date:Y-m-d',
            'fecha_actualizacion' => 'datetime',
            'tasa_compra' => 'decimal:10',
            'tasa_venta' => 'decimal:10',
        ];
    }
}
