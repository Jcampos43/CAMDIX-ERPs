<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditoriaSuscripcion extends Model
{
    protected $table = 'auditorias_suscripcion';

    protected $fillable = [
        'administrador_plataforma_id',
        'empresa_id',
        'suscripcion_empresa_id',
        'accion',
        'motivo',
        'datos_anteriores',
        'datos_nuevos',
    ];

    protected function casts(): array
    {
        return ['datos_anteriores' => 'array', 'datos_nuevos' => 'array'];
    }

    public function administrador(): BelongsTo
    {
        return $this->belongsTo(AdministradorPlataforma::class, 'administrador_plataforma_id');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function suscripcion(): BelongsTo
    {
        return $this->belongsTo(SuscripcionEmpresa::class, 'suscripcion_empresa_id');
    }
}
