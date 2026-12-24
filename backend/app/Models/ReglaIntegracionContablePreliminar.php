<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReglaIntegracionContablePreliminar extends Model
{
    public const ESTADO_REVISION_PENDIENTE = 'pendiente_validacion_profesional';

    protected $table = 'reglas_integracion_contable_preliminares';

    protected $fillable = [
        'empresa_id', 'codigo', 'nombre', 'descripcion', 'modulo_origen', 'evento_origen',
        'cuenta_debe_id', 'cuenta_haber_id', 'estado_revision', 'usuario_crea_id', 'usuario_actualiza_id',
    ];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'cuenta_debe_id' => 'integer',
            'cuenta_haber_id' => 'integer',
            'usuario_crea_id' => 'integer',
            'usuario_actualiza_id' => 'integer',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function cuentaDebe(): BelongsTo
    {
        return $this->belongsTo(CuentaContable::class, 'cuenta_debe_id');
    }

    public function cuentaHaber(): BelongsTo
    {
        return $this->belongsTo(CuentaContable::class, 'cuenta_haber_id');
    }

    public function usuarioCrea(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_crea_id');
    }

    public function usuarioActualiza(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_actualiza_id');
    }
}
