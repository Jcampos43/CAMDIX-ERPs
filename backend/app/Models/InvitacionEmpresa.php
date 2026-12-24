<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

class InvitacionEmpresa extends Model
{
    protected $table = 'invitaciones_empresa';

    protected $fillable = [
        'empresa_id', 'email', 'rol_id', 'rol_nombre', 'creador_id', 'token_hash',
        'expira_en', 'aceptada_en', 'revocada_en',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'rol_id' => 'integer',
            'creador_id' => 'integer',
            'expira_en' => 'immutable_datetime',
            'aceptada_en' => 'immutable_datetime',
            'revocada_en' => 'immutable_datetime',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'rol_id');
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creador_id');
    }

    public function estaPendiente(): bool
    {
        return $this->aceptada_en === null
            && $this->revocada_en === null
            && $this->rol_id !== null
            && $this->expira_en->isFuture();
    }
}
