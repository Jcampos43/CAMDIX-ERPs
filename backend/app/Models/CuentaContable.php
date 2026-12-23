<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CuentaContable extends Model
{
    protected $table = 'cuentas_contables';

    protected $fillable = ['empresa_id', 'codigo', 'nombre', 'descripcion', 'activo', 'usuario_crea_id'];

    protected function casts(): array
    {
        return ['empresa_id' => 'integer', 'activo' => 'boolean', 'usuario_crea_id' => 'integer'];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function lineasBorrador(): HasMany
    {
        return $this->hasMany(ComprobanteContableBorradorLinea::class, 'cuenta_contable_id');
    }
}
