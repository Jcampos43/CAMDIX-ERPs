<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class FacturaProveedor extends Model
{
    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_CONFIRMADA = 'confirmada';

    public const ESTADO_ANULADA = 'anulada';

    protected $table = 'facturas_proveedor';

    protected $fillable = [
        'proveedor_id',
        'proveedor_tipo_documento',
        'proveedor_numero_documento',
        'proveedor_razon_social',
        'proveedor_direccion',
        'orden_compra_id',
        'usuario_registra_id',
        'usuario_confirma_id',
        'documento_tipo',
        'documento_serie',
        'documento_numero',
        'fecha_documento',
        'moneda',
        'tipo_cambio',
        'condicion_pago',
        'total',
        'total_moneda_base',
        'estado',
        'confirmada_at',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'proveedor_id' => 'integer',
            'orden_compra_id' => 'integer',
            'usuario_registra_id' => 'integer',
            'usuario_confirma_id' => 'integer',
            'fecha_documento' => 'date:Y-m-d',
            'tipo_cambio' => 'decimal:8',
            'total' => 'decimal:2',
            'total_moneda_base' => 'decimal:2',
            'confirmada_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (FacturaProveedor $factura): void {
            if (in_array($factura->getOriginal('estado'), [self::ESTADO_CONFIRMADA, self::ESTADO_ANULADA], true)) {
                throw new LogicException('Las facturas de proveedor confirmadas o anuladas son inmutables.');
            }
        });

        static::deleting(fn (): never => throw new LogicException('Las facturas de proveedor no se eliminan físicamente.'));
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Tercero::class, 'proveedor_id');
    }

    public function ordenCompra(): BelongsTo
    {
        return $this->belongsTo(OrdenCompra::class, 'orden_compra_id');
    }

    public function usuarioRegistra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_registra_id');
    }

    public function usuarioConfirma(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_confirma_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(FacturaProveedorDetalle::class, 'factura_proveedor_id');
    }

    public function cuotas(): HasMany
    {
        return $this->hasMany(FacturaProveedorCuota::class, 'factura_proveedor_id');
    }

    public function cuentaPorPagar(): HasOne
    {
        return $this->hasOne(CuentaPorPagar::class, 'factura_proveedor_id');
    }

    public function anulacion(): HasOne
    {
        return $this->hasOne(AnulacionFacturaProveedor::class, 'factura_proveedor_id');
    }
}
