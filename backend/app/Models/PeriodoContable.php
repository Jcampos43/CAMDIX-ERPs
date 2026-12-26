<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PeriodoContable extends Model
{
    public const ESTADO_ABIERTO = 'abierto';

    public const ESTADO_CERRADO = 'cerrado';

    protected $table = 'periodos_contables';

    protected $fillable = ['empresa_id', 'anio', 'mes', 'fecha_inicio', 'fecha_fin', 'estado', 'usuario_crea_id', 'usuario_cierra_id', 'cerrado_en'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer', 'anio' => 'integer', 'mes' => 'integer',
            'fecha_inicio' => 'date:Y-m-d', 'fecha_fin' => 'date:Y-m-d',
            'usuario_crea_id' => 'integer', 'usuario_cierra_id' => 'integer', 'cerrado_en' => 'datetime',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function comprobantesBorrador(): HasMany
    {
        return $this->hasMany(ComprobanteContableBorrador::class, 'periodo_contable_id');
    }

    public function reaperturas(): HasMany
    {
        return $this->hasMany(ReaperturaPeriodoContable::class, 'periodo_contable_id')->orderByDesc('id');
    }
}
