<?php

namespace App\Services;

use App\Models\ActivoFijo;
use App\Models\Almacen;
use App\Models\Empresa;
use App\Models\MovimientoActivoFijo;
use App\Models\PoliticaDepreciacionActivo;
use App\Models\Sucursal;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ActivosFijosService
{
    public function listar(Empresa $empresa, array $filtros): LengthAwarePaginator
    {
        $consulta = ActivoFijo::query()->where('empresa_id', $empresa->getKey())
            ->with(['sucursal:id,nombre', 'almacen:id,nombre', 'politicasDepreciacion']);

        if (! empty($filtros['buscar'])) {
            $buscar = trim((string) $filtros['buscar']);
            $consulta->where(fn (Builder $query): Builder => $query
                ->where('codigo', 'like', '%'.$buscar.'%')
                ->orWhere('nombre', 'like', '%'.$buscar.'%')
                ->orWhere('categoria', 'like', '%'.$buscar.'%'));
        }

        if (! empty($filtros['estado'])) {
            $consulta->where('estado', $filtros['estado']);
        }

        return $consulta->orderBy('codigo')->paginate((int) ($filtros['por_pagina'] ?? 25))
            ->through(fn (ActivoFijo $activo): array => $this->representar($activo));
    }

    public function buscar(Empresa $empresa, int $activoId): ActivoFijo
    {
        return ActivoFijo::query()->where('empresa_id', $empresa->getKey())->whereKey($activoId)
            ->with(['sucursal:id,nombre', 'almacen:id,nombre', 'politicasDepreciacion', 'movimientos.usuario:id,name'])
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    public function detalle(Empresa $empresa, int $activoId): array
    {
        return $this->representar($this->buscar($empresa, $activoId));
    }

    public function crear(Empresa $empresa, User $usuario, array $datos): ActivoFijo
    {
        return DB::transaction(function () use ($empresa, $usuario, $datos): ActivoFijo {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $this->validarUbicacion($empresaBloqueada, $datos['sucursal_id'] ?? null, $datos['almacen_id'] ?? null);
            $codigo = mb_strtoupper(trim($datos['codigo']));

            if (ActivoFijo::query()->where('empresa_id', $empresaBloqueada->getKey())->where('codigo', $codigo)->exists()) {
                throw ValidationException::withMessages(['codigo' => 'El código ya está registrado en la empresa.']);
            }

            $valor = BigDecimal::of($datos['valor_adquisicion'])->toScale(2, RoundingMode::HalfUp);
            $activo = ActivoFijo::query()->create([
                'empresa_id' => $empresaBloqueada->getKey(),
                'codigo' => $codigo,
                'nombre' => trim($datos['nombre']),
                'descripcion' => isset($datos['descripcion']) ? trim($datos['descripcion']) : null,
                'categoria' => trim($datos['categoria']),
                'fecha_adquisicion' => $datos['fecha_adquisicion'],
                'moneda' => $datos['moneda'],
                'valor_adquisicion' => (string) $valor,
                'estado' => 'activo',
                'sucursal_id' => $datos['sucursal_id'] ?? null,
                'almacen_id' => $datos['almacen_id'] ?? null,
            ]);

            $this->crearPoliticaBloqueada($empresaBloqueada, $activo, $usuario, [
                'metodo' => $datos['metodo_depreciacion'],
                'vida_util_meses' => (int) $datos['vida_util_meses'],
                'tasa_periodica_porcentaje' => $datos['tasa_periodica_porcentaje'] ?? null,
                'valor_residual' => (string) BigDecimal::of($datos['valor_residual'])->toScale(2, RoundingMode::HalfUp),
                'inicio_periodo' => $datos['inicio_periodo'],
                'vigente_desde' => $datos['fecha_adquisicion'],
            ]);

            MovimientoActivoFijo::query()->create([
                'empresa_id' => $empresaBloqueada->getKey(), 'activo_fijo_id' => $activo->getKey(),
                'tipo' => 'alta', 'fecha' => $datos['fecha_adquisicion'],
                'sucursal_destino_id' => $activo->sucursal_id, 'almacen_destino_id' => $activo->almacen_id,
                'motivo' => 'Alta de registro patrimonial. No genera asiento contable.', 'usuario_id' => $usuario->getKey(),
            ]);

            return $this->buscar($empresaBloqueada, (int) $activo->getKey());
        }, 3);
    }

    public function actualizar(Empresa $empresa, int $activoId, array $datos): ActivoFijo
    {
        return DB::transaction(function () use ($empresa, $activoId, $datos): ActivoFijo {
            Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $activo = ActivoFijo::query()->where('empresa_id', $empresa->getKey())->whereKey($activoId)->lockForUpdate()->firstOrFail();
            if ($activo->estado !== 'activo') {
                throw new HttpException(409, 'Solo se pueden editar activos vigentes.');
            }

            $activo->forceFill([
                'nombre' => trim($datos['nombre']),
                'descripcion' => isset($datos['descripcion']) ? trim($datos['descripcion']) : null,
                'categoria' => trim($datos['categoria']),
            ])->save();

            return $this->buscar($empresa, $activoId);
        }, 3);
    }

    public function transferir(Empresa $empresa, User $usuario, int $activoId, array $datos): array
    {
        return $this->operacionIdempotente($empresa, $usuario, $activoId, 'transferencia', $datos, function (ActivoFijo $activo, Empresa $empresaBloqueada) use ($usuario, $datos): MovimientoActivoFijo {
            if ($activo->estado !== 'activo') {
                throw new HttpException(409, 'Solo se pueden trasladar activos vigentes.');
            }

            $this->validarUbicacion($empresaBloqueada, $datos['sucursal_destino_id'] ?? null, $datos['almacen_destino_id'] ?? null, true);
            if ((int) ($datos['sucursal_destino_id'] ?? 0) === (int) ($activo->sucursal_id ?? 0)
                && (int) ($datos['almacen_destino_id'] ?? 0) === (int) ($activo->almacen_id ?? 0)) {
                throw ValidationException::withMessages(['almacen_destino_id' => 'Selecciona una ubicación distinta a la actual.']);
            }

            $movimiento = MovimientoActivoFijo::query()->create([
                'empresa_id' => $empresaBloqueada->getKey(), 'activo_fijo_id' => $activo->getKey(),
                'tipo' => 'transferencia', 'fecha' => $datos['fecha'],
                'sucursal_origen_id' => $activo->sucursal_id, 'almacen_origen_id' => $activo->almacen_id,
                'sucursal_destino_id' => $datos['sucursal_destino_id'] ?? null,
                'almacen_destino_id' => $datos['almacen_destino_id'] ?? null,
                'motivo' => trim($datos['motivo']), 'clave_idempotencia' => $datos['clave_idempotencia'],
                'solicitud_hash' => $this->hashSolicitud('transferencia', $datos), 'usuario_id' => $usuario->getKey(),
            ]);
            $activo->forceFill([
                'sucursal_id' => $datos['sucursal_destino_id'] ?? null,
                'almacen_id' => $datos['almacen_destino_id'] ?? null,
            ])->save();

            return $movimiento;
        });
    }

    public function darBaja(Empresa $empresa, User $usuario, int $activoId, array $datos): array
    {
        return $this->operacionIdempotente($empresa, $usuario, $activoId, 'baja', $datos, function (ActivoFijo $activo, Empresa $empresaBloqueada) use ($usuario, $datos): MovimientoActivoFijo {
            if ($activo->estado !== 'activo') {
                throw new HttpException(409, 'El activo ya no está vigente.');
            }

            $movimiento = MovimientoActivoFijo::query()->create([
                'empresa_id' => $empresaBloqueada->getKey(), 'activo_fijo_id' => $activo->getKey(),
                'tipo' => 'baja', 'fecha' => $datos['fecha'],
                'sucursal_origen_id' => $activo->sucursal_id, 'almacen_origen_id' => $activo->almacen_id,
                'motivo' => trim($datos['motivo']), 'clave_idempotencia' => $datos['clave_idempotencia'],
                'solicitud_hash' => $this->hashSolicitud('baja', $datos), 'usuario_id' => $usuario->getKey(),
            ]);
            $activo->forceFill(['estado' => 'dado_baja', 'fecha_baja' => $datos['fecha'], 'motivo_baja' => trim($datos['motivo'])])->save();

            return $movimiento;
        });
    }

    public function revertirBaja(Empresa $empresa, User $usuario, int $activoId, array $datos): array
    {
        return $this->operacionIdempotente($empresa, $usuario, $activoId, 'reversion_baja', $datos, function (ActivoFijo $activo, Empresa $empresaBloqueada) use ($usuario, $datos): MovimientoActivoFijo {
            if ($activo->estado !== 'dado_baja') {
                throw new HttpException(409, 'El activo no tiene una baja vigente para revertir.');
            }
            $baja = MovimientoActivoFijo::query()->where('empresa_id', $empresaBloqueada->getKey())
                ->where('activo_fijo_id', $activo->getKey())->where('tipo', 'baja')->latest('id')->first();
            if ($baja === null || MovimientoActivoFijo::query()->where('empresa_id', $empresaBloqueada->getKey())->where('movimiento_origen_id', $baja->getKey())->exists()) {
                throw new HttpException(409, 'La baja ya fue revertida o no existe.');
            }

            $movimiento = MovimientoActivoFijo::query()->create([
                'empresa_id' => $empresaBloqueada->getKey(), 'activo_fijo_id' => $activo->getKey(),
                'tipo' => 'reversion_baja', 'fecha' => $datos['fecha'],
                'sucursal_destino_id' => $baja->sucursal_origen_id, 'almacen_destino_id' => $baja->almacen_origen_id,
                'motivo' => trim($datos['motivo']), 'clave_idempotencia' => $datos['clave_idempotencia'],
                'solicitud_hash' => $this->hashSolicitud('reversion_baja', $datos),
                'movimiento_origen_id' => $baja->getKey(), 'usuario_id' => $usuario->getKey(),
            ]);
            $activo->forceFill([
                'estado' => 'activo', 'fecha_baja' => null, 'motivo_baja' => null,
                'sucursal_id' => $baja->sucursal_origen_id, 'almacen_id' => $baja->almacen_origen_id,
            ])->save();

            return $movimiento;
        });
    }

    public function crearVersionDepreciacion(Empresa $empresa, User $usuario, int $activoId, array $datos): PoliticaDepreciacionActivo
    {
        return DB::transaction(function () use ($empresa, $usuario, $activoId, $datos): PoliticaDepreciacionActivo {
            Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $activo = ActivoFijo::query()->where('empresa_id', $empresa->getKey())->whereKey($activoId)->lockForUpdate()->firstOrFail();
            $this->validarPolitica($activo, $datos);
            $version = (int) PoliticaDepreciacionActivo::query()->where('empresa_id', $empresa->getKey())
                ->where('activo_fijo_id', $activoId)->max('version') + 1;

            return PoliticaDepreciacionActivo::query()->create([
                'empresa_id' => $empresa->getKey(), 'activo_fijo_id' => $activoId, 'version' => $version,
                'metodo' => $datos['metodo_depreciacion'], 'vida_util_meses' => (int) $datos['vida_util_meses'],
                'tasa_periodica_porcentaje' => $datos['tasa_periodica_porcentaje'] ?? null,
                'valor_residual' => (string) BigDecimal::of($datos['valor_residual'])->toScale(2, RoundingMode::HalfUp),
                'inicio_periodo' => $datos['inicio_periodo'], 'vigente_desde' => $datos['vigente_desde'],
                'usuario_id' => $usuario->getKey(),
            ]);
        }, 3);
    }

    public function simularDepreciacion(Empresa $empresa, int $activoId, int $politicaId, string $fechaCorte): array
    {
        $activo = ActivoFijo::query()->where('empresa_id', $empresa->getKey())->whereKey($activoId)->firstOrFail();
        $politica = PoliticaDepreciacionActivo::query()->where('empresa_id', $empresa->getKey())
            ->where('activo_fijo_id', $activoId)->whereKey($politicaId)->firstOrFail();

        return $this->calcularSimulacion($activo, $politica, $fechaCorte);
    }

    /** @return array<string, mixed> */
    private function calcularSimulacion(ActivoFijo $activo, PoliticaDepreciacionActivo $politica, string $fechaCorte): array
    {
        $costo = BigDecimal::of($activo->valor_adquisicion)->toScale(2, RoundingMode::HalfUp);
        $residual = BigDecimal::of($politica->valor_residual)->toScale(2, RoundingMode::HalfUp);
        $depreciable = $costo->minus($residual)->toScale(2, RoundingMode::HalfUp);
        $periodos = [];
        $acumulada = BigDecimal::zero()->toScale(2);
        $corte = CarbonImmutable::parse($fechaCorte)->endOfDay();

        if (in_array($politica->metodo, ['lineal', 'saldo_decreciente'], true)
            && $politica->vida_util_meses > 0 && $corte->greaterThanOrEqualTo($politica->vigente_desde)) {
            $inicioAdquisicion = CarbonImmutable::parse($activo->fecha_adquisicion)->startOfMonth();
            if ($politica->inicio_periodo === 'mes_siguiente') {
                $inicioAdquisicion = $inicioAdquisicion->addMonthNoOverflow();
            }
            $inicioVigencia = CarbonImmutable::parse($politica->vigente_desde)->startOfMonth();
            $inicio = $inicioVigencia->greaterThan($inicioAdquisicion) ? $inicioVigencia : $inicioAdquisicion;
            $cuota = $politica->metodo === 'lineal'
                ? $depreciable->dividedBy((int) $politica->vida_util_meses, 2, RoundingMode::HalfUp)
                : null;
            $tasa = $politica->metodo === 'saldo_decreciente'
                ? BigDecimal::of((string) $politica->tasa_periodica_porcentaje)->toScale(2, RoundingMode::HalfUp)
                : null;
            for ($indice = 0; $indice < $politica->vida_util_meses; $indice++) {
                $mes = $inicio->addMonthsNoOverflow($indice)->endOfMonth();
                if ($mes->greaterThan($corte)) {
                    break;
                }
                $restante = $depreciable->minus($acumulada)->toScale(2, RoundingMode::HalfUp);
                if ($politica->metodo === 'lineal') {
                    $importe = $indice === $politica->vida_util_meses - 1 || $cuota->isGreaterThan($restante) ? $restante : $cuota;
                } else {
                    $importe = $restante->multipliedBy($tasa)->dividedBy('100', 2, RoundingMode::HalfUp);
                    $importe = BigDecimal::min($restante, $importe)->toScale(2, RoundingMode::HalfUp);
                    if ($importe->isZero()) {
                        break;
                    }
                }
                $acumulada = $acumulada->plus($importe)->toScale(2, RoundingMode::HalfUp);
                $periodos[] = [
                    'periodo' => $mes->format('Y-m'), 'fecha' => $mes->format('Y-m-d'),
                    'depreciacion_preliminar' => (string) $importe,
                    'acumulada_preliminar' => (string) $acumulada,
                ];
            }
        }

        $valorLibro = BigDecimal::max($costo->minus($acumulada), $residual)->toScale(2, RoundingMode::HalfUp);

        return [
            'activo' => ['id' => (int) $activo->getKey(), 'codigo' => $activo->codigo, 'moneda' => $activo->moneda],
            'politica' => ['id' => (int) $politica->getKey(), 'version' => (int) $politica->version, 'metodo' => $politica->metodo,
                'vida_util_meses' => (int) $politica->vida_util_meses,
                'tasa_periodica_porcentaje' => $politica->tasa_periodica_porcentaje === null ? null : (string) $politica->tasa_periodica_porcentaje,
                'valor_residual' => (string) $residual,
                'inicio_periodo' => $politica->inicio_periodo, 'vigente_desde' => $politica->vigente_desde->format('Y-m-d')],
            'fecha_corte' => $corte->format('Y-m-d'), 'valor_adquisicion' => (string) $costo,
            'base_depreciable_preliminar' => (string) $depreciable,
            'depreciacion_acumulada_preliminar' => (string) $acumulada,
            'valor_libros_preliminar' => (string) $valorLibro,
            'periodos' => $periodos,
            'alcance' => 'Simulación matemática en la moneda del activo. No es depreciación contable/fiscal, no genera asientos, no modifica el activo ni afecta impuestos.',
        ];
    }

    /**
     * Simulates a paginated portfolio using each asset's latest policy effective
     * on the cutoff date. This is a read-only preliminary report; it never posts
     * depreciation or changes an asset's carrying amount.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function simularDepreciacionPortafolio(Empresa $empresa, string $fechaCorte, int $porPagina, ?int $pagina = null): LengthAwarePaginator
    {
        $corte = CarbonImmutable::parse($fechaCorte)->startOfDay();

        return ActivoFijo::query()->where('empresa_id', $empresa->getKey())->where('estado', 'activo')
            ->with('politicasDepreciacion')->orderBy('codigo')
            ->paginate($porPagina, ['*'], 'page', $pagina)
            ->through(function (ActivoFijo $activo) use ($fechaCorte, $corte): array {
                $politica = $activo->politicasDepreciacion
                    ->filter(fn (PoliticaDepreciacionActivo $version): bool => $version->vigente_desde->startOfDay()->lessThanOrEqualTo($corte))
                    ->sortByDesc(fn (PoliticaDepreciacionActivo $version): string => $version->vigente_desde->format('Y-m-d').'|'.str_pad((string) $version->version, 6, '0', STR_PAD_LEFT))
                    ->first();

                return [
                    'activo' => ['id' => (int) $activo->getKey(), 'codigo' => $activo->codigo, 'nombre' => $activo->nombre, 'moneda' => $activo->moneda],
                    'politica_id' => $politica === null ? null : (int) $politica->getKey(),
                    'simulacion' => $politica === null
                        ? null
                        : $this->calcularSimulacion($activo, $politica, $fechaCorte),
                ];
            });
    }

    private function operacionIdempotente(Empresa $empresa, User $usuario, int $activoId, string $tipo, array $datos, callable $operacion): array
    {
        return DB::transaction(function () use ($empresa, $activoId, $tipo, $datos, $operacion): array {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $activo = ActivoFijo::query()->where('empresa_id', $empresaBloqueada->getKey())->whereKey($activoId)->lockForUpdate()->firstOrFail();
            $hash = $this->hashSolicitud($tipo, $datos);
            $existente = MovimientoActivoFijo::query()->where('empresa_id', $empresaBloqueada->getKey())
                ->where('clave_idempotencia', $datos['clave_idempotencia'])->first();
            if ($existente !== null) {
                if ($existente->tipo !== $tipo || ! hash_equals((string) $existente->solicitud_hash, $hash)) {
                    throw new HttpException(409, 'La clave de idempotencia ya fue utilizada para otra operación.');
                }

                return ['movimiento' => $this->representarMovimiento($existente), 'repetido' => true,
                    'activo' => $this->representar($this->buscar($empresaBloqueada, $activoId))];
            }

            $movimiento = $operacion($activo, $empresaBloqueada);

            return ['movimiento' => $this->representarMovimiento($movimiento), 'repetido' => false,
                'activo' => $this->representar($this->buscar($empresaBloqueada, $activoId))];
        }, 3);
    }

    private function crearPoliticaBloqueada(Empresa $empresa, ActivoFijo $activo, User $usuario, array $datos): PoliticaDepreciacionActivo
    {
        $this->validarPolitica($activo, [
            'metodo_depreciacion' => $datos['metodo'], 'vida_util_meses' => $datos['vida_util_meses'],
            'tasa_periodica_porcentaje' => $datos['tasa_periodica_porcentaje'] ?? null,
            'valor_residual' => $datos['valor_residual'], 'inicio_periodo' => $datos['inicio_periodo'],
        ]);

        return PoliticaDepreciacionActivo::query()->create([
            'empresa_id' => $empresa->getKey(), 'activo_fijo_id' => $activo->getKey(), 'version' => 1,
            'metodo' => $datos['metodo'], 'vida_util_meses' => $datos['vida_util_meses'],
            'tasa_periodica_porcentaje' => $datos['tasa_periodica_porcentaje'] ?? null,
            'valor_residual' => $datos['valor_residual'], 'inicio_periodo' => $datos['inicio_periodo'],
            'vigente_desde' => $datos['vigente_desde'], 'usuario_id' => $usuario->getKey(),
        ]);
    }

    private function validarPolitica(ActivoFijo $activo, array $datos): void
    {
        $residual = BigDecimal::of($datos['valor_residual']);
        if ($residual->isGreaterThan(BigDecimal::of($activo->valor_adquisicion))) {
            throw ValidationException::withMessages(['valor_residual' => 'El valor residual no puede superar el valor de adquisición.']);
        }
        if (in_array($datos['metodo_depreciacion'], ['lineal', 'saldo_decreciente'], true) && (int) $datos['vida_util_meses'] < 1) {
            throw ValidationException::withMessages(['vida_util_meses' => 'La simulación requiere una vida útil de al menos un mes.']);
        }
        if ($datos['metodo_depreciacion'] === 'saldo_decreciente') {
            $tasa = isset($datos['tasa_periodica_porcentaje'])
                ? BigDecimal::of((string) $datos['tasa_periodica_porcentaje'])
                : BigDecimal::zero();
            if ($tasa->isLessThanOrEqualTo(BigDecimal::zero()) || $tasa->isGreaterThan(BigDecimal::of('100'))) {
                throw ValidationException::withMessages(['tasa_periodica_porcentaje' => 'La simulación por porcentaje de saldo requiere una tasa mayor que cero y no mayor a 100% por período.']);
            }
        }
        if ($datos['metodo_depreciacion'] === 'sin_depreciacion' && (int) $datos['vida_util_meses'] !== 0) {
            throw ValidationException::withMessages(['vida_util_meses' => 'Para no depreciar, la vida útil se registra como cero.']);
        }
    }

    private function validarUbicacion(Empresa $empresa, ?int $sucursalId, ?int $almacenId, bool $requiereDestino = false): void
    {
        if ($requiereDestino && $sucursalId === null && $almacenId === null) {
            throw ValidationException::withMessages(['almacen_destino_id' => 'Selecciona una sucursal o almacén de destino.']);
        }
        if ($sucursalId !== null && ! Sucursal::query()->where('empresa_id', $empresa->getKey())->whereKey($sucursalId)->where('activo', true)->exists()) {
            throw (new ModelNotFoundException)->setModel(Sucursal::class, [$sucursalId]);
        }
        if ($almacenId !== null && ! Almacen::query()->where('empresa_id', $empresa->getKey())->whereKey($almacenId)->where('activo', true)->exists()) {
            throw (new ModelNotFoundException)->setModel(Almacen::class, [$almacenId]);
        }
    }

    private function hashSolicitud(string $tipo, array $datos): string
    {
        $normalizados = $datos;
        unset($normalizados['clave_idempotencia']);
        ksort($normalizados);

        return hash('sha256', $tipo.'|'.json_encode($normalizados, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function representar(ActivoFijo $activo): array
    {
        $politica = $activo->politicasDepreciacion->first();

        return [
            'id' => (int) $activo->getKey(), 'codigo' => $activo->codigo, 'nombre' => $activo->nombre,
            'descripcion' => $activo->descripcion, 'categoria' => $activo->categoria,
            'fecha_adquisicion' => $activo->fecha_adquisicion->format('Y-m-d'), 'moneda' => $activo->moneda,
            'valor_adquisicion' => (string) $activo->valor_adquisicion, 'estado' => $activo->estado,
            'sucursal' => $activo->sucursal === null ? null : ['id' => (int) $activo->sucursal->getKey(), 'nombre' => $activo->sucursal->nombre],
            'almacen' => $activo->almacen === null ? null : ['id' => (int) $activo->almacen->getKey(), 'nombre' => $activo->almacen->nombre],
            'fecha_baja' => $activo->fecha_baja?->format('Y-m-d'), 'motivo_baja' => $activo->motivo_baja,
            'politica_depreciacion' => $politica === null ? null : [
                'id' => (int) $politica->getKey(), 'version' => (int) $politica->version, 'metodo' => $politica->metodo,
                'vida_util_meses' => (int) $politica->vida_util_meses,
                'tasa_periodica_porcentaje' => $politica->tasa_periodica_porcentaje === null ? null : (string) $politica->tasa_periodica_porcentaje,
                'valor_residual' => (string) $politica->valor_residual,
                'inicio_periodo' => $politica->inicio_periodo, 'vigente_desde' => $politica->vigente_desde->format('Y-m-d'),
            ],
            'politicas_depreciacion' => $activo->politicasDepreciacion->map(fn (PoliticaDepreciacionActivo $version): array => [
                'id' => (int) $version->getKey(), 'version' => (int) $version->version, 'metodo' => $version->metodo,
                'vida_util_meses' => (int) $version->vida_util_meses,
                'tasa_periodica_porcentaje' => $version->tasa_periodica_porcentaje === null ? null : (string) $version->tasa_periodica_porcentaje,
                'valor_residual' => (string) $version->valor_residual,
                'inicio_periodo' => $version->inicio_periodo, 'vigente_desde' => $version->vigente_desde->format('Y-m-d'),
            ])->values(),
            'movimientos' => $activo->relationLoaded('movimientos') ? $activo->movimientos->map(fn (MovimientoActivoFijo $movimiento): array => $this->representarMovimiento($movimiento))->values() : [],
        ];
    }

    /** @return array<string, mixed> */
    private function representarMovimiento(MovimientoActivoFijo $movimiento): array
    {
        return [
            'id' => (int) $movimiento->getKey(), 'tipo' => $movimiento->tipo,
            'fecha' => $movimiento->fecha->format('Y-m-d'), 'motivo' => $movimiento->motivo,
            'sucursal_origen_id' => $movimiento->sucursal_origen_id, 'almacen_origen_id' => $movimiento->almacen_origen_id,
            'sucursal_destino_id' => $movimiento->sucursal_destino_id, 'almacen_destino_id' => $movimiento->almacen_destino_id,
            'movimiento_origen_id' => $movimiento->movimiento_origen_id,
            'usuario' => $movimiento->relationLoaded('usuario') && $movimiento->usuario !== null
                ? ['id' => (int) $movimiento->usuario->getKey(), 'name' => $movimiento->usuario->name] : null,
            'creado_en' => $movimiento->created_at?->toISOString(),
        ];
    }
}
