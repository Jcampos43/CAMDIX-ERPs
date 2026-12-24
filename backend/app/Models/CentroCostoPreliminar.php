<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CentroCostoPreliminar extends Model
{
    protected $table = 'centros_costo_preliminares';

    protected $hidden = ['empresa_id'];

    protected $fillable = [
        'empresa_id', 'codigo', 'nombre', 'descripcion', 'activo', 'usuario_crea_id',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'activo' => 'boolean',
            'usuario_crea_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn (): never => throw new LogicException('Los centros de costo conservan su historial y se inactivan en vez de eliminarse.'));
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function usuarioCrea(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_crea_id');
    }
}
