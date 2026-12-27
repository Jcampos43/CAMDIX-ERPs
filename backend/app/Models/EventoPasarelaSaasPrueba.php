<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventoPasarelaSaasPrueba extends Model
{
    public $timestamps = false;

    protected $table = 'eventos_pasarela_saas_prueba';

    protected $fillable = [
        'proveedor',
        'evento_id',
        'tipo_evento',
        'empresa_id',
        'suscripcion_empresa_id',
        'administrador_plataforma_id',
        'hash_payload',
        'resultado',
        'procesado_en',
        'created_at',
    ];

    protected $hidden = ['hash_payload'];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new \LogicException('Los eventos de la pasarela de prueba son append-only.');
        });
        static::deleting(static function (): never {
            throw new \LogicException('Los eventos de la pasarela de prueba son append-only.');
        });
    }

    protected function casts(): array
    {
        return [
            'resultado' => 'array',
            'procesado_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function suscripcion(): BelongsTo
    {
        return $this->belongsTo(SuscripcionEmpresa::class, 'suscripcion_empresa_id');
    }

    public function administrador(): BelongsTo
    {
        return $this->belongsTo(AdministradorPlataforma::class, 'administrador_plataforma_id');
    }
}
