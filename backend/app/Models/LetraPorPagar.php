<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LetraPorPagar extends LetraFinanciera
{
    protected $table = 'letras_por_pagar';

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaPorPagar::class, 'cuenta_id')
            ->where('empresa_id', $this->empresa_id);
    }

    public function cuota(): BelongsTo
    {
        return $this->belongsTo(CuentaPorPagarCuota::class, 'cuota_id')
            ->where('empresa_id', $this->empresa_id);
    }
}
