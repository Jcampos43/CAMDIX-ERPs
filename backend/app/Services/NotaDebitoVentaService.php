<?php

namespace App\Services;

use App\Models\CuentaPorCobrarCuota;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\NotaDebitoVenta;
use App\Models\ReversionNotaDebitoVenta;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class NotaDebitoVentaService
{
    public function __construct(
        private readonly NumeracionDevolucionService $numeracion,
        private readonly LiquidacionFinancieraService $saldos,
    ) {}

    /** @param array<string, mixed> $datos */
    public function emitir(Empresa $empresa, User $usuario, array $datos): NotaDebitoVenta
    {
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'cuenta_por_cobrar_id' => ['prohibited'],
            'documento_financiero_venta_id' => ['required', 'integer', 'min:1'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
            'importe' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ])->validate();
        $importe = BigDecimal::of($validado['importe'])->toScale(2, RoundingMode::Unnecessary);
        if (! $importe->isGreaterThan('0')) {
            throw ValidationException::withMessages(['importe' => 'El importe debe ser mayor que cero.']);
        }
        $motivo = trim($validado['motivo']);
        if (mb_strlen($motivo) < 5) {
            throw ValidationException::withMessages(['motivo' => 'Indique un motivo con al menos cinco caracteres.']);
        }
        $hash = $this->hash([
            (int) $validado['documento_financiero_venta_id'], $validado['fecha'], $motivo, (string) $importe,
        ]);

        return $this->transaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $validado, $motivo, $importe, $hash): NotaDebitoVenta {
            $existente = NotaDebitoVenta::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $validado['clave_idempotencia'])
                ->with(['cuentaPorCobrar', 'documento', 'cuota', 'reversion'])
                ->first();
            if ($existente !== null) {
                if (! hash_equals((string) $existente->solicitud_hash, $hash)) {
                    throw new ConflictHttpException('La clave de idempotencia ya fue utilizada con otros datos.');
                }
                $existente->wasRecentlyCreated = false;

                return $existente;
            }

            $documento = $bloqueada->documentosFinancierosVenta()
                ->whereKey((int) $validado['documento_financiero_venta_id'])
                ->lockForUpdate()
                ->firstOrFail();
            if ($documento->naturaleza !== 'comercial_no_fiscal' || $documento->confirmado_at === null) {
                throw ValidationException::withMessages(['documento_financiero_venta_id' => 'Solo se admite un documento comercial no fiscal previamente confirmado.']);
            }

            $cuenta = $bloqueada->cuentasPorCobrar()
                ->where('documento_financiero_venta_id', $documento->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            if ($cuenta->moneda !== $documento->moneda || ! BigDecimal::of((string) $cuenta->tipo_cambio)->isEqualTo((string) $documento->tipo_cambio)) {
                throw ValidationException::withMessages(['documento_financiero_venta_id' => 'La moneda o el tipo de cambio de la cuenta no coincide con el documento confirmado.']);
            }

            $reserva = $this->numeracion->reservar($bloqueada, 'nota_debito_venta');
            $tipoCambio = BigDecimal::of((string) $cuenta->tipo_cambio);
            $importeBase = $importe->multipliedBy($tipoCambio)->toScale(2, RoundingMode::HalfUp);
            $nota = new NotaDebitoVenta;
            $nota->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'documento_financiero_venta_id' => $documento->getKey(),
                'cuenta_por_cobrar_id' => $cuenta->getKey(),
                'serie_documento_id' => $reserva['serie_documento_id'],
                'correlativo' => $reserva['correlativo'],
                'usuario_registra_id' => $usuario->getKey(),
                'naturaleza' => 'comercial_no_fiscal',
                'numero' => $reserva['numero'],
                'fecha' => $validado['fecha'],
                'moneda' => $cuenta->moneda,
                'tipo_cambio' => (string) $tipoCambio,
                'motivo' => $motivo,
                'importe_total' => (string) $importe,
                'importe_total_moneda_base' => (string) $importeBase,
                'clave_idempotencia' => $validado['clave_idempotencia'],
                'solicitud_hash' => $hash,
                'confirmado_at' => now(),
            ])->save();

            $cuenta->load('cuotas');
            $numeroCuota = (int) $cuenta->cuotas->max('numero') + 1;
            $cuota = new CuentaPorCobrarCuota;
            $cuota->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'cuenta_por_cobrar_id' => $cuenta->getKey(),
                'nota_debito_venta_id' => $nota->getKey(),
                'numero' => $numeroCuota,
                'fecha_vencimiento' => $validado['fecha'],
                'porcentaje' => '100.0000',
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $importeBase,
            ])->save();

            return $nota->load(['cuentaPorCobrar', 'documento', 'cuota', 'reversion']);
        });
    }

    /** @param array{fecha: string, motivo: string, clave_idempotencia: string} $datos */
    public function revertir(Empresa $empresa, User $usuario, int $notaId, array $datos): ReversionNotaDebitoVenta
    {
        $motivo = trim($datos['motivo']);
        $hash = $this->hash([$notaId, $datos['fecha'], $motivo]);

        return $this->transaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $notaId, $datos, $motivo, $hash): ReversionNotaDebitoVenta {
            $nota = $bloqueada->notasDebitoVenta()->whereKey($notaId)->lockForUpdate()->firstOrFail();
            $existente = $nota->reversion()->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->solicitud_hash, $hash), 409, 'La nota ya fue revertida con otros datos.');

                return $existente;
            }

            $cuota = CuentaPorCobrarCuota::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('nota_debito_venta_id', $nota->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $cuenta = $bloqueada->cuentasPorCobrar()->whereKey($nota->cuenta_por_cobrar_id)->lockForUpdate()->firstOrFail();
            $cuenta->load([
                'cuotas.aplicaciones.cobro.reversion',
                'cuotas.aplicaciones.reversiones',
                'cuotas.aplicacionesNotasCredito.nota.reversion',
                'cuotas.notaDebitoVenta.reversion',
            ]);
            $this->saldos->anexarSaldoCuenta($cuenta);
            $cuotaActual = $cuenta->cuotas->firstWhere('id', $cuota->getKey());
            abort_unless($cuotaActual !== null, 404);
            if (! BigDecimal::of((string) $cuotaActual->saldo_pendiente)->isEqualTo((string) $cuota->importe)) {
                throw ValidationException::withMessages(['nota_debito' => 'No se puede revertir una nota de débito aplicada total o parcialmente a pagos o créditos vigentes. Revierta primero las operaciones relacionadas.']);
            }

            $reversion = new ReversionNotaDebitoVenta;
            $reversion->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'nota_debito_venta_id' => $nota->getKey(),
                'usuario_registra_id' => $usuario->getKey(),
                'fecha' => $datos['fecha'],
                'clave_idempotencia' => $datos['clave_idempotencia'],
                'solicitud_hash' => $hash,
                'revertido_at' => now(),
                'motivo' => $motivo,
            ])->save();

            return $reversion->load(['nota', 'usuarioRegistra']);
        });
    }

    private function transaccion(Empresa $empresa, User $usuario, callable $operacion): mixed
    {
        return DB::transaction(function () use ($empresa, $usuario, $operacion): mixed {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa no admite operaciones financieras.');
            $membresia = EmpresaUsuario::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('user_id', $usuario->getKey())
                ->lockForUpdate()
                ->first();
            abort_unless($membresia?->activo, 403, 'Se requiere una membresía activa en la empresa.');

            return $operacion($bloqueada);
        });
    }

    private function hash(mixed $valor): string
    {
        return hash('sha256', json_encode($valor, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
