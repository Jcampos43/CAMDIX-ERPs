<?php

namespace App\Services;

use App\Models\CuentaPorCobrar;
use App\Models\CuentaPorCobrarCuota;
use App\Models\CuentaPorPagar;
use App\Models\CuentaPorPagarCuota;
use App\Models\Empresa;
use App\Models\LetraFinanciera;
use App\Models\LetraPorCobrar;
use App\Models\LetraPorPagar;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class LetrasCambioService
{
    public function __construct(private readonly LiquidacionFinancieraService $saldos) {}

    /** @param array<string, mixed> $datos */
    public function registrar(Empresa $empresa, User $usuario, string $tipo, array $datos): LetraFinanciera
    {
        $config = $this->configuracion($tipo);
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'cuenta_id' => ['prohibited'],
            'cuota_id' => ['required', 'integer', 'min:1'],
            'numero' => ['required', 'string', 'max:50'],
            'fecha_emision' => ['required', 'date_format:Y-m-d'],
            'fecha_vencimiento' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_emision'],
            'importe' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'moneda' => ['prohibited'],
            'tipo_cambio' => ['prohibited'],
            'clave_idempotencia' => ['required', 'string', 'max:100'],
        ])->validate();

        $hash = hash('sha256', json_encode([
            'tipo' => $tipo,
            'cuota_id' => (int) $validado['cuota_id'],
            'numero' => trim($validado['numero']),
            'fecha_emision' => $validado['fecha_emision'],
            'fecha_vencimiento' => $validado['fecha_vencimiento'],
            'importe' => (string) BigDecimal::of($validado['importe'])->toScale(2),
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($empresa, $usuario, $validado, $hash, $config): LetraFinanciera {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $modelo = $config['modelo'];
            $existente = $modelo::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $validado['clave_idempotencia'])
                ->first();

            if ($existente !== null) {
                if (! hash_equals((string) $existente->solicitud_hash, $hash)) {
                    throw new ConflictHttpException('La clave de idempotencia ya se utilizó con otros datos.');
                }

                return $existente->load(['cuenta', 'cuota']);
            }

            $cuota = $config['modelo_cuota']::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->whereKey((int) $validado['cuota_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $cuenta = $config['modelo_cuenta']::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->whereKey($cuota->{$config['columna_cuenta']})
                ->lockForUpdate()
                ->firstOrFail();

            $cuenta->load($config['relaciones_saldo']);
            $this->saldos->anexarSaldoCuenta($cuenta);
            $cuotaConSaldo = $cuenta->cuotas->firstWhere('id', $cuota->getKey());
            abort_unless($cuotaConSaldo !== null, 404);

            $pendiente = BigDecimal::of((string) $cuotaConSaldo->saldo_pendiente)->toScale(2);
            if (! $pendiente->isGreaterThan('0')) {
                throw ValidationException::withMessages(['cuota_id' => 'El vencimiento no tiene saldo pendiente para documentar.']);
            }

            $letraActiva = $modelo::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('cuota_id', $cuota->getKey())
                ->where('estado', '!=', 'anulada')
                ->lockForUpdate()
                ->exists();
            if ($letraActiva) {
                throw ValidationException::withMessages(['cuota_id' => 'El vencimiento ya tiene una letra vigente. Anule la letra anterior antes de registrar otra.']);
            }

            $importe = BigDecimal::of((string) $validado['importe'])->toScale(2);
            if (! $importe->isEqualTo($pendiente)) {
                throw ValidationException::withMessages(['importe' => 'La letra debe cubrir exactamente el saldo pendiente del vencimiento.']);
            }
            if ($modelo::query()->where('empresa_id', $bloqueada->getKey())->where('numero', trim($validado['numero']))->exists()) {
                throw ValidationException::withMessages(['numero' => 'El número ya está registrado en esta empresa.']);
            }

            $tipoCambio = BigDecimal::of((string) $cuenta->tipo_cambio);
            $importeBase = $importe->multipliedBy($tipoCambio)->toScale(2, RoundingMode::HalfUp);
            $fecha = now();
            $letra = new $modelo;
            $letra->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'cuenta_id' => $cuenta->getKey(),
                'cuota_id' => $cuota->getKey(),
                'numero' => trim($validado['numero']),
                'fecha_emision' => $validado['fecha_emision'],
                'fecha_vencimiento' => $validado['fecha_vencimiento'],
                'moneda' => $cuenta->moneda,
                'tipo_cambio' => (string) $tipoCambio,
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $importeBase,
                'estado' => 'registrada',
                'historial' => [[
                    'evento' => 'registrada',
                    'fecha' => $fecha->toISOString(),
                    'usuario_id' => $usuario->getKey(),
                ]],
                'usuario_registra_id' => $usuario->getKey(),
                'usuario_ultima_accion_id' => $usuario->getKey(),
                'clave_idempotencia' => $validado['clave_idempotencia'],
                'solicitud_hash' => $hash,
            ])->save();

            return $letra->load(['cuenta', 'cuota']);
        });
    }

    public function transicionar(Empresa $empresa, User $usuario, string $tipo, int $id, string $evento, ?string $motivo = null): LetraFinanciera
    {
        $config = $this->configuracion($tipo);
        abort_unless(in_array($evento, ['aceptada', 'protestada', 'anulada'], true), 422);

        return DB::transaction(function () use ($empresa, $usuario, $id, $evento, $motivo, $config): LetraFinanciera {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            /** @var LetraFinanciera $letra */
            $letra = $config['modelo']::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();
            $permitidos = match ($evento) {
                'aceptada' => ['registrada'],
                'protestada' => ['aceptada'],
                'anulada' => ['registrada', 'aceptada', 'protestada'],
            };
            if (! in_array($letra->estado, $permitidos, true)) {
                throw ValidationException::withMessages(['estado' => 'La letra no admite esta transición desde su estado actual.']);
            }

            if ($evento === 'anulada' && (mb_strlen(trim((string) $motivo)) < 10 || mb_strlen(trim((string) $motivo)) > 500)) {
                throw ValidationException::withMessages(['motivo' => 'Indique un motivo de anulación de entre 10 y 500 caracteres.']);
            }
            if ($evento !== 'anulada' && $motivo !== null && mb_strlen(trim($motivo)) > 500) {
                throw ValidationException::withMessages(['motivo' => 'El motivo no puede superar 500 caracteres.']);
            }

            $saldoCuota = $this->saldoActualCuota($bloqueada, $letra, $config);
            if (! $saldoCuota->isGreaterThan('0')) {
                throw ValidationException::withMessages(['estado' => 'La obligación subyacente ya está totalmente liquidada.']);
            }

            $fecha = now();
            $historial = (array) $letra->historial;
            $historial[] = array_filter([
                'evento' => $evento,
                'fecha' => $fecha->toISOString(),
                'usuario_id' => $usuario->getKey(),
                'motivo' => $motivo === null ? null : trim($motivo),
            ], static fn (mixed $valor): bool => $valor !== null);
            $letra->forceFill([
                'estado' => $evento,
                'aceptada_at' => $evento === 'aceptada' ? $fecha : $letra->aceptada_at,
                'protestada_at' => $evento === 'protestada' ? $fecha : $letra->protestada_at,
                'anulada_at' => $evento === 'anulada' ? $fecha : $letra->anulada_at,
                'motivo_ultimo_evento' => $motivo === null ? null : trim($motivo),
                'historial' => $historial,
                'usuario_ultima_accion_id' => $usuario->getKey(),
            ])->save();

            return $letra->load(['cuenta', 'cuota']);
        });
    }

    public function anexarEstado(LetraFinanciera $letra): LetraFinanciera
    {
        $config = $this->configuracion($letra instanceof LetraPorCobrar ? 'cobrar' : 'pagar');
        $cuenta = $config['modelo_cuenta']::query()
            ->where('empresa_id', $letra->empresa_id)
            ->whereKey($letra->cuenta_id)
            ->with($config['relaciones_saldo'])
            ->firstOrFail();
        $this->saldos->anexarSaldoCuenta($cuenta);
        $cuota = $cuenta->cuotas->firstWhere('id', $letra->cuota_id);
        abort_unless($cuota !== null, 404);
        $saldoCuota = BigDecimal::of((string) $cuota->saldo_pendiente)->toScale(2);
        $saldoLetra = BigDecimal::min(BigDecimal::of((string) $letra->importe), $saldoCuota)->toScale(2);
        $estadoFinanciero = $letra->estado === 'anulada'
            ? 'anulada'
            : (! $saldoCuota->isGreaterThan('0')
                ? 'liquidada'
                : ($saldoLetra->isLessThan((string) $letra->importe) ? 'parcialmente_cubierta' : 'pendiente'));

        $letra->setAttribute('saldo_cuota', (string) $saldoCuota);
        $letra->setAttribute('saldo_letra', (string) $saldoLetra);
        $letra->setAttribute('estado_financiero', $estadoFinanciero);

        return $letra->loadMissing(['cuenta', 'cuota']);
    }

    /** @param array<string, mixed> $config */
    private function saldoActualCuota(Empresa $empresa, LetraFinanciera $letra, array $config): BigDecimal
    {
        $cuenta = $config['modelo_cuenta']::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($letra->cuenta_id)
            ->with($config['relaciones_saldo'])
            ->firstOrFail();
        $this->saldos->anexarSaldoCuenta($cuenta);
        $cuota = $cuenta->cuotas->firstWhere('id', $letra->cuota_id);
        abort_unless($cuota !== null, 404);

        return BigDecimal::of((string) $cuota->saldo_pendiente)->toScale(2);
    }

    /** @return array{modelo: class-string<LetraFinanciera>, modelo_cuenta: class-string<CuentaPorCobrar|CuentaPorPagar>, modelo_cuota: class-string<CuentaPorCobrarCuota|CuentaPorPagarCuota>, columna_cuenta: string, relaciones_saldo: list<string>} */
    private function configuracion(string $tipo): array
    {
        return match ($tipo) {
            'cobrar' => [
                'modelo' => LetraPorCobrar::class,
                'modelo_cuenta' => CuentaPorCobrar::class,
                'modelo_cuota' => CuentaPorCobrarCuota::class,
                'columna_cuenta' => 'cuenta_por_cobrar_id',
                'relaciones_saldo' => [
                    'cuotas.aplicaciones.cobro.reversion',
                    'cuotas.aplicaciones.reversiones',
                    'cuotas.aplicacionesNotasCredito.nota.reversion',
                ],
            ],
            'pagar' => [
                'modelo' => LetraPorPagar::class,
                'modelo_cuenta' => CuentaPorPagar::class,
                'modelo_cuota' => CuentaPorPagarCuota::class,
                'columna_cuenta' => 'cuenta_por_pagar_id',
                'relaciones_saldo' => [
                    'cuotas.aplicaciones.pago.reversion',
                    'cuotas.aplicaciones.reversiones',
                ],
            ],
            default => throw new \InvalidArgumentException('Tipo de letra financiera no válido.'),
        };
    }
}
