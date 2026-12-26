<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecalculoInventario extends Model
{
    public const ESTADO_APLICADO = 'aplicado';

    protected $table = 'recalculos_inventario';

    protected $fillable = [
        'empresa_id',
        'usuario_id',
        'operacion_inventario_id',
        'version',
        'clave_idempotencia',
        'hash_solicitud',
        'hash_proyeccion',
        'fecha_efectiva_anterior',
        'fecha_efectiva_nueva',
        'motivo',
        'estado',
        'documentos_afectados',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'usuario_id' => 'integer',
            'operacion_inventario_id' => 'integer',
            'version' => 'integer',
            'fecha_efectiva_anterior' => 'immutable_datetime',
            'fecha_efectiva_nueva' => 'immutable_datetime',
            'documentos_afectados' => 'array',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function operacionInventario(): BelongsTo
    {
        return $this->belongsTo(OperacionInventario::class, 'operacion_inventario_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(RecalculoInventarioDetalle::class, 'recalculo_id');
    }
}
