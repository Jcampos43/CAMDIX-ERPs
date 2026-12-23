<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class SeguimientoImportacion extends Model
{
    public const ESTADO_PLANIFICADO = 'planificado';

    public const ESTADO_EN_TRANSITO = 'en_transito';

    public const ESTADO_ARRIBADO = 'arribado';

    public const ESTADO_FINALIZADO = 'finalizado';

    public const ESTADO_CANCELADO = 'cancelado';

    /** @return list<string> */
    public static function estados(): array
    {
        return [
            self::ESTADO_PLANIFICADO,
            self::ESTADO_EN_TRANSITO,
            self::ESTADO_ARRIBADO,
            self::ESTADO_FINALIZADO,
            self::ESTADO_CANCELADO,
        ];
    }

    protected $table = 'seguimientos_importacion';

    protected $fillable = [
        'proveedor_id',
        'usuario_crea_id',
        'referencia_transporte',
        'transportista',
        'fecha_estimada_arribo',
        'estado_actual',
        'clave_idempotencia',
        'solicitud_hash',
    ];

    protected $hidden = ['empresa_id', 'clave_idempotencia', 'solicitud_hash'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'proveedor_id' => 'integer',
            'usuario_crea_id' => 'integer',
            'fecha_estimada_arribo' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los expedientes de seguimiento no se editan; registra un evento inmutable.'));
        static::deleting(fn (): never => throw new LogicException('Los expedientes de seguimiento no se eliminan.'));
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Tercero::class, 'proveedor_id')->withTrashed();
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_crea_id');
    }

    public function ordenes(): BelongsToMany
    {
        return $this->belongsToMany(
            OrdenCompra::class,
            'seguimiento_importacion_ordenes',
            'seguimiento_importacion_id',
            'orden_compra_id',
        )
            ->withPivot('empresa_id')
            ->withTimestamps()
            ->wherePivot('empresa_id', $this->empresa_id);
    }

    public function recepciones(): BelongsToMany
    {
        return $this->belongsToMany(
            RecepcionCompra::class,
            'seguimiento_importacion_recepciones',
            'seguimiento_importacion_id',
            'recepcion_compra_id',
        )
            ->withPivot('empresa_id')
            ->withTimestamps()
            ->wherePivot('empresa_id', $this->empresa_id);
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(SeguimientoImportacionEvento::class, 'seguimiento_importacion_id')
            ->where('empresa_id', $this->empresa_id)
            ->orderBy('id');
    }

    public function gastosPreliminares(): HasMany
    {
        return $this->hasMany(GastoImportacionPreliminar::class, 'seguimiento_importacion_id')
            ->where('empresa_id', $this->empresa_id)
            ->orderByDesc('id');
    }
}
