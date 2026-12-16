<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditoriaPlataforma extends Model
{
    protected $table = 'auditorias_plataforma';

    protected $fillable = [
        'administrador_plataforma_id',
        'empresa_id',
        'accion',
        'estado_anterior',
        'estado_nuevo',
        'motivo',
    ];

    protected function casts(): array
    {
        return [
            'administrador_plataforma_id' => 'integer',
            'empresa_id' => 'integer',
            'estado_anterior' => 'boolean',
            'estado_nuevo' => 'boolean',
        ];
    }

    public function administrador(): BelongsTo
    {
        return $this->belongsTo(AdministradorPlataforma::class, 'administrador_plataforma_id');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }
}
