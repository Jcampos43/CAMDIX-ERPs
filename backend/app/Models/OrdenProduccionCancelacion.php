<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrdenProduccionCancelacion extends Model
{
    public $timestamps = false;

    protected $table = 'orden_produccion_cancelaciones';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'orden_produccion_id' => 'integer',
            'usuario_id' => 'integer',
            'cancelada_at' => 'immutable_datetime',
        ];
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(OrdenProduccion::class, 'orden_produccion_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
