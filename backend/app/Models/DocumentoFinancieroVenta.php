<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class DocumentoFinancieroVenta extends Model
{
    protected $table = 'documentos_financieros_venta';

    protected $fillable = [
        'pedido_venta_id',
        'tercero_id',
        'emisor_tipo_documento',
        'emisor_numero_documento',
        'emisor_razon_social',
        'emisor_direccion',
        'receptor_tipo_documento',
        'receptor_numero_documento',
        'receptor_razon_social',
        'receptor_direccion',
        'serie_documento_id',
        'correlativo',
        'usuario_confirma_id',
        'naturaleza',
        'numero',
        'fecha',
        'condicion_pago',
        'moneda',
        'tipo_cambio',
        'subtotal',
        'total_descuento',
        'base_imponible',
        'total_impuesto',
        'total',
        'idempotency_key',
        'solicitud_hash',
        'confirmado_at',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'pedido_venta_id' => 'integer',
            'tercero_id' => 'integer',
            'serie_documento_id' => 'integer',
            'correlativo' => 'integer',
            'usuario_confirma_id' => 'integer',
            'tipo_cambio' => 'decimal:10',
            'subtotal' => 'decimal:2',
            'total_descuento' => 'decimal:2',
            'base_imponible' => 'decimal:2',
            'total_impuesto' => 'decimal:2',
            'total' => 'decimal:2',
            'fecha' => 'date:Y-m-d',
            'confirmado_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los documentos financieros confirmados son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Los documentos financieros confirmados no se eliminan.'));
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(PedidoVenta::class, 'pedido_venta_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Tercero::class, 'tercero_id')->withTrashed();
    }

    public function serieDocumento(): BelongsTo
    {
        return $this->belongsTo(SerieDocumento::class, 'serie_documento_id');
    }

    public function usuarioConfirma(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_confirma_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DocumentoFinancieroVentaDetalle::class, 'documento_financiero_venta_id')->orderBy('id');
    }

    public function cuentaPorCobrar(): HasOne
    {
        return $this->hasOne(CuentaPorCobrar::class, 'documento_financiero_venta_id');
    }
}
