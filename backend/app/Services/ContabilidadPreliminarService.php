<?php

namespace App\Services;

use App\Models\ComprobanteContableBorrador;
use App\Models\CuentaContable;
use App\Models\Empresa;
use App\Models\PeriodoContable;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ContabilidadPreliminarService
{
    public function cuentas(Empresa $empresa, bool $incluirInactivas = false): LengthAwarePaginator
    {
        return CuentaContable::query()->where('empresa_id', $empresa->getKey())
            ->when(! $incluirInactivas, fn (Builder $query): Builder => $query->where('activo', true))
            ->orderBy('codigo')->paginate(25);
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
        $cuenta = CuentaContable::query()->where('empresa_id', $empresa->getKey())->whereKey($cuentaId)->firstOrFail();
        $cuenta->forceFill([
            'nombre' => trim($datos['nombre']),
            'descripcion' => isset($datos['descripcion']) ? trim($datos['descripcion']) : null,
            'activo' => (bool) ($datos['activo'] ?? $cuenta->activo),
        ])->save();

        return $cuenta->refresh();
    }

    public function periodos(Empresa $empresa): LengthAwarePaginator
    {
        return PeriodoContable::query()->where('empresa_id', $empresa->getKey())->orderByDesc('anio')->orderByDesc('mes')->paginate(25);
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

    public function comprobantes(Empresa $empresa, ?int $periodoId = null): LengthAwarePaginator
    {
        return ComprobanteContableBorrador::query()->where('empresa_id', $empresa->getKey())
            ->when($periodoId !== null, fn (Builder $query): Builder => $query->where('periodo_contable_id', $periodoId))
            ->with('periodo')
            ->withSum('lineas as total_debe', 'debe')
            ->withSum('lineas as total_haber', 'haber')
            ->orderByDesc('fecha')->orderByDesc('id')->paginate(25);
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
            ->with(['periodo', 'lineas.cuenta'])->firstOrFail();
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

            return $comprobante->refresh()->load(['periodo', 'lineas.cuenta']);
        });
    }

    /** @param list<array<string, mixed>> $lineas @return list<array<string, mixed>> */
    private function validarCuentas(Empresa $empresa, array $lineas): array
    {
        $ids = array_unique(array_map(static fn (array $linea): int => (int) $linea['cuenta_contable_id'], $lineas));
        $cuentas = CuentaContable::query()->where('empresa_id', $empresa->getKey())->where('activo', true)->whereIn('id', $ids)->get()->keyBy('id');
        if ($cuentas->count() !== count($ids)) {
            throw ValidationException::withMessages(['lineas' => 'Cada cuenta debe existir, estar activa y pertenecer a la empresa actual.']);
        }

        return $lineas;
    }

    private function guardarLineas(ComprobanteContableBorrador $comprobante, Empresa $empresa, array $lineas): void
    {
        foreach (array_values($lineas) as $indice => $linea) {
            $comprobante->lineas()->create([
                'empresa_id' => $empresa->getKey(),
                'cuenta_contable_id' => (int) $linea['cuenta_contable_id'],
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
