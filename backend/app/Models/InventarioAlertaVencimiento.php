<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventarioAlertaVencimiento extends Model
{
    protected $table = 'inventario_alertas_vencimiento';

    protected $fillable = ['dias_anticipacion', 'activo'];

    protected function casts(): array
    {
        return ['empresa_id' => 'integer', 'dias_anticipacion' => 'integer', 'activo' => 'boolean'];
    }
}
