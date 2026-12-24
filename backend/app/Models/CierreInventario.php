<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CierreInventario extends Model
{
    protected $table = 'cierres_inventario';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'periodo_inicio' => 'date:Y-m-d',
            'periodo_fin' => 'date:Y-m-d',
            'cerrado_at' => 'immutable_datetime',
            'version' => 'integer',
        ];
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(CierreInventarioDetalle::class, 'cierre_id', 'id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(CierreInventarioEvento::class, 'cierre_id', 'id')
            ->orderBy('id');
    }
}
