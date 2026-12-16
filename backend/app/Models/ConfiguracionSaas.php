<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConfiguracionSaas extends Model
{
    protected $table = 'configuracion_saas';

    protected $fillable = ['dias_prueba', 'actualizado_por'];

    protected function casts(): array
    {
        return ['dias_prueba' => 'integer', 'actualizado_por' => 'integer'];
    }
}
