<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ConciliacionBancaria extends Model
{
    protected $table = 'conciliaciones_bancarias';

    protected $hidden = ['clave_idempotencia', 'solicitud_hash'];

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'empresa_id' => 'integer',
            'extracto_bancario_id' => 'integer',
            'linea_extracto_bancario_id' => 'integer',
            'movimiento_tesoreria_id' => 'integer',
            'usuario_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('La auditorÃ­a de conciliaciones es inmutable.'));
        static::deleting(fn (): never => throw new LogicException('La auditorÃ­a de conciliaciones no se elimina.'));
    }

    public function extracto(): BelongsTo
    {
        return $this->belongsTo(ExtractoBancario::class, 'extracto_bancario_id');
    }

    public function linea(): BelongsTo
    {
        return $this->belongsTo(LineaExtractoBancario::class, 'linea_extracto_bancario_id');
    }

    public function movimientoTesoreria(): BelongsTo
    {
        return $this->belongsTo(MovimientoTesoreria::class, 'movimiento_tesoreria_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
