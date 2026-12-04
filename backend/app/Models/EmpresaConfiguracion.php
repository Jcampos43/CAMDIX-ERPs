<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmpresaConfiguracion extends Model
{
    protected $table = 'empresa_configuraciones';

    protected $fillable = [
        'empresa_id',
        'clave',
        'valor',
        'tipo',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
        ];
    }

    /**
     * Empresa propietaria de esta configuracion.
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }
}
