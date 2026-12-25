<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PresentacionFinancieraPreliminar extends Model
{
    protected $table = 'presentaciones_financieras_preliminares';

    protected $fillable = [
        'empresa_id', 'version', 'configuracion', 'hash_configuracion',
        'clave_idempotencia', 'hash_solicitud', 'usuario_crea_id',
    ];

    protected function casts(): array
    {
        return ['empresa_id' => 'integer', 'version' => 'integer', 'configuracion' => 'array', 'usuario_crea_id' => 'integer'];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function usuarioCrea(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_crea_id');
    }
}
