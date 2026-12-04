<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Empresa extends Model
{
    use SoftDeletes;

    protected $table = 'empresas';

    protected $fillable = [
        'razon_social',
        'nombre_comercial',
        'tipo_documento',
        'numero_documento',
        'correo',
        'telefono',
        'direccion',
        'codigo_pais',
        'codigo_moneda',
        'zona_horaria',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    /**
     * Usuarios que pertenecen a la empresa.
     */
    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'empresa_usuario',
            'empresa_id',
            'user_id'
        )
            ->withPivot(['id', 'rol', 'activo'])
            ->withTimestamps();
    }

    /**
     * Registros de la relación empresa-usuario.
     */
    public function empresaUsuarios(): HasMany
    {
        return $this->hasMany(EmpresaUsuario::class, 'empresa_id');
    }

    /**
     * Sucursales de la empresa.
     */
    public function sucursales(): HasMany
    {
        return $this->hasMany(Sucursal::class, 'empresa_id');
    }

    /**
     * Configuraciones de la empresa.
     */
    public function configuraciones(): HasMany
    {
        return $this->hasMany(
            EmpresaConfiguracion::class,
            'empresa_id'
        );
    }
}
