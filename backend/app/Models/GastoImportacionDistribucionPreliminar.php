<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class GastoImportacionDistribucionPreliminar extends Model
{
    protected $table = 'gasto_importacion_distribuciones_preliminares';

    protected $fillable = [
        'gasto_importacion_preliminar_id',
        'recepcion_compra_id',
        'compra_detalle_id',
        'base_cantidad',
        'base_valor_referencial',
        'base_peso_kg',
        'base_volumen_m3',
        'importe_referencial_distribuido',
    ];

    protected $hidden = ['empresa_id'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'gasto_importacion_preliminar_id' => 'integer',
            'recepcion_compra_id' => 'integer',
            'compra_detalle_id' => 'integer',
            'base_cantidad' => 'decimal:4',
            'base_valor_referencial' => 'decimal:10',
            'base_peso_kg' => 'decimal:12',
            'base_volumen_m3' => 'decimal:12',
            'importe_referencial_distribuido' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las distribuciones preliminares son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las distribuciones preliminares se conservan como historial operativo.'));
    }

    public function gasto(): BelongsTo
    {
        return $this->belongsTo(GastoImportacionPreliminar::class, 'gasto_importacion_preliminar_id');
    }

    public function recepcion(): BelongsTo
    {
        return $this->belongsTo(RecepcionCompra::class, 'recepcion_compra_id');
    }

    public function detalleCompra(): BelongsTo
    {
        return $this->belongsTo(CompraDetalle::class, 'compra_detalle_id');
    }
}
