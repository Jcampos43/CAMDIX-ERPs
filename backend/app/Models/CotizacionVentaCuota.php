<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CotizacionVentaCuota extends Model
{
    protected $table = 'cotizacion_venta_cuotas';

    protected $fillable = [
        'cotizacion_venta_id',
        'numero',
        'fecha_vencimiento',
        'porcentaje',
        'importe',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $cuota) => $cuota->validarCotizacionEnBorrador());
        static::updating(fn (self $cuota) => $cuota->validarCotizacionEnBorrador());
        static::deleting(fn (self $cuota) => $cuota->validarCotizacionEnBorrador());
    }

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'cotizacion_venta_id' => 'integer',
            'numero' => 'integer',
            'fecha_vencimiento' => 'date:Y-m-d',
            'porcentaje' => 'decimal:4',
            'importe' => 'decimal:10',
        ];
    }

    public function cotizacion(): BelongsTo
    {
        return $this->belongsTo(CotizacionVenta::class, 'cotizacion_venta_id');
    }

    private function validarCotizacionEnBorrador(): void
    {
        $estado = CotizacionVenta::query()
            ->whereKey($this->cotizacion_venta_id)
            ->where('empresa_id', $this->empresa_id)
            ->value('estado');

        if ($estado !== CotizacionVenta::ESTADO_BORRADOR) {
            throw new LogicException('El cronograma de pagos de la cotización no es modificable fuera del estado borrador.');
        }
    }
}
