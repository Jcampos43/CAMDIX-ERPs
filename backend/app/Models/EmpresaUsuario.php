<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmpresaUsuario extends Model
{
    protected $table = 'empresa_usuario';

    protected $fillable = [
        'empresa_id',
        'user_id',
        'rol',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'user_id' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /**
     * Empresa a la que pertenece el usuario.
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * Usuario asociado a la empresa.
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
