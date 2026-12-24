<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComprobanteContableBorradorLinea extends Model
{
    protected $table = 'comprobante_contable_borrador_lineas';

    protected $fillable = [
        'empresa_id', 'comprobante_contable_borrador_id', 'cuenta_contable_id',
        'centro_costo_id', 'centro_costo_codigo', 'centro_costo_nombre', 'numero_linea', 'glosa', 'debe', 'haber',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer', 'comprobante_contable_borrador_id' => 'integer',
            'cuenta_contable_id' => 'integer', 'centro_costo_id' => 'integer', 'numero_linea' => 'integer',
            'debe' => 'decimal:2', 'haber' => 'decimal:2',
        ];
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaContable::class, 'cuenta_contable_id');
    }

    public function centroCosto(): BelongsTo
    {
        return $this->belongsTo(CentroCostoPreliminar::class, 'centro_costo_id');
    }
}
