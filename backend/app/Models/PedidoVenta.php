<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PedidoVenta extends Model
{
    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_APROBADO = 'aprobado';

    public const ESTADO_DESPACHO_PARCIAL = 'despacho_parcial';

    public const ESTADO_DESPACHADO = 'despachado';

    public const ESTADO_ANULADO = 'anulado';

    protected $table = 'pedidos_venta';

    protected $fillable = [
        'tercero_id',
        'cotizacion_venta_id',
        'lista_precio_id',
        'serie_documento_id',
        'correlativo',
        'usuario_solicita_id',
        'usuario_aprueba_id',
        'numero',
        'fecha',
        'condicion_pago',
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
        'aprobado_at',
        'anulado_at',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'tercero_id' => 'integer',
            'cotizacion_venta_id' => 'integer',
            'lista_precio_id' => 'integer',
            'serie_documento_id' => 'integer',
            'correlativo' => 'integer',
            'usuario_solicita_id' => 'integer',
            'usuario_aprueba_id' => 'integer',
            'fecha' => 'date:Y-m-d',
            'subtotal' => 'decimal:10',
            'descuento_documento_porcentaje' => 'decimal:4',
            'total_descuento' => 'decimal:10',
            'base_imponible' => 'decimal:10',
            'total_impuesto' => 'decimal:10',
            'total' => 'decimal:10',
            'tipo_cambio' => 'decimal:6',
            'aprobado_at' => 'datetime',
            'anulado_at' => 'datetime',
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

    public function cotizacion(): BelongsTo
    {
        return $this->belongsTo(CotizacionVenta::class, 'cotizacion_venta_id');
    }

    public function serieDocumento(): BelongsTo
    {
        return $this->belongsTo(SerieDocumento::class, 'serie_documento_id');
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_solicita_id');
    }

    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_aprueba_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(PedidoVentaDetalle::class, 'pedido_venta_id');
    }

    public function cuotas(): HasMany
    {
        return $this->hasMany(PedidoVentaCuota::class, 'pedido_venta_id')->orderBy('numero');
    }

    public function despachos(): HasMany
    {
        return $this->hasMany(DespachoVenta::class, 'pedido_venta_id');
    }

    public function devoluciones(): HasMany
    {
        return $this->hasMany(DevolucionVenta::class, 'pedido_venta_id');
    }

    public function entregasServicio(): HasMany
    {
        return $this->hasMany(EntregaServicioVenta::class, 'pedido_venta_id');
    }

    public function notaVenta(): HasOne
    {
        return $this->hasOne(NotaVenta::class, 'pedido_venta_id');
    }

    public function documentosFinancieros(): HasMany
    {
        return $this->hasMany(DocumentoFinancieroVenta::class, 'pedido_venta_id')->orderByDesc('id');
    }
}
