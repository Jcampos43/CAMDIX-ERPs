<?php

namespace App\Services;

use App\Models\CancelacionComprobanteContableBorrador;
use App\Models\CentroCostoPreliminar;
use App\Models\ComprobanteContableBorrador;
use App\Models\CuentaContable;
use App\Models\Empresa;
use App\Models\PeriodoContable;
use App\Models\ReaperturaPeriodoContable;
use App\Models\ReglaIntegracionContablePreliminar;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ContabilidadPreliminarService
{
    public function centrosCosto(Empresa $empresa, bool $incluirInactivos = false): Collection
    {
        return CentroCostoPreliminar::query()->where('empresa_id', $empresa->getKey())
            ->when(! $incluirInactivos, fn (Builder $query): Builder => $query->where('activo', true))
            ->orderBy('codigo')->get();
    }

    public function crearCentroCosto(Empresa $empresa, User $usuario, array $datos): CentroCostoPreliminar
    {
        return DB::transaction(function () use ($empresa, $usuario, $datos): CentroCostoPreliminar {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $codigo = strtoupper(trim($datos['codigo']));
            if (CentroCostoPreliminar::query()->where('empresa_id', $bloqueada->getKey())->where('codigo', $codigo)->exists()) {
                throw ValidationException::withMessages(['codigo' => 'El código de centro de costo ya existe en la empresa.']);
            }

            return CentroCostoPreliminar::query()->create([
                'empresa_id' => $bloqueada->getKey(),
                'codigo' => $codigo,
                'nombre' => trim($datos['nombre']),
                'descripcion' => isset($datos['descripcion']) ? trim($datos['descripcion']) : null,
                'activo' => true,
                'usuario_crea_id' => $usuario->getKey(),
            ]);
        });
    }

    public function actualizarCentroCosto(Empresa $empresa, int $centroId, array $datos): CentroCostoPreliminar
    {
        return DB::transaction(function () use ($empresa, $centroId, $datos): CentroCostoPreliminar {
            $centro = CentroCostoPreliminar::query()->where('empresa_id', $empresa->getKey())
                ->whereKey($centroId)->lockForUpdate()->firstOrFail();
            $centro->forceFill([
                'nombre' => trim($datos['nombre']),
                'descripcion' => isset($datos['descripcion']) ? trim($datos['descripcion']) : null,
                'activo' => $datos['activo'] ?? $centro->activo,
            ])->save();

            return $centro->refresh();
        });
    }

    public function cuentas(Empresa $empresa, bool $incluirInactivas = false, int $porPagina = 25, ?string $buscar = null): LengthAwarePaginator
    {
        return CuentaContable::query()->where('empresa_id', $empresa->getKey())
            ->when(! $incluirInactivas, fn (Builder $query): Builder => $query->where('activo', true))
            ->when($buscar !== null && trim($buscar) !== '', fn (Builder $query): Builder => $query->where(function (Builder $subconsulta) use ($buscar): void {
                $termino = '%'.trim($buscar).'%';
                $subconsulta->where('codigo', 'like', $termino)->orWhere('nombre', 'like', $termino);
            }))
            ->orderBy('codigo')->paginate($porPagina);
    }

    public function crearCuenta(Empresa $empresa, User $usuario, array $datos): CuentaContable
    {
        return DB::transaction(function () use ($empresa, $usuario, $datos): CuentaContable {
            Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $codigo = strtoupper(trim($datos['codigo']));
            if (CuentaContable::query()->where('empresa_id', $empresa->getKey())->where('codigo', $codigo)->exists()) {
                throw ValidationException::withMessages(['codigo' => 'El código de cuenta ya existe en la empresa.']);
            }

            return CuentaContable::query()->create([
                'empresa_id' => $empresa->getKey(), 'codigo' => $codigo,
                'nombre' => trim($datos['nombre']),
                'descripcion' => isset($datos['descripcion']) ? trim($datos['descripcion']) : null,
                'activo' => true, 'usuario_crea_id' => $usuario->getKey(),
            ]);
        });
    }

    public function actualizarCuenta(Empresa $empresa, int $cuentaId, array $datos): CuentaContable
    {
        return DB::transaction(function () use ($empresa, $cuentaId, $datos): CuentaContable {
            Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $cuenta = CuentaContable::query()->where('empresa_id', $empresa->getKey())->whereKey($cuentaId)->lockForUpdate()->firstOrFail();
            $activo = (bool) ($datos['activo'] ?? $cuenta->activo);
            if (! $activo && $cuenta->activo && ReglaIntegracionContablePreliminar::query()
                ->where('empresa_id', $empresa->getKey())
                ->where(fn (Builder $query): Builder => $query->where('cuenta_debe_id', $cuenta->getKey())->orWhere('cuenta_haber_id', $cuenta->getKey()))
                ->exists()) {
                throw ValidationException::withMessages(['activo' => 'La cuenta está referenciada por una regla de integración preliminar. Modifica primero la regla para revisión.']);
            }

            $cuenta->forceFill([
                'nombre' => trim($datos['nombre']),
                'descripcion' => isset($datos['descripcion']) ? trim($datos['descripcion']) : null,
                'activo' => $activo,
            ])->save();

            return $cuenta->refresh();
        });
    }

    public function reglasIntegracion(Empresa $empresa, int $porPagina = 25): LengthAwarePaginator
    {
        return ReglaIntegracionContablePreliminar::query()->where('empresa_id', $empresa->getKey())
            ->with(['cuentaDebe:id,codigo,nombre,activo', 'cuentaHaber:id,codigo,nombre,activo'])
            ->orderBy('codigo')->paginate($porPagina);
    }

    public function buscarReglaIntegracion(Empresa $empresa, int $reglaId): ReglaIntegracionContablePreliminar
    {
        return ReglaIntegracionContablePreliminar::query()->where('empresa_id', $empresa->getKey())
            ->with(['cuentaDebe:id,codigo,nombre,activo', 'cuentaHaber:id,codigo,nombre,activo'])
            ->whereKey($reglaId)->firstOrFail();
    }

    public function crearReglaIntegracion(Empresa $empresa, User $usuario, array $datos): ReglaIntegracionContablePreliminar
    {
        return DB::transaction(function () use ($empresa, $usuario, $datos): ReglaIntegracionContablePreliminar {
            Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $this->validarCuentasActivasDeRegla($empresa, (int) $datos['cuenta_debe_id'], (int) $datos['cuenta_haber_id']);
            $codigo = strtoupper(trim($datos['codigo']));
            if (ReglaIntegracionContablePreliminar::query()->where('empresa_id', $empresa->getKey())->where('codigo', $codigo)->exists()) {
                throw ValidationException::withMessages(['codigo' => 'El código de regla ya existe en la empresa.']);
            }

            $regla = ReglaIntegracionContablePreliminar::query()->create([
                'empresa_id' => $empresa->getKey(), 'codigo' => $codigo,
                'nombre' => trim($datos['nombre']), 'descripcion' => isset($datos['descripcion']) ? trim($datos['descripcion']) : null,
                'modulo_origen' => $datos['modulo_origen'], 'evento_origen' => trim($datos['evento_origen']),
                'cuenta_debe_id' => (int) $datos['cuenta_debe_id'], 'cuenta_haber_id' => (int) $datos['cuenta_haber_id'],
                'estado_revision' => ReglaIntegracionContablePreliminar::ESTADO_REVISION_PENDIENTE,
                'usuario_crea_id' => $usuario->getKey(),
            ]);

            return $regla->load(['cuentaDebe:id,codigo,nombre,activo', 'cuentaHaber:id,codigo,nombre,activo']);
        });
    }

    public function actualizarReglaIntegracion(Empresa $empresa, User $usuario, int $reglaId, array $datos): ReglaIntegracionContablePreliminar
    {
        return DB::transaction(function () use ($empresa, $usuario, $reglaId, $datos): ReglaIntegracionContablePreliminar {
            Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $regla = ReglaIntegracionContablePreliminar::query()->where('empresa_id', $empresa->getKey())
                ->whereKey($reglaId)->lockForUpdate()->firstOrFail();
            $this->validarCuentasActivasDeRegla($empresa, (int) $datos['cuenta_debe_id'], (int) $datos['cuenta_haber_id']);

            $regla->forceFill([
                'nombre' => trim($datos['nombre']),
                'descripcion' => isset($datos['descripcion']) ? trim($datos['descripcion']) : null,
                'modulo_origen' => $datos['modulo_origen'], 'evento_origen' => trim($datos['evento_origen']),
                'cuenta_debe_id' => (int) $datos['cuenta_debe_id'], 'cuenta_haber_id' => (int) $datos['cuenta_haber_id'],
                'usuario_actualiza_id' => $usuario->getKey(),
            ])->save();

            return $regla->refresh()->load(['cuentaDebe:id,codigo,nombre,activo', 'cuentaHaber:id,codigo,nombre,activo']);
        });
    }

    private function validarCuentasActivasDeRegla(Empresa $empresa, int $cuentaDebeId, int $cuentaHaberId): void
    {
        if ($cuentaDebeId === $cuentaHaberId) {
            throw ValidationException::withMessages(['cuenta_haber_id' => 'Las cuentas del debe y haber deben ser distintas.']);
        }

        $cantidad = CuentaContable::query()->where('empresa_id', $empresa->getKey())
            ->whereIn('id', [$cuentaDebeId, $cuentaHaberId])->where('activo', true)
            ->lockForUpdate()->count();
        if ($cantidad !== 2) {
            throw ValidationException::withMessages(['cuenta_debe_id' => 'Ambas cuentas deben estar activas y pertenecer a la empresa actual.']);
        }
    }

    public function periodos(Empresa $empresa): LengthAwarePaginator
    {
        return PeriodoContable::query()->where('empresa_id', $empresa->getKey())
            ->withCount('reaperturas')->orderByDesc('anio')->orderByDesc('mes')->paginate(25);
    }

    public function historialReaperturas(Empresa $empresa, int $periodoId, int $porPagina = 25): LengthAwarePaginator
    {
        PeriodoContable::query()->where('empresa_id', $empresa->getKey())->whereKey($periodoId)->firstOrFail();

        return ReaperturaPeriodoContable::query()->where('empresa_id', $empresa->getKey())
            ->where('periodo_contable_id', $periodoId)
            ->with('usuario:id,name')
            ->orderByDesc('id')->paginate($porPagina);
    }

    public function crearPeriodo(Empresa $empresa, User $usuario, int $anio, int $mes): PeriodoContable
    {
        $inicio = sprintf('%04d-%02d-01', $anio, $mes);
        $fin = date('Y-m-t', strtotime($inicio));

        return DB::transaction(function () use ($empresa, $usuario, $anio, $mes, $inicio, $fin): PeriodoContable {
            Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            if (PeriodoContable::query()->where('empresa_id', $empresa->getKey())->where('anio', $anio)->where('mes', $mes)->exists()) {
                throw ValidationException::withMessages(['mes' => 'El periodo de esa empresa ya fue creado.']);
            }

            return PeriodoContable::query()->create([
                'empresa_id' => $empresa->getKey(), 'anio' => $anio, 'mes' => $mes,
                'fecha_inicio' => $inicio, 'fecha_fin' => $fin, 'estado' => PeriodoContable::ESTADO_ABIERTO,
                'usuario_crea_id' => $usuario->getKey(),
            ]);
        });
    }

    public function cerrarPeriodo(Empresa $empresa, User $usuario, int $periodoId): PeriodoContable
    {
        return DB::transaction(function () use ($empresa, $usuario, $periodoId): PeriodoContable {
            $periodo = PeriodoContable::query()->where('empresa_id', $empresa->getKey())->whereKey($periodoId)->lockForUpdate()->firstOrFail();
            if ($periodo->estado === PeriodoContable::ESTADO_CERRADO) {
                return $periodo;
            }

            $periodo->forceFill([
                'estado' => PeriodoContable::ESTADO_CERRADO,
                'usuario_cierra_id' => $usuario->getKey(),
                'cerrado_en' => now(),
            ])->save();

            return $periodo->refresh();
        });
    }

    /**
     * Reabre exclusivamente un periodo de trabajo preliminar. La transacción y
     * el bloqueo serializan reaperturas y cierres concurrentes del mismo periodo.
     * No publica vouchers ni modifica saldos contables.
     *
     * @return array{periodo: PeriodoContable, reapertura: ReaperturaPeriodoContable, repetida: bool}
     */
    public function reabrirPeriodo(
        Empresa $empresa,
        User $usuario,
        int $periodoId,
        string $motivo,
        string $claveIdempotencia,
    ): array {
        return DB::transaction(function () use ($empresa, $usuario, $periodoId, $motivo, $claveIdempotencia): array {
            $periodo = PeriodoContable::query()
                ->where('empresa_id', $empresa->getKey())
                ->whereKey($periodoId)
                ->lockForUpdate()
                ->firstOrFail();
            $motivoNormalizado = trim($motivo);
            if (mb_strlen($motivoNormalizado) < 3) {
                throw ValidationException::withMessages(['motivo' => 'El motivo debe contener al menos tres caracteres no vacíos.']);
            }
            $hash = hash('sha256', json_encode([
                'periodo_contable_id' => $periodo->getKey(),
                'motivo' => $motivoNormalizado,
            ], JSON_THROW_ON_ERROR));
            $existente = ReaperturaPeriodoContable::query()
                ->where('empresa_id', $empresa->getKey())
                ->where('periodo_contable_id', $periodo->getKey())
                ->where('clave_idempotencia', $claveIdempotencia)
                ->first();

            if ($existente !== null) {
                if (! hash_equals($existente->solicitud_hash, $hash)) {
                    throw new ConflictHttpException('La clave de idempotencia ya se utilizó para otra reapertura.');
                }

                return ['periodo' => $periodo, 'reapertura' => $existente, 'repetida' => true];
            }

            if ($periodo->estado !== PeriodoContable::ESTADO_CERRADO) {
                throw new ConflictHttpException('Solo se puede reabrir un periodo preliminar cerrado.');
            }

            $reapertura = ReaperturaPeriodoContable::query()->create([
                'empresa_id' => $empresa->getKey(),
                'periodo_contable_id' => $periodo->getKey(),
                'usuario_id' => $usuario->getKey(),
                'usuario_cierra_previo_id' => $periodo->usuario_cierra_id,
                'motivo' => $motivoNormalizado,
                'clave_idempotencia' => $claveIdempotencia,
                'solicitud_hash' => $hash,
                'cerrado_previo_en' => $periodo->cerrado_en,
                'created_at' => now(),
            ]);
            $periodo->forceFill([
                'estado' => PeriodoContable::ESTADO_ABIERTO,
                'usuario_cierra_id' => null,
                'cerrado_en' => null,
            ])->save();

            return ['periodo' => $periodo->refresh(), 'reapertura' => $reapertura, 'repetida' => false];
        });
    }

    public function comprobantes(Empresa $empresa, ?int $periodoId = null): LengthAwarePaginator
    {
        return ComprobanteContableBorrador::query()->where('empresa_id', $empresa->getKey())
            ->when($periodoId !== null, fn (Builder $query): Builder => $query->where('periodo_contable_id', $periodoId))
            ->with(['periodo', 'cancelacion.usuario'])
            ->withSum('lineas as total_debe', 'debe')
            ->withSum('lineas as total_haber', 'haber')
            ->orderByDesc('fecha')->orderByDesc('id')->paginate(25);
    }

    /**
     * Calcula una balanza informativa solo con vouchers en borrador, separada por moneda.
     * No representa saldos oficiales ni modifica la contabilidad.
     *
     * @return array<string, mixed>
     */
    public function balanzaPreliminar(Empresa $empresa, int $periodoId): array
    {
        $periodo = PeriodoContable::query()->where('empresa_id', $empresa->getKey())->whereKey($periodoId)->firstOrFail();
        $consulta = DB::table('comprobante_contable_borrador_lineas as linea')
            ->join('comprobantes_contables_borrador as comprobante', function ($join): void {
                $join->on('comprobante.empresa_id', '=', 'linea.empresa_id')
                    ->on('comprobante.id', '=', 'linea.comprobante_contable_borrador_id');
            })
            ->join('cuentas_contables as cuenta', function ($join): void {
                $join->on('cuenta.empresa_id', '=', 'linea.empresa_id')
                    ->on('cuenta.id', '=', 'linea.cuenta_contable_id');
            })
            ->where('comprobante.empresa_id', $empresa->getKey())
            ->where('comprobante.periodo_contable_id', $periodo->getKey())
            ->where('comprobante.estado', ComprobanteContableBorrador::ESTADO_BORRADOR)
            ->select([
                'comprobante.id as comprobante_id', 'comprobante.codigo_moneda',
                'cuenta.id as cuenta_id', 'cuenta.codigo', 'cuenta.nombre', 'linea.debe', 'linea.haber',
            ])
            ->orderBy('comprobante.codigo_moneda')->orderBy('cuenta.codigo')->orderBy('linea.numero_linea');

        $monedas = [];
        foreach ($consulta->cursor() as $linea) {
            $moneda = (string) $linea->codigo_moneda;
            $cuentaId = (int) $linea->cuenta_id;
            if (! isset($monedas[$moneda])) {
                $monedas[$moneda] = [
                    'codigo_moneda' => $moneda,
                    'total_debe' => BigDecimal::zero()->toScale(2),
                    'total_haber' => BigDecimal::zero()->toScale(2),
                    'comprobantes' => [],
                    'cuentas' => [],
                ];
            }
            if (! isset($monedas[$moneda]['cuentas'][$cuentaId])) {
                $monedas[$moneda]['cuentas'][$cuentaId] = [
                    'cuenta_contable_id' => $cuentaId, 'codigo' => (string) $linea->codigo,
                    'nombre' => (string) $linea->nombre,
                    'debe' => BigDecimal::zero()->toScale(2),
                    'haber' => BigDecimal::zero()->toScale(2),
                ];
            }

            $debe = BigDecimal::of((string) $linea->debe)->toScale(2);
            $haber = BigDecimal::of((string) $linea->haber)->toScale(2);
            $monedas[$moneda]['cuentas'][$cuentaId]['debe'] = $monedas[$moneda]['cuentas'][$cuentaId]['debe']->plus($debe);
            $monedas[$moneda]['cuentas'][$cuentaId]['haber'] = $monedas[$moneda]['cuentas'][$cuentaId]['haber']->plus($haber);
            $monedas[$moneda]['total_debe'] = $monedas[$moneda]['total_debe']->plus($debe);
            $monedas[$moneda]['total_haber'] = $monedas[$moneda]['total_haber']->plus($haber);
            $monedas[$moneda]['comprobantes'][(int) $linea->comprobante_id] = true;
        }

        foreach ($monedas as &$resumen) {
            $resumen['cuentas'] = array_values(array_map(static function (array $cuenta): array {
                $saldo = $cuenta['debe']->minus($cuenta['haber']);

                return [
                    'cuenta_contable_id' => $cuenta['cuenta_contable_id'], 'codigo' => $cuenta['codigo'],
                    'nombre' => $cuenta['nombre'], 'debe' => $cuenta['debe']->__toString(),
                    'haber' => $cuenta['haber']->__toString(), 'saldo_neto' => $saldo->__toString(),
                ];
            }, $resumen['cuentas']));
            $descuadre = $resumen['total_debe']->minus($resumen['total_haber']);
            $resumen['total_debe'] = $resumen['total_debe']->__toString();
            $resumen['total_haber'] = $resumen['total_haber']->__toString();
            $resumen['descuadre'] = $descuadre->abs()->__toString();
            $resumen['cuadrada'] = $descuadre->isZero();
            $resumen['cantidad_comprobantes'] = count($resumen['comprobantes']);
            unset($resumen['comprobantes']);
        }
        unset($resumen);

        return [
            'periodo' => [
                'id' => (int) $periodo->getKey(), 'anio' => (int) $periodo->anio, 'mes' => (int) $periodo->mes,
                'estado' => $periodo->estado,
            ],
            'monedas' => array_values($monedas),
            'solo_borradores' => true,
            'oficial' => false,
            'alcance' => 'Resumen informativo de vouchers en borrador. No es una balanza oficial ni genera saldos contables.',
        ];
    }

    /** @return array{comprobante:ComprobanteContableBorrador,repetida:bool} */
    public function crearBorrador(Empresa $empresa, User $usuario, int $periodoId, array $datos): array
    {
        $hash = $this->hash($periodoId, $datos);

        return DB::transaction(function () use ($empresa, $usuario, $periodoId, $datos, $hash): array {
            $periodo = PeriodoContable::query()->where('empresa_id', $empresa->getKey())->whereKey($periodoId)->lockForUpdate()->firstOrFail();
            $existente = ComprobanteContableBorrador::query()->where('empresa_id', $empresa->getKey())
                ->where('clave_idempotencia', $datos['clave_idempotencia'])->lockForUpdate()->first();
            if ($existente !== null) {
                if (! hash_equals($existente->hash_solicitud, $hash)) {
                    throw new ConflictHttpException('La clave de idempotencia ya se usó para otro borrador.');
                }

                return ['comprobante' => $existente->load(['periodo', 'lineas.cuenta']), 'repetida' => true];
            }

            $this->exigirPeriodoAbierto($periodo, $datos['fecha']);
            $lineas = $this->validarCuentas($empresa, $datos['lineas']);
            $comprobante = ComprobanteContableBorrador::query()->create([
                'empresa_id' => $empresa->getKey(), 'periodo_contable_id' => $periodo->getKey(),
                'fecha' => $datos['fecha'], 'codigo_moneda' => strtoupper($datos['codigo_moneda']),
                'glosa' => trim($datos['glosa']), 'estado' => ComprobanteContableBorrador::ESTADO_BORRADOR,
                'clave_idempotencia' => $datos['clave_idempotencia'], 'hash_solicitud' => $hash,
                'usuario_crea_id' => $usuario->getKey(),
            ]);
            $this->guardarLineas($comprobante, $empresa, $lineas);

            return ['comprobante' => $comprobante->load(['periodo', 'lineas.cuenta']), 'repetida' => false];
        });
    }

    public function buscarBorrador(Empresa $empresa, int $comprobanteId): ComprobanteContableBorrador
    {
        return ComprobanteContableBorrador::query()->where('empresa_id', $empresa->getKey())->whereKey($comprobanteId)
            ->with(['periodo', 'lineas.cuenta', 'cancelacion.usuario'])->firstOrFail();
    }

    public function actualizarBorrador(Empresa $empresa, int $comprobanteId, array $datos): ComprobanteContableBorrador
    {
        return DB::transaction(function () use ($empresa, $comprobanteId, $datos): ComprobanteContableBorrador {
            $comprobante = ComprobanteContableBorrador::query()->where('empresa_id', $empresa->getKey())
                ->whereKey($comprobanteId)->lockForUpdate()->firstOrFail();
            abort_unless($comprobante->estado === ComprobanteContableBorrador::ESTADO_BORRADOR, 409, 'Solo se pueden editar borradores.');
            $periodo = PeriodoContable::query()->where('empresa_id', $empresa->getKey())->whereKey($comprobante->periodo_contable_id)->lockForUpdate()->firstOrFail();
            $this->exigirPeriodoAbierto($periodo, $datos['fecha']);
            $lineas = $this->validarCuentas($empresa, $datos['lineas']);

            $comprobante->forceFill([
                'fecha' => $datos['fecha'], 'codigo_moneda' => strtoupper($datos['codigo_moneda']), 'glosa' => trim($datos['glosa']),
            ])->save();
            $comprobante->lineas()->delete();
            $this->guardarLineas($comprobante, $empresa, $lineas);

            return $comprobante->refresh()->load(['periodo', 'lineas.cuenta', 'cancelacion.usuario']);
        });
    }

    /**
     * Cancela un comprobante que sigue siendo preliminar. Conserva sus líneas y
     * agrega un evento inmutable; no publica ni revierte asientos definitivos.
     * Las escrituras permanecen en la misma transacción y conexión.
     *
     * @return array{comprobante: ComprobanteContableBorrador, cancelacion: CancelacionComprobanteContableBorrador, repetida: bool}
     */
    public function cancelarBorrador(
        Empresa $empresa,
        User $usuario,
        int $comprobanteId,
        string $motivo,
        string $claveIdempotencia,
    ): array {
        $motivo = trim($motivo);
        $claveIdempotencia = trim($claveIdempotencia);
        if (mb_strlen($motivo) < 3) {
            throw ValidationException::withMessages(['motivo' => 'El motivo debe contener al menos tres caracteres no vacíos.']);
        }
        if ($claveIdempotencia === '') {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La clave de idempotencia no puede estar vacía.']);
        }

        $hash = hash('sha256', json_encode([
            'comprobante_contable_borrador_id' => $comprobanteId,
            'motivo' => $motivo,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return DB::transaction(function () use ($empresa, $usuario, $comprobanteId, $motivo, $claveIdempotencia, $hash): array {
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $comprobante = ComprobanteContableBorrador::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereKey($comprobanteId)
                ->lockForUpdate()
                ->firstOrFail();

            $existente = CancelacionComprobanteContableBorrador::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('comprobante_contable_borrador_id', $comprobante->getKey())
                ->lockForUpdate()
                ->first();
            if ($existente !== null) {
                if ($existente->clave_idempotencia !== $claveIdempotencia || ! hash_equals($existente->solicitud_hash, $hash)) {
                    throw new ConflictHttpException('El comprobante ya tiene una cancelación registrada.');
                }

                return [
                    'comprobante' => $comprobante->load(['periodo', 'lineas.cuenta', 'cancelacion.usuario']),
                    'cancelacion' => $existente->load('usuario'),
                    'repetida' => true,
                ];
            }

            $claveUsada = CancelacionComprobanteContableBorrador::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->where('clave_idempotencia', $claveIdempotencia)
                ->lockForUpdate()
                ->exists();
            if ($claveUsada) {
                throw new ConflictHttpException('La clave de idempotencia ya se utilizó para cancelar otro comprobante.');
            }

            $periodo = PeriodoContable::query()
                ->where('empresa_id', $empresaBloqueada->getKey())
                ->whereKey($comprobante->periodo_contable_id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($comprobante->estado !== ComprobanteContableBorrador::ESTADO_BORRADOR) {
                throw new ConflictHttpException('Solo se pueden cancelar comprobantes que continúan en borrador.');
            }
            if ($periodo->estado !== PeriodoContable::ESTADO_ABIERTO) {
                throw new ConflictHttpException('Reabre el periodo preliminar antes de cancelar el borrador.');
            }

            $cancelacion = CancelacionComprobanteContableBorrador::query()->create([
                'empresa_id' => $empresaBloqueada->getKey(),
                'comprobante_contable_borrador_id' => $comprobante->getKey(),
                'usuario_id' => $usuario->getKey(),
                'motivo' => $motivo,
                'clave_idempotencia' => $claveIdempotencia,
                'solicitud_hash' => $hash,
                'created_at' => now(),
            ]);
            $comprobante->forceFill(['estado' => ComprobanteContableBorrador::ESTADO_CANCELADO])->save();

            return [
                'comprobante' => $comprobante->refresh()->load(['periodo', 'lineas.cuenta', 'cancelacion.usuario']),
                'cancelacion' => $cancelacion->load('usuario'),
                'repetida' => false,
            ];
        }, attempts: 3);
    }

    /** @param list<array<string, mixed>> $lineas @return list<array<string, mixed>> */
    private function validarCuentas(Empresa $empresa, array $lineas): array
    {
        $ids = array_unique(array_map(static fn (array $linea): int => (int) $linea['cuenta_contable_id'], $lineas));
        $cuentas = CuentaContable::query()->where('empresa_id', $empresa->getKey())->where('activo', true)->whereIn('id', $ids)->get()->keyBy('id');
        if ($cuentas->count() !== count($ids)) {
            throw ValidationException::withMessages(['lineas' => 'Cada cuenta debe existir, estar activa y pertenecer a la empresa actual.']);
        }

        $centrosIds = array_values(array_unique(array_map(
            static fn (array $linea): int => (int) $linea['centro_costo_id'],
            array_filter($lineas, static fn (array $linea): bool => isset($linea['centro_costo_id'])),
        )));
        $centros = $centrosIds === [] ? collect() : CentroCostoPreliminar::query()
            ->where('empresa_id', $empresa->getKey())->where('activo', true)->whereIn('id', $centrosIds)->get()->keyBy('id');
        if ($centros->count() !== count($centrosIds)) {
            throw ValidationException::withMessages(['lineas' => 'Cada centro de costo debe existir, estar activo y pertenecer a la empresa actual.']);
        }

        return array_map(static function (array $linea) use ($centros): array {
            $centro = isset($linea['centro_costo_id']) ? $centros->get((int) $linea['centro_costo_id']) : null;
            $linea['centro_costo_codigo'] = $centro?->codigo;
            $linea['centro_costo_nombre'] = $centro?->nombre;

            return $linea;
        }, $lineas);
    }

    private function guardarLineas(ComprobanteContableBorrador $comprobante, Empresa $empresa, array $lineas): void
    {
        foreach (array_values($lineas) as $indice => $linea) {
            $comprobante->lineas()->create([
                'empresa_id' => $empresa->getKey(),
                'cuenta_contable_id' => (int) $linea['cuenta_contable_id'],
                'centro_costo_id' => isset($linea['centro_costo_id']) ? (int) $linea['centro_costo_id'] : null,
                'centro_costo_codigo' => $linea['centro_costo_codigo'] ?? null,
                'centro_costo_nombre' => $linea['centro_costo_nombre'] ?? null,
                'numero_linea' => $indice + 1,
                'glosa' => isset($linea['glosa']) ? trim($linea['glosa']) : null,
                'debe' => $this->dinero((string) $linea['debe']),
                'haber' => $this->dinero((string) $linea['haber']),
            ]);
        }
    }

    private function exigirPeriodoAbierto(PeriodoContable $periodo, string $fecha): void
    {
        abort_unless($periodo->estado === PeriodoContable::ESTADO_ABIERTO, 409, 'El periodo contable está cerrado.');
        if ($fecha < (string) $periodo->fecha_inicio || $fecha > (string) $periodo->fecha_fin) {
            throw ValidationException::withMessages(['fecha' => 'La fecha debe pertenecer al periodo seleccionado.']);
        }
    }

    private function hash(int $periodoId, array $datos): string
    {
        return hash('sha256', json_encode(['periodo' => $periodoId, 'datos' => $datos], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function dinero(string $valor): string
    {
        return BigDecimal::of($valor)->toScale(2)->__toString();
    }
}
