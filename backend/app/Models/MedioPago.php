<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedioPago extends Model
{
    protected $table = 'medios_pago';

    protected $fillable = ['codigo', 'nombre', 'tipo', 'descripcion', 'activo'];

    protected function casts(): array
    {
        return ['empresa_id' => 'integer', 'activo' => 'boolean'];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }
}
