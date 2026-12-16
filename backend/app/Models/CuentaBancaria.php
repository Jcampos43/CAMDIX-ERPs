<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CuentaBancaria extends Model
{
    protected $table = 'cuentas_bancarias';

    protected $fillable = ['codigo', 'nombre', 'entidad_financiera', 'moneda', 'ultimos_cuatro', 'activo'];

    protected function casts(): array
    {
        return ['empresa_id' => 'integer', 'activo' => 'boolean'];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoTesoreria::class, 'cuenta_bancaria_id');
    }

    public function extractosBancarios(): HasMany
    {
        return $this->hasMany(ExtractoBancario::class, 'cuenta_bancaria_id');
    }
}
