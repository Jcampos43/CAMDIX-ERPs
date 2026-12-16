<?php

namespace App\Services;

use App\Models\Cobro;
use App\Models\CuentaBancaria;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\MovimientoTesoreria;
use App\Models\Pago;
use App\Models\ReembolsoFinanciero;
use App\Models\ReversionAplicacionCobro;
use App\Models\ReversionAplicacionPago;
use App\Models\SesionCaja;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReembolsoFinancieroService
{
    public function __construct(private readonly LiquidacionFinancieraService $liquidaciones) {}

    /** @param array<string, mixed> $datos */
    public function registrar(Empresa $empresa, User $usuario, string $tipo, int $operacionId, array $datos): ReembolsoFinanciero
    {
        abort_unless(in_array($tipo, ['cobro', 'pago'], true), 404);

        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'origen_tipo' => ['required', Rule::in(['caja', 'banco'])],
            'caja_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'caja'), 'nullable', 'integer', 'min:1'],
            'sesion_caja_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'caja'), 'nullable', 'integer', 'min:1'],
            'cuenta_bancaria_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'banco'), 'nullable', 'integer', 'min:1'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'tipo_cambio' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$/'],
            'importe' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ])->validate();
        $hash = $this->hash($validado);

        return DB::transaction(function () use ($empresa, $usuario, $tipo, $operacionId, $validado, $hash): ReembolsoFinanciero {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa está inactiva.');
            abort_unless(EmpresaUsuario::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('user_id', $usuario->getKey())
                ->where('activo', true)
                ->exists(), 403, 'El usuario no tiene una membresía activa en esta empresa.');

            $modelo = $tipo === 'cobro' ? Cobro::class : Pago::class;
            /** @var Cobro|Pago $operacion */
            $operacion = $modelo::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->whereKey($operacionId)
                ->lockForUpdate()
                ->firstOrFail();

            $existentePorClave = ReembolsoFinanciero::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $validado['clave_idempotencia'])
                ->lockForUpdate()
                ->first();
            if ($existentePorClave !== null) {
                $campoOrigen = $tipo.'_id';
                if ($existentePorClave->operacion_tipo === $tipo
                    && (int) $existentePorClave->{$campoOrigen} === (int) $operacion->getKey()
                    && hash_equals((string) $existentePorClave->solicitud_hash, $hash)) {
                    return $existentePorClave->load('movimiento');
                }

                abort(409, 'La clave de idempotencia ya fue utilizada para otro reembolso.');
            }

            abort_if($operacion->reversion()->exists(), 409, 'No se puede reembolsar una operación ya revertida.');

            $importe = BigDecimal::of($validado['importe'])->toScale(2, RoundingMode::Unnecessary);
            if (! $importe->isGreaterThan('0')) {
                throw ValidationException::withMessages(['importe' => 'El importe debe ser mayor que cero.']);
            }

            $reembolsable = BigDecimal::of($this->saldoReembolsable($operacion))->toScale(2);
            if ($importe->isGreaterThan($reembolsable)) {
                throw ValidationException::withMessages(['importe' => 'El reembolso no puede superar el importe recibido o pagado que aún no fue reembolsado.']);
            }

            $saldoNoAplicado = BigDecimal::of($this->liquidaciones->saldoDisponible($operacion))->toScale(2);
            $importeAReabrir = $importe->isGreaterThan($saldoNoAplicado)
                ? $importe->minus($saldoNoAplicado)->toScale(2)
                : BigDecimal::zero()->toScale(2);

            $origen = $this->validarOrigen($bloqueada, $validado, $operacion);
            $tasa = BigDecimal::of($validado['tipo_cambio'])->toScale(10, RoundingMode::Unnecessary);
            $this->validarTasa($bloqueada, (string) $operacion->moneda, $tasa);
            $importeBase = $importe->multipliedBy($tasa)->toScale(2, RoundingMode::HalfUp);
            $equivalenteOriginal = $importe->multipliedBy((string) $operacion->tipo_cambio)->toScale(2, RoundingMode::HalfUp);

            if ($tipo === 'cobro') {
                $saldoOrigen = $origen['sesion_caja_id'] !== null
                    ? $this->saldoEnMonedaDeCaja((int) $origen['sesion_caja_id'])
                    : $this->saldoEnMonedaDeBanco((int) $bloqueada->getKey(), (int) $origen['cuenta_bancaria_id']);
                if ($importe->isGreaterThan($saldoOrigen)) {
                    throw ValidationException::withMessages(['importe' => 'El origen no tiene saldo suficiente para reembolsar el cobro.']);
                }
            }

            $reembolso = new ReembolsoFinanciero;
            $reembolso->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'operacion_tipo' => $tipo,
                'cobro_id' => $tipo === 'cobro' ? $operacion->getKey() : null,
                'pago_id' => $tipo === 'pago' ? $operacion->getKey() : null,
                'caja_id' => $origen['caja_id'],
                'sesion_caja_id' => $origen['sesion_caja_id'],
                'cuenta_bancaria_id' => $origen['cuenta_bancaria_id'],
                'usuario_registra_id' => $usuario->getKey(),
                'fecha' => $validado['fecha'],
                'moneda' => $operacion->moneda,
                'tipo_cambio' => (string) $tasa,
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $importeBase,
                'diferencia_cambio' => (string) $equivalenteOriginal->minus($importeBase)->toScale(2),
                'clave_idempotencia' => $validado['clave_idempotencia'],
                'solicitud_hash' => $hash,
                'motivo' => trim($validado['motivo']),
            ])->save();

            if ($importeAReabrir->isGreaterThan('0')) {
                $this->revertirAplicaciones($bloqueada, $operacion, $reembolso, $tipo, $importeAReabrir);
            }

            $movimiento = new MovimientoTesoreria;
            $movimiento->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'caja_id' => $origen['caja_id'],
                'sesion_caja_id' => $origen['sesion_caja_id'],
                'cuenta_bancaria_id' => $origen['cuenta_bancaria_id'],
                'reembolso_id' => $reembolso->getKey(),
                'usuario_registra_id' => $usuario->getKey(),
                'tipo' => 'reembolso_'.$tipo,
                'sentido' => $tipo === 'cobro' ? 'egreso' : 'ingreso',
                'fecha' => Carbon::parse($validado['fecha']),
                'moneda' => $operacion->moneda,
                'tipo_cambio' => (string) $tasa,
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $importeBase,
                'descripcion' => 'Reembolso financiero: '.trim($validado['motivo']),
                'clave_idempotencia' => 'reembolso:'.$reembolso->getKey(),
            ])->save();

            return $reembolso->load([
                'movimiento',
                'reversionesAplicacionesCobros.aplicacion',
                'reversionesAplicacionesPagos.aplicacion',
            ]);
        });
    }

    public function saldoReembolsable(Cobro|Pago $operacion): string
    {
        if ($operacion->reversion()->exists()) {
            return '0.00';
        }

        $tipo = $operacion instanceof Cobro ? 'cobro' : 'pago';
        $reembolsado = ReembolsoFinanciero::query()
            ->where('empresa_id', $operacion->empresa_id)
            ->where('operacion_tipo', $tipo)
            ->where($tipo.'_id', $operacion->getKey())
            ->sum('importe');
        $saldo = BigDecimal::of((string) $operacion->importe_total)->minus((string) $reembolsado)->toScale(2);

        return (string) ($saldo->isNegative() ? BigDecimal::zero()->toScale(2) : $saldo);
    }

    private function revertirAplicaciones(
        Empresa $empresa,
        Cobro|Pago $operacion,
        ReembolsoFinanciero $reembolso,
        string $tipo,
        BigDecimal $importePorRevertir,
    ): void {
        $configuracion = $tipo === 'cobro' ? [
            'modelo' => ReversionAplicacionCobro::class,
            'columna_aplicacion' => 'cobro_aplicacion_id',
        ] : [
            'modelo' => ReversionAplicacionPago::class,
            'columna_aplicacion' => 'pago_aplicacion_id',
        ];

        $aplicaciones = $operacion->aplicaciones()
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        foreach ($aplicaciones as $aplicacion) {
            if (! $importePorRevertir->isGreaterThan('0')) {
                break;
            }

            $reversiones = $aplicacion->reversiones()->lockForUpdate()->get();
            $importeOperacionRevertido = $reversiones->reduce(
                fn (BigDecimal $suma, Model $reversion): BigDecimal => $suma->plus((string) $reversion->importe_operacion)->toScale(2),
                BigDecimal::zero()->toScale(2),
            );
            $importeCuentaRevertido = $reversiones->reduce(
                fn (BigDecimal $suma, Model $reversion): BigDecimal => $suma->plus((string) $reversion->importe_cuenta)->toScale(2),
                BigDecimal::zero()->toScale(2),
            );
            $importeOperacionOriginal = BigDecimal::of((string) $aplicacion->importe_operacion)->toScale(2);
            $importeCuentaOriginal = BigDecimal::of((string) $aplicacion->importe_cuenta)->toScale(2);
            $disponibleOperacion = $importeOperacionOriginal->minus($importeOperacionRevertido)->toScale(2);

            if (! $disponibleOperacion->isGreaterThan('0')) {
                continue;
            }

            $importeOperacion = $importePorRevertir->isLessThan($disponibleOperacion)
                ? $importePorRevertir
                : $disponibleOperacion;
            $importeOperacionRevertidoFinal = $importeOperacionRevertido->plus($importeOperacion)->toScale(2);
            $importeCuentaDisponible = $importeCuentaOriginal->minus($importeCuentaRevertido)->toScale(2);

            if ($importeOperacionRevertidoFinal->isEqualTo($importeOperacionOriginal)) {
                $importeCuenta = $importeCuentaDisponible;
            } else {
                $cuentaRevertidaAcumulada = $importeCuentaOriginal
                    ->multipliedBy($importeOperacionRevertidoFinal)
                    ->dividedBy($importeOperacionOriginal, 2, RoundingMode::HalfUp);
                $importeCuenta = $cuentaRevertidaAcumulada->minus($importeCuentaRevertido)->toScale(2);
            }

            $cuenta = $aplicacion->cuenta()->firstOrFail();
            $tasaOperacion = BigDecimal::of((string) $operacion->tipo_cambio)->toScale(10, RoundingMode::Unnecessary);
            $tasaCuenta = BigDecimal::of((string) $cuenta->tipo_cambio)->toScale(10, RoundingMode::Unnecessary);
            $importeBase = $importeCuenta->multipliedBy($tasaCuenta)->toScale(2, RoundingMode::HalfUp);
            $diferenciaCambio = $importeOperacion
                ->multipliedBy($tasaOperacion)
                ->toScale(2, RoundingMode::HalfUp)
                ->minus($importeBase)
                ->toScale(2);

            $modeloReversion = $configuracion['modelo'];
            $reversion = new $modeloReversion;
            $reversion->forceFill([
                'empresa_id' => $empresa->getKey(),
                'reembolso_id' => $reembolso->getKey(),
                $configuracion['columna_aplicacion'] => $aplicacion->getKey(),
                'fecha' => $reembolso->fecha,
                'importe_operacion' => (string) $importeOperacion,
                'importe_cuenta' => (string) $importeCuenta,
                'importe_moneda_base' => (string) $importeBase,
                'diferencia_cambio' => (string) $diferenciaCambio,
                'tipo_cambio_operacion' => (string) $tasaOperacion,
                'tipo_cambio_cuenta' => (string) $tasaCuenta,
            ])->save();

            $importePorRevertir = $importePorRevertir->minus($importeOperacion)->toScale(2);
        }

        if ($importePorRevertir->isGreaterThan('0')) {
            throw ValidationException::withMessages(['importe' => 'No fue posible distribuir el reembolso entre las aplicaciones vigentes.']);
        }
    }

    /** @param array<string, mixed> $datos
     * @return array{caja_id: int|null, sesion_caja_id: int|null, cuenta_bancaria_id: int|null}
     */
    private function validarOrigen(Empresa $empresa, array $datos, Cobro|Pago $operacion): array
    {
        if ($datos['origen_tipo'] === 'caja') {
            if ($operacion->caja_id === null || (int) $operacion->caja_id !== (int) $datos['caja_id']) {
                throw ValidationException::withMessages(['caja_id' => 'El reembolso debe utilizar la misma caja del movimiento original.']);
            }
            $caja = $empresa->cajas()->whereKey($datos['caja_id'])->lockForUpdate()->firstOrFail();
            abort_unless($caja->activo, 409, 'La caja está inactiva.');
            $sesion = $empresa->sesionesCaja()
                ->whereKey($datos['sesion_caja_id'])
                ->where('caja_id', $caja->getKey())
                ->where('estado', SesionCaja::ESTADO_ABIERTA)
                ->lockForUpdate()
                ->firstOrFail();

            return ['caja_id' => (int) $caja->getKey(), 'sesion_caja_id' => (int) $sesion->getKey(), 'cuenta_bancaria_id' => null];
        }

        if ($operacion->cuenta_bancaria_id === null || (int) $operacion->cuenta_bancaria_id !== (int) $datos['cuenta_bancaria_id']) {
            throw ValidationException::withMessages(['cuenta_bancaria_id' => 'El reembolso debe utilizar la misma cuenta bancaria del movimiento original.']);
        }
        $cuenta = CuentaBancaria::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($datos['cuenta_bancaria_id'])
            ->lockForUpdate()
            ->firstOrFail();
        abort_unless($cuenta->activo, 409, 'La cuenta bancaria está inactiva.');
        abort_unless($cuenta->moneda === $operacion->moneda, 409, 'La moneda de la cuenta no coincide con la operación original.');

        return ['caja_id' => null, 'sesion_caja_id' => null, 'cuenta_bancaria_id' => (int) $cuenta->getKey()];
    }

    private function validarTasa(Empresa $empresa, string $moneda, BigDecimal $tasa): void
    {
        if (! $tasa->isGreaterThan('0')) {
            throw ValidationException::withMessages(['tipo_cambio' => 'El tipo de cambio debe ser positivo.']);
        }
        if ($moneda === $empresa->codigo_moneda && ! $tasa->isEqualTo('1')) {
            throw ValidationException::withMessages(['tipo_cambio' => 'El tipo de cambio debe ser 1 para la moneda base de la empresa.']);
        }
    }

    private function saldoEnMonedaDeCaja(int $sesionCajaId): BigDecimal
    {
        return $this->saldoDeMovimientos(MovimientoTesoreria::query()->where('sesion_caja_id', $sesionCajaId));
    }

    private function saldoEnMonedaDeBanco(int $empresaId, int $cuentaBancariaId): BigDecimal
    {
        return $this->saldoDeMovimientos(MovimientoTesoreria::query()
            ->where('empresa_id', $empresaId)
            ->where('cuenta_bancaria_id', $cuentaBancariaId));
    }

    private function saldoDeMovimientos(Builder $consulta): BigDecimal
    {
        $movimientos = $consulta->orderBy('id')->lockForUpdate()->get(['sentido', 'importe']);
        $saldo = BigDecimal::zero()->toScale(2);
        foreach ($movimientos as $movimiento) {
            $importe = BigDecimal::of((string) $movimiento->importe)->toScale(2);
            $saldo = $movimiento->sentido === 'ingreso'
                ? $saldo->plus($importe)->toScale(2)
                : $saldo->minus($importe)->toScale(2);
        }

        return $saldo;
    }

    /** @param array<string, mixed> $datos */
    private function hash(array $datos): string
    {
        return hash('sha256', json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
