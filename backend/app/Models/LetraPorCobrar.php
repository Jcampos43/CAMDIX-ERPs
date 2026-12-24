<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LetraPorCobrar extends LetraFinanciera
{
    protected $table = 'letras_por_cobrar';

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaPorCobrar::class, 'cuenta_id')
            ->where('empresa_id', $this->empresa_id);
    }

    public function cuota(): BelongsTo
    {
        return $this->belongsTo(CuentaPorCobrarCuota::class, 'cuota_id')
            ->where('empresa_id', $this->empresa_id);
    }
}
