<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class ExtractoBancario extends Model
{
    protected $table = 'extractos_bancarios';

    protected $hidden = ['clave_idempotencia', 'solicitud_hash'];

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'cuenta_bancaria_id' => 'integer',
            'usuario_registra_id' => 'integer',
            'usuario_cierra_id' => 'integer',
            'fecha_desde' => 'date:Y-m-d',
            'fecha_hasta' => 'date:Y-m-d',
            'saldo_inicial' => 'decimal:2',
            'saldo_final' => 'decimal:2',
            'cerrado_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Los extractos bancarios no se modifican.'));
        static::deleting(fn (): never => throw new LogicException('Los extractos bancarios no se eliminan.'));
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function cuentaBancaria(): BelongsTo
    {
        return $this->belongsTo(CuentaBancaria::class, 'cuenta_bancaria_id');
    }

    public function usuarioRegistra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_registra_id');
    }

    public function usuarioCierra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_cierra_id');
    }

    public function lineas(): HasMany
    {
        return $this->hasMany(LineaExtractoBancario::class, 'extracto_bancario_id');
    }
}
