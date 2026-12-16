<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CotizacionVenta extends Model
{
    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_ACEPTADA = 'aceptada';

    public const ESTADO_RECHAZADA = 'rechazada';

    public const ESTADO_CONVERTIDA = 'convertida';

    public const ESTADO_ANULADA = 'anulada';

    protected $table = 'cotizaciones_venta';

    protected $fillable = [
        'tercero_id',
        'lista_precio_id',
        'serie_documento_id',
        'correlativo',
        'usuario_solicita_id',
        'usuario_acepta_id',
        'numero',
        'fecha',
        'condicion_pago',
        'vigente_hasta',
        'moneda',
        'tipo_cambio',
        'estado',
        'subtotal',
        'descuento_documento_porcentaje',
        'total_descuento',
        'base_imponible',
        'total_impuesto',
        'total',
        'observacion',
        'aceptada_at',
        'rechazada_at',
        'anulada_at',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'tercero_id' => 'integer',
            'lista_precio_id' => 'integer',
            'serie_documento_id' => 'integer',
            'correlativo' => 'integer',
            'usuario_solicita_id' => 'integer',
            'usuario_acepta_id' => 'integer',
            'fecha' => 'date:Y-m-d',
            'vigente_hasta' => 'date:Y-m-d',
            'tipo_cambio' => 'decimal:6',
            'subtotal' => 'decimal:10',
            'descuento_documento_porcentaje' => 'decimal:4',
            'total_descuento' => 'decimal:10',
            'base_imponible' => 'decimal:10',
            'total_impuesto' => 'decimal:10',
            'total' => 'decimal:10',
            'aceptada_at' => 'datetime',
            'rechazada_at' => 'datetime',
            'anulada_at' => 'datetime',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Tercero::class, 'tercero_id')->withTrashed();
    }

    public function listaPrecio(): BelongsTo
    {
        return $this->belongsTo(ListaPrecio::class, 'lista_precio_id')->withTrashed();
    }

    public function serieDocumento(): BelongsTo
    {
        return $this->belongsTo(SerieDocumento::class, 'serie_documento_id');
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_solicita_id');
    }

    public function aceptante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_acepta_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(CotizacionVentaDetalle::class, 'cotizacion_venta_id');
    }

    public function cuotas(): HasMany
    {
        return $this->hasMany(CotizacionVentaCuota::class, 'cotizacion_venta_id')->orderBy('numero');
    }

    public function pedidoVenta(): HasOne
    {
        return $this->hasOne(PedidoVenta::class, 'cotizacion_venta_id');
    }
}
