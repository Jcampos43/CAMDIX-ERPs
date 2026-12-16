<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class NotaCreditoVenta extends Model
{
    protected $table = 'notas_credito_venta';

    protected $hidden = ['clave_idempotencia', 'solicitud_hash'];

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'devolucion_venta_id' => 'integer',
            'tercero_id' => 'integer',
            'serie_documento_id' => 'integer',
            'correlativo' => 'integer',
            'usuario_registra_id' => 'integer',
            'tipo_cambio' => 'decimal:10',
            'importe_total' => 'decimal:2',
            'importe_total_moneda_base' => 'decimal:2',
            'fecha' => 'date:Y-m-d',
            'confirmado_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Las notas de crédito confirmadas son inmutables.'));
        static::deleting(fn (): never => throw new LogicException('Las notas de crédito confirmadas no se eliminan.'));
    }

    public function devolucion(): BelongsTo
    {
        return $this->belongsTo(DevolucionVenta::class, 'devolucion_venta_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Tercero::class, 'tercero_id')->withTrashed();
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(SerieDocumento::class, 'serie_documento_id');
    }

    public function usuarioRegistra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_registra_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(NotaCreditoVentaDetalle::class, 'nota_credito_venta_id')->orderBy('id');
    }

    public function aplicaciones(): HasMany
    {
        return $this->hasMany(NotaCreditoVentaAplicacion::class, 'nota_credito_venta_id')->orderBy('id');
    }

    public function reversion(): HasOne
    {
        return $this->hasOne(ReversionNotaCreditoVenta::class, 'nota_credito_venta_id');
    }
}
