<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SuscripcionEmpresa extends Model
{
    protected $table = 'suscripciones_empresa';

    protected $fillable = [
        'empresa_id',
        'plan_id',
        'administrador_plataforma_id',
        'tipo',
        'estado',
        'plan_nombre',
        'periodicidad',
        'precio',
        'moneda',
        'limites',
        'fecha_inicio',
        'fecha_fin',
        'cancelacion_modo',
        'cancelacion_solicitada_en',
        'cancelacion_efectiva_en',
        'clave_idempotencia',
        'solicitud_hash',
    ];

    protected $hidden = ['solicitud_hash', 'clave_idempotencia'];

    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'limites' => 'array',
            'fecha_inicio' => 'immutable_datetime',
            'fecha_fin' => 'immutable_datetime',
            'cancelacion_solicitada_en' => 'immutable_datetime',
            'cancelacion_efectiva_en' => 'immutable_datetime',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanSuscripcion::class, 'plan_id');
    }

    public function administradorPlataforma(): BelongsTo
    {
        return $this->belongsTo(AdministradorPlataforma::class, 'administrador_plataforma_id');
    }

    public function auditorias(): HasMany
    {
        return $this->hasMany(AuditoriaSuscripcion::class, 'suscripcion_empresa_id');
    }
}
