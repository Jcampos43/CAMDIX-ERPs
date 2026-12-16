<?php

namespace App\Services;

use App\Models\ConciliacionBancaria;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\ExtractoBancario;
use App\Models\LineaExtractoBancario;
use App\Models\MovimientoTesoreria;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ConciliacionBancariaService
{
    /** @return LengthAwarePaginator */
    public function listar(Empresa $empresa, int $porPagina = 20)
    {
        return $empresa->hasMany(ExtractoBancario::class, 'empresa_id')
            ->with(['cuentaBancaria', 'usuarioRegistra', 'usuarioCierra'])
            ->orderByDesc('fecha_hasta')
            ->orderByDesc('id')
            ->paginate($porPagina);
    }

    /** @param array<string, mixed> $datos */
    public function importar(Empresa $empresa, User $usuario, array $datos): ExtractoBancario
    {
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'cuenta_bancaria_id' => ['required', 'integer', 'min:1'],
            'fecha_desde' => ['required', 'date_format:Y-m-d'],
            'fecha_hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_desde'],
            'saldo_inicial' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'saldo_final' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'lineas' => ['required', 'array', 'min:1', 'max:1000'],
            'lineas.*.empresa_id' => ['prohibited'],
            'lineas.*.fecha' => ['required', 'date_format:Y-m-d'],
            'lineas.*.referencia' => ['sometimes', 'nullable', 'string', 'max:120'],
            'lineas.*.descripcion' => ['sometimes', 'nullable', 'string', 'max:250'],
            'lineas.*.sentido' => ['required', 'string', 'in:ingreso,egreso'],
            'lineas.*.importe' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
        ])->validate();

        $normalizado = $this->normalizarImportacion($validado);
        $hashDatos = $normalizado;
        unset($hashDatos['clave_idempotencia']);
        $hash = $this->hash($hashDatos);

        return $this->enTransaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $normalizado, $hash): ExtractoBancario {
            $cuenta = $bloqueada->cuentasBancarias()
                ->whereKey($normalizado['cuenta_bancaria_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $existente = $bloqueada->hasMany(ExtractoBancario::class, 'empresa_id')
                ->where('clave_idempotencia', $normalizado['clave_idempotencia'])
                ->lockForUpdate()
                ->first();
            if ($existente !== null) {
                $this->verificarHash($existente->solicitud_hash, $hash);

                return $this->cargarExtracto($existente);
            }

            $saldoEsperado = BigDecimal::of($normalizado['saldo_inicial']);
            foreach ($normalizado['lineas'] as $linea) {
                if ($linea['fecha'] < $normalizado['fecha_desde'] || $linea['fecha'] > $normalizado['fecha_hasta']) {
                    throw ValidationException::withMessages(['lineas' => 'La fecha de cada línea debe pertenecer al periodo del extracto.']);
                }
                $importe = BigDecimal::of($linea['importe']);
                if (! $importe->isGreaterThan('0')) {
                    throw ValidationException::withMessages(['lineas' => 'Cada importe debe ser mayor que cero.']);
                }
                $saldoEsperado = $linea['sentido'] === 'ingreso'
                    ? $saldoEsperado->plus($importe)->toScale(2)
                    : $saldoEsperado->minus($importe)->toScale(2);
            }

            $saldoFinal = BigDecimal::of($normalizado['saldo_final']);
            if (! $saldoEsperado->isEqualTo($saldoFinal)) {
                throw ValidationException::withMessages(['saldo_final' => 'El saldo final debe ser igual al saldo inicial más ingresos menos egresos.']);
            }

            $mismoPeriodo = $bloqueada->hasMany(ExtractoBancario::class, 'empresa_id')
                ->where('cuenta_bancaria_id', $cuenta->getKey())
                ->where('fecha_desde', $normalizado['fecha_desde'])
                ->where('fecha_hasta', $normalizado['fecha_hasta'])
                ->lockForUpdate()
                ->first();
            if ($mismoPeriodo !== null) {
                $this->verificarHash($mismoPeriodo->solicitud_hash, $hash);

                return $this->cargarExtracto($mismoPeriodo);
            }

            $extracto = new ExtractoBancario;
            $extracto->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'cuenta_bancaria_id' => $cuenta->getKey(),
                'usuario_registra_id' => $usuario->getKey(),
                'fecha_desde' => $normalizado['fecha_desde'],
                'fecha_hasta' => $normalizado['fecha_hasta'],
                'moneda' => $cuenta->moneda,
                'saldo_inicial' => $normalizado['saldo_inicial'],
                'saldo_final' => $normalizado['saldo_final'],
                'clave_idempotencia' => $normalizado['clave_idempotencia'],
                'solicitud_hash' => $hash,
            ])->save();

            foreach ($normalizado['lineas'] as $indice => $linea) {
                $registro = new LineaExtractoBancario;
                $registro->forceFill([
                    'empresa_id' => $bloqueada->getKey(),
                    'extracto_bancario_id' => $extracto->getKey(),
                    'numero_linea' => $indice + 1,
                    ...$linea,
                ]);
                $extracto->lineas()->save($registro);
            }

            return $this->cargarExtracto($extracto);
        });
    }

    public function obtener(Empresa $empresa, int $extractoId): ExtractoBancario
    {
        $extracto = $empresa->hasMany(ExtractoBancario::class, 'empresa_id')->whereKey($extractoId)->firstOrFail();

        return $this->cargarExtracto($extracto);
    }

    /** @return LengthAwarePaginator */
    public function candidatos(Empresa $empresa, int $extractoId, int $lineaId, int $porPagina = 20)
    {
        $extracto = $empresa->hasMany(ExtractoBancario::class, 'empresa_id')->whereKey($extractoId)->firstOrFail();
        $linea = $extracto->lineas()->whereKey($lineaId)->firstOrFail();
        abort_if($extracto->cerrado_at !== null, 409, 'El extracto está cerrado.');
        abort_if($this->ultimoEvento($empresa, $extracto, $linea)?->evento === 'conciliar', 409, 'La línea ya está conciliada.');

        return $empresa->movimientosTesoreria()
            ->where('cuenta_bancaria_id', $extracto->cuenta_bancaria_id)
            ->where('moneda', $extracto->moneda)
            ->where('sentido', $linea->sentido)
            ->where('importe', $linea->importe)
            ->whereNotExists(function (Builder $evento): void {
                $evento->selectRaw('1')
                    ->from('conciliaciones_bancarias as evento_conciliar')
                    ->whereColumn('evento_conciliar.empresa_id', 'movimientos_tesoreria.empresa_id')
                    ->whereColumn('evento_conciliar.movimiento_tesoreria_id', 'movimientos_tesoreria.id')
                    ->where('evento_conciliar.evento', 'conciliar')
                    ->whereNotExists(function (Builder $posterior): void {
                        $posterior->selectRaw('1')
                            ->from('conciliaciones_bancarias as evento_posterior')
                            ->whereColumn('evento_posterior.empresa_id', 'evento_conciliar.empresa_id')
                            ->whereColumn('evento_posterior.linea_extracto_bancario_id', 'evento_conciliar.linea_extracto_bancario_id')
                            ->whereColumn('evento_posterior.id', '>', 'evento_conciliar.id');
                    });
            })
            ->orderBy('fecha')
            ->orderBy('id')
            ->paginate($porPagina);
    }

    /** @param array<string, mixed> $datos */
    public function conciliar(Empresa $empresa, User $usuario, int $extractoId, int $lineaId, array $datos): ConciliacionBancaria
    {
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'movimiento_tesoreria_id' => ['required', 'integer', 'min:1'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ])->validate();
        $hash = $this->hash([
            'evento' => 'conciliar',
            'extracto_bancario_id' => $extractoId,
            'linea_extracto_bancario_id' => $lineaId,
            'movimiento_tesoreria_id' => (int) $validado['movimiento_tesoreria_id'],
        ]);

        return $this->enTransaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $extractoId, $lineaId, $validado, $hash): ConciliacionBancaria {
            $extracto = $this->bloquearExtracto($bloqueada, $extractoId);
            $linea = $extracto->lineas()->whereKey($lineaId)->lockForUpdate()->firstOrFail();
            $existente = $this->buscarEventoIdempotente($bloqueada, $validado['clave_idempotencia'], $hash);
            if ($existente !== null) {
                return $existente;
            }
            abort_if($extracto->cerrado_at !== null, 409, 'El extracto está cerrado.');

            $movimiento = $bloqueada->movimientosTesoreria()
                ->where('cuenta_bancaria_id', $extracto->cuenta_bancaria_id)
                ->whereKey($validado['movimiento_tesoreria_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $this->validarCoincidencia($extracto, $linea, $movimiento);
            abort_if($this->ultimoEvento($bloqueada, $extracto, $linea)?->evento === 'conciliar', 409, 'La línea ya está conciliada.');
            abort_if($this->movimientoConciliado($bloqueada, (int) $movimiento->getKey()), 409, 'El movimiento ya está conciliado en otro extracto.');

            return $this->crearEvento($bloqueada, $extracto, $linea, $movimiento, $usuario, 'conciliar', $validado['clave_idempotencia'], $hash, null);
        });
    }

    /** @param array<string, mixed> $datos */
    public function desconciliar(Empresa $empresa, User $usuario, int $extractoId, int $lineaId, array $datos): ConciliacionBancaria
    {
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ])->validate();
        $hash = $this->hash([
            'evento' => 'desconciliar',
            'extracto_bancario_id' => $extractoId,
            'linea_extracto_bancario_id' => $lineaId,
            'motivo' => $validado['motivo'],
        ]);

        return $this->enTransaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $extractoId, $lineaId, $validado, $hash): ConciliacionBancaria {
            $extracto = $this->bloquearExtracto($bloqueada, $extractoId);
            $linea = $extracto->lineas()->whereKey($lineaId)->lockForUpdate()->firstOrFail();
            $existente = $this->buscarEventoIdempotente($bloqueada, $validado['clave_idempotencia'], $hash);
            if ($existente !== null) {
                return $existente;
            }
            abort_if($extracto->cerrado_at !== null, 409, 'El extracto cerrado no se puede modificar.');
            $ultimo = $this->ultimoEvento($bloqueada, $extracto, $linea);
            abort_unless($ultimo?->evento === 'conciliar', 409, 'La línea no tiene una conciliación vigente.');

            $movimiento = $bloqueada->movimientosTesoreria()
                ->where('cuenta_bancaria_id', $extracto->cuenta_bancaria_id)
                ->whereKey($ultimo->movimiento_tesoreria_id)
                ->lockForUpdate()
                ->firstOrFail();

            return $this->crearEvento(
                $bloqueada,
                $extracto,
                $linea,
                $movimiento,
                $usuario,
                'desconciliar',
                $validado['clave_idempotencia'],
                $hash,
                $validado['motivo']
            );
        });
    }

    public function cerrar(Empresa $empresa, User $usuario, int $extractoId): ExtractoBancario
    {
        return $this->enTransaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $extractoId): ExtractoBancario {
            $extracto = $this->bloquearExtracto($bloqueada, $extractoId);
            if ($extracto->cerrado_at !== null) {
                return $this->cargarExtracto($extracto);
            }

            $totalLineas = $extracto->lineas()->count();
            $totalConciliadas = $this->eventosActivosDelExtracto($bloqueada, $extracto)->count();
            abort_unless($totalLineas > 0 && $totalLineas === $totalConciliadas, 409, 'Todas las líneas deben estar conciliadas antes de cerrar el extracto.');

            DB::table('extractos_bancarios')
                ->where('empresa_id', $bloqueada->getKey())
                ->where('id', $extracto->getKey())
                ->whereNull('cerrado_at')
                ->update([
                    'cerrado_at' => now(),
                    'usuario_cierra_id' => $usuario->getKey(),
                    'updated_at' => now(),
                ]);

            $cerrado = $bloqueada->hasMany(ExtractoBancario::class, 'empresa_id')
                ->whereKey($extracto->getKey())
                ->firstOrFail();

            return $this->cargarExtracto($cerrado);
        });
    }

    private function cargarExtracto(ExtractoBancario $extracto): ExtractoBancario
    {
        $extracto->load([
            'cuentaBancaria', 'lineas.eventos.movimientoTesoreria',
        ]);
        foreach ($extracto->lineas as $linea) {
            $ultimo = $linea->eventos->last();
            $linea->setAttribute('conciliacion_actual', $ultimo?->evento === 'conciliar' ? $ultimo : null);
        }

        return $extracto;
    }

    /** @param array<string, mixed> $datos @return array<string, mixed> */
    private function normalizarImportacion(array $datos): array
    {
        $datos['cuenta_bancaria_id'] = (int) $datos['cuenta_bancaria_id'];
        $datos['saldo_inicial'] = (string) BigDecimal::of($datos['saldo_inicial'])->toScale(2, RoundingMode::Unnecessary);
        $datos['saldo_final'] = (string) BigDecimal::of($datos['saldo_final'])->toScale(2, RoundingMode::Unnecessary);
        $datos['lineas'] = array_values(array_map(function (array $linea): array {
            return [
                'fecha' => $linea['fecha'],
                'referencia' => $linea['referencia'] ?? null,
                'descripcion' => $linea['descripcion'] ?? null,
                'sentido' => $linea['sentido'],
                'importe' => (string) BigDecimal::of($linea['importe'])->toScale(2, RoundingMode::Unnecessary),
            ];
        }, $datos['lineas']));

        return $datos;
    }

    private function validarCoincidencia(ExtractoBancario $extracto, LineaExtractoBancario $linea, MovimientoTesoreria $movimiento): void
    {
        if ($movimiento->moneda !== $extracto->moneda
            || $movimiento->sentido !== $linea->sentido
            || ! BigDecimal::of((string) $movimiento->importe)->isEqualTo((string) $linea->importe)) {
            throw ValidationException::withMessages(['movimiento_tesoreria_id' => 'El movimiento debe coincidir exactamente en moneda, sentido e importe.']);
        }
    }

    private function bloquearExtracto(Empresa $empresa, int $extractoId): ExtractoBancario
    {
        return $empresa->hasMany(ExtractoBancario::class, 'empresa_id')->whereKey($extractoId)->lockForUpdate()->firstOrFail();
    }

    private function ultimoEvento(Empresa $empresa, ExtractoBancario $extracto, LineaExtractoBancario $linea): ?ConciliacionBancaria
    {
        return ConciliacionBancaria::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('extracto_bancario_id', $extracto->getKey())
            ->where('linea_extracto_bancario_id', $linea->getKey())
            ->orderByDesc('id')
            ->first();
    }

    private function movimientoConciliado(Empresa $empresa, int $movimientoId): bool
    {
        return DB::table('conciliaciones_bancarias as evento_conciliar')
            ->where('evento_conciliar.empresa_id', $empresa->getKey())
            ->where('evento_conciliar.movimiento_tesoreria_id', $movimientoId)
            ->where('evento_conciliar.evento', 'conciliar')
            ->whereNotExists(function (Builder $posterior): void {
                $posterior->selectRaw('1')
                    ->from('conciliaciones_bancarias as evento_posterior')
                    ->whereColumn('evento_posterior.empresa_id', 'evento_conciliar.empresa_id')
                    ->whereColumn('evento_posterior.linea_extracto_bancario_id', 'evento_conciliar.linea_extracto_bancario_id')
                    ->whereColumn('evento_posterior.id', '>', 'evento_conciliar.id');
            })
            ->exists();
    }

    private function eventosActivosDelExtracto(Empresa $empresa, ExtractoBancario $extracto): Builder
    {
        return DB::table('conciliaciones_bancarias as evento_conciliar')
            ->where('evento_conciliar.empresa_id', $empresa->getKey())
            ->where('evento_conciliar.extracto_bancario_id', $extracto->getKey())
            ->where('evento_conciliar.evento', 'conciliar')
            ->whereNotExists(function (Builder $posterior): void {
                $posterior->selectRaw('1')
                    ->from('conciliaciones_bancarias as evento_posterior')
                    ->whereColumn('evento_posterior.empresa_id', 'evento_conciliar.empresa_id')
                    ->whereColumn('evento_posterior.linea_extracto_bancario_id', 'evento_conciliar.linea_extracto_bancario_id')
                    ->whereColumn('evento_posterior.id', '>', 'evento_conciliar.id');
            });
    }

    private function buscarEventoIdempotente(Empresa $empresa, string $clave, string $hash): ?ConciliacionBancaria
    {
        $existente = ConciliacionBancaria::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('clave_idempotencia', $clave)
            ->lockForUpdate()
            ->first();
        if ($existente !== null) {
            $this->verificarHash($existente->solicitud_hash, $hash);

            return $existente->load(['linea', 'movimientoTesoreria']);
        }

        return $existente;
    }

    private function crearEvento(
        Empresa $empresa,
        ExtractoBancario $extracto,
        LineaExtractoBancario $linea,
        MovimientoTesoreria $movimiento,
        User $usuario,
        string $evento,
        string $clave,
        string $hash,
        ?string $motivo
    ): ConciliacionBancaria {
        $registro = new ConciliacionBancaria;
        $registro->forceFill([
            'empresa_id' => $empresa->getKey(),
            'extracto_bancario_id' => $extracto->getKey(),
            'linea_extracto_bancario_id' => $linea->getKey(),
            'movimiento_tesoreria_id' => $movimiento->getKey(),
            'usuario_id' => $usuario->getKey(),
            'evento' => $evento,
            'clave_idempotencia' => $clave,
            'solicitud_hash' => $hash,
            'motivo' => $motivo,
        ])->save();

        return $registro->load(['linea', 'movimientoTesoreria']);
    }

    /** @param array<string, mixed> $datos */
    private function hash(array $datos): string
    {
        return hash('sha256', json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function verificarHash(string $hashExistente, string $hash): void
    {
        abort_unless(hash_equals($hashExistente, $hash), 409, 'La clave de idempotencia ya se utilizó con datos diferentes.');
    }

    private function enTransaccion(Empresa $empresa, User $usuario, callable $operacion): mixed
    {
        return DB::transaction(function () use ($empresa, $usuario, $operacion): mixed {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa está inactiva.');
            abort_unless(EmpresaUsuario::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('user_id', $usuario->getKey())
                ->where('activo', true)
                ->exists(), 403, 'El usuario no tiene membresía activa en la empresa.');

            return $operacion($bloqueada);
        }, 3);
    }
}
