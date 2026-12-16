<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'activo'])]
#[Hidden(['password', 'remember_token'])]
class AdministradorPlataforma extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $table = 'administradores_plataforma';

    protected static function booted(): void
    {
        static::updated(function (self $operador): void {
            if ($operador->wasChanged('activo') && ! $operador->activo) {
                $operador->tokens()->delete();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'activo' => 'boolean',
        ];
    }
}
