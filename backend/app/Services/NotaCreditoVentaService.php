<?php

namespace App\Services;

use App\Models\CobroAplicacion;
use App\Models\CuentaPorCobrar;
use App\Models\CuentaPorCobrarCuota;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\NotaCreditoVenta;
use App\Models\NotaCreditoVentaAplicacion;
use App\Models\NotaCreditoVentaDetalle;
use App\Models\ReversionNotaCreditoVenta;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class NotaCreditoVentaService
{
    public function __construct(private readonly NumeracionDevolucionService $numeracion) {}

    /** @param array{clave_idempotencia: string, fecha: string, motivo?: ?string} $datos */
    public function emitir(Empresa $empresa, User $usuario, int $devolucionId, array $datos): NotaCreditoVenta
    {
        $hash = $this->hash([$devolucionId, $datos['fecha'], $datos['motivo'] ?? null, $datos['clave_idempotencia']]);

        return $this->transaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $devolucionId, $datos, $hash): NotaCreditoVenta {
            $devolucion = $bloqueada->devolucionesVenta()->whereKey($devolucionId)->lockForUpdate()->firstOrFail();
            abort_if($devolucion->reversion()->exists(), 409, 'No se puede emitir crédito por una devolución revertida.');

            $existente = $devolucion->notaCreditoVenta()->with(['detalles', 'aplicaciones', 'reversion'])->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->solicitud_hash, $hash), 409, 'La devolución ya tiene una nota de crédito distinta.');

                return $this->anexarSaldoFavor($existente);
            }

            $devolucion->load('pedido', 'detalles.detalleDespacho.detallePedido');
            $creditoLineas = [];
            $moneda = null;
            $tipoCambioCabecera = null;

            foreach ($devolucion->detalles as $detalleDevolucion) {
                $detallePedido = $detalleDevolucion->detalleDespacho?->detallePedido;
                if ($detallePedido === null) {
                    throw ValidationException::withMessages(['devolucion' => 'No se pudo resolver una línea de venta de la empresa activa.']);
                }

                $cantidadDevuelta = BigDecimal::of((string) $detalleDevolucion->cantidad)
                    ->minus((string) $detalleDevolucion->cantidad_bonificada)
                    ->toScale(6, RoundingMode::Unnecessary);
                $cantidadSnapshot = BigDecimal::of((string) $detalleDevolucion->cantidad_facturada_disponible)->toScale(6, RoundingMode::Unnecessary);
                $cantidadPendiente = $cantidadDevuelta->isLessThan($cantidadSnapshot) ? $cantidadDevuelta : $cantidadSnapshot;
                $documentosDetalle = $bloqueada->documentosFinancierosVenta()
                    ->where('pedido_venta_id', $devolucion->pedido_venta_id)
                    ->whereHas('detalles', fn ($consulta) => $consulta->where('pedido_venta_detalle_id', $detallePedido->getKey()))
                    ->with(['cuentaPorCobrar', 'detalles' => fn ($consulta) => $consulta
                        ->where('pedido_venta_detalle_id', $detallePedido->getKey())
                        ->orderBy('id')])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($documentosDetalle as $documento) {
                    $cuenta = $documento->cuentaPorCobrar;
                    if ($cuenta === null) {
                        continue;
                    }

                    if ($moneda !== null && ($moneda !== $documento->moneda || ! BigDecimal::of($tipoCambioCabecera)->isEqualTo((string) $documento->tipo_cambio))) {
                        throw ValidationException::withMessages(['devolucion' => 'Los documentos relacionados tienen monedas o tipos de cambio distintos; requieren liquidación separada.']);
                    }
                    $moneda ??= $documento->moneda;
                    $tipoCambioCabecera ??= (string) $documento->tipo_cambio;

                    foreach ($documento->detalles as $detalleDocumento) {
                        $previas = NotaCreditoVentaDetalle::query()
                            ->where('empresa_id', $bloqueada->getKey())
                            ->where('documento_financiero_venta_detalle_id', $detalleDocumento->getKey())
                            ->whereHas('nota', fn ($consulta) => $consulta->whereDoesntHave('reversion'))
                            ->get(['cantidad', 'importe_total', 'importe_total_moneda_base']);
                        $cantidadAcreditada = $previas->reduce(
                            fn (BigDecimal $suma, NotaCreditoVentaDetalle $linea): BigDecimal => $suma->plus((string) $linea->cantidad)->toScale(6),
                            BigDecimal::zero()->toScale(6),
                        );
                        $importeAcreditado = $previas->reduce(
                            fn (BigDecimal $suma, NotaCreditoVentaDetalle $linea): BigDecimal => $suma->plus((string) $linea->importe_total)->toScale(2),
                            BigDecimal::zero()->toScale(2),
                        );
                        $importeBaseAcreditado = $previas->reduce(
                            fn (BigDecimal $suma, NotaCreditoVentaDetalle $linea): BigDecimal => $suma->plus((string) $linea->importe_total_moneda_base)->toScale(2),
                            BigDecimal::zero()->toScale(2),
                        );

                        $cantidadDisponible = BigDecimal::of((string) $detalleDocumento->cantidad)
                            ->toScale(6, RoundingMode::Unnecessary)
                            ->minus($cantidadAcreditada)
                            ->toScale(6);
                        if (! $cantidadDisponible->isGreaterThan('0') || ! $cantidadPendiente->isGreaterThan('0')) {
                            continue;
                        }

                        $cantidadCredito = $cantidadPendiente->isLessThan($cantidadDisponible) ? $cantidadPendiente : $cantidadDisponible;
                        $cantidadPendiente = $cantidadPendiente->minus($cantidadCredito)->toScale(6);
                        $cantidadOriginal = BigDecimal::of((string) $detalleDocumento->cantidad)->toScale(6, RoundingMode::Unnecessary);
                        $importeDisponible = BigDecimal::of((string) $detalleDocumento->total)->toScale(2)->minus($importeAcreditado)->toScale(2);
                        $importeBaseDisponible = BigDecimal::of((string) $detalleDocumento->total)
                            ->multipliedBy((string) $documento->tipo_cambio)
                            ->toScale(2, RoundingMode::HalfUp)
                            ->minus($importeBaseAcreditado)
                            ->toScale(2);

                        if ($cantidadCredito->isEqualTo($cantidadDisponible)) {
                            $importeCredito = $importeDisponible;
                            $importeBaseCredito = $importeBaseDisponible;
                        } else {
                            $importeCredito = BigDecimal::of((string) $detalleDocumento->total)
                                ->multipliedBy($cantidadCredito)
                                ->dividedBy($cantidadOriginal, 2, RoundingMode::HalfUp);
                            $importeBaseCredito = $importeCredito
                                ->multipliedBy((string) $documento->tipo_cambio)
                                ->toScale(2, RoundingMode::HalfUp);
                        }
                        if (! $importeCredito->isGreaterThan('0')) {
                            continue;
                        }

                        $creditoLineas[] = [
                            'devolucion_detalle_id' => (int) $detalleDevolucion->getKey(),
                            'documento' => $documento,
                            'detalle_documento' => $detalleDocumento,
                            'cuenta' => $cuenta,
                            'cantidad' => (string) $cantidadCredito,
                            'importe_total' => (string) $importeCredito,
                            'importe_total_moneda_base' => (string) $importeBaseCredito,
                        ];

                        if (! $cantidadPendiente->isGreaterThan('0')) {
                            break;
                        }
                    }
                }
            }

            if ($creditoLineas === []) {
                throw ValidationException::withMessages(['devolucion' => 'La devolución no incluye unidades previamente facturadas con un importe acreditable.']);
            }

            $total = BigDecimal::zero()->toScale(2);
            $totalBase = BigDecimal::zero()->toScale(2);
            foreach ($creditoLineas as $linea) {
                $total = $total->plus($linea['importe_total'])->toScale(2);
                $totalBase = $totalBase->plus($linea['importe_total_moneda_base'])->toScale(2);
            }

            $reserva = $this->numeracion->reservar($bloqueada, 'nota_credito_venta');
            $nota = new NotaCreditoVenta;
            $nota->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'devolucion_venta_id' => $devolucion->getKey(),
                'tercero_id' => $devolucion->pedido->tercero_id,
                'serie_documento_id' => $reserva['serie_documento_id'],
                'correlativo' => $reserva['correlativo'],
                'usuario_registra_id' => $usuario->getKey(),
                'naturaleza' => 'comercial_no_fiscal',
                'numero' => $reserva['numero'],
                'fecha' => $datos['fecha'],
                'moneda' => $moneda,
                'tipo_cambio' => $tipoCambioCabecera,
                'importe_total' => (string) $total,
                'importe_total_moneda_base' => (string) $totalBase,
                'clave_idempotencia' => $datos['clave_idempotencia'],
                'solicitud_hash' => $hash,
                'confirmado_at' => now(),
            ])->save();

            foreach ($creditoLineas as $indice => $linea) {
                $detalle = new NotaCreditoVentaDetalle;
                $detalle->forceFill([
                    'empresa_id' => $bloqueada->getKey(),
                    'nota_credito_venta_id' => $nota->getKey(),
                    'devolucion_venta_id' => $devolucion->getKey(),
                    'devolucion_venta_detalle_id' => $linea['devolucion_detalle_id'],
                    'documento_financiero_venta_id' => $linea['documento']->getKey(),
                    'documento_financiero_venta_detalle_id' => $linea['detalle_documento']->getKey(),
                    'cuenta_por_cobrar_id' => $linea['cuenta']->getKey(),
                    'codigo_producto' => $linea['detalle_documento']->codigo_producto,
                    'nombre_producto' => $linea['detalle_documento']->nombre_producto,
                    'cantidad' => $linea['cantidad'],
                    'importe_total' => $linea['importe_total'],
                    'importe_total_moneda_base' => $linea['importe_total_moneda_base'],
                ])->save();
            }

            $this->aplicarAutomaticamenteAlDocumentoOrigen($bloqueada, $nota, $creditoLineas);

            return $this->cargar($nota);
        });
    }

    /** @param array<string, mixed> $datos */
    public function aplicarSaldoFavor(Empresa $empresa, User $usuario, int $notaId, array $datos): array
    {
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'aplicaciones' => ['required', 'array', 'min:1', 'max:100'],
            'aplicaciones.*' => ['required', 'array:cuenta_id,cuota_id,importe'],
            'aplicaciones.*.cuenta_id' => ['required', 'integer', 'min:1'],
            'aplicaciones.*.cuota_id' => ['required', 'integer', 'min:1'],
            'aplicaciones.*.importe' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
        ])->validate();
        $hash = $this->hash($validado['aplicaciones']);

        return $this->transaccion($empresa, $usuario, function (Empresa $bloqueada) use ($notaId, $validado): array {
            $nota = $bloqueada->notasCreditoVenta()->whereKey($notaId)->lockForUpdate()->firstOrFail();
            abort_if($nota->reversion()->exists(), 409, 'No se puede aplicar el saldo de una nota de crédito revertida.');

            $lineas = $validado['aplicaciones'];
            $idsCuotas = array_map(fn (array $linea): int => (int) $linea['cuota_id'], $lineas);
            abort_if(count(array_unique($idsCuotas)) !== count($idsCuotas), 422, 'No repita el mismo vencimiento.');
            $claves = array_map(fn (int $indice): string => $validado['clave_idempotencia'].':'.$indice, array_keys($lineas));
            $existentes = NotaCreditoVentaAplicacion::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->whereIn('clave_idempotencia', $claves)
                ->get();
            if ($existentes->isNotEmpty()) {
                abort_unless($existentes->count() === count($lineas), 409, 'La aplicación idempotente está incompleta.');
                foreach ($lineas as $indice => $linea) {
                    $existente = $existentes->firstWhere('clave_idempotencia', $claves[$indice]);
                    abort_unless($existente !== null && hash_equals((string) $existente->solicitud_hash, $this->hash($linea)), 409, 'La clave de idempotencia ya fue utilizada con otros datos.');
                }

                return $existentes->all();
            }

            $disponible = $this->saldoDisponible($nota);
            $cuentas = $bloqueada->cuentasPorCobrar()->whereIn('id', array_unique(array_column($lineas, 'cuenta_id')))->lockForUpdate()->get()->keyBy('id');
            $cuotas = CuentaPorCobrarCuota::query()->where('empresa_id', $bloqueada->getKey())->whereIn('id', $idsCuotas)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($cuentas->count() !== count(array_unique(array_column($lineas, 'cuenta_id'))) || $cuotas->count() !== count($idsCuotas)) {
                abort(404, 'Una cuenta o cuota no está disponible en la empresa activa.');
            }

            $creadas = [];
            foreach ($lineas as $indice => $linea) {
                $cuenta = $cuentas->get((int) $linea['cuenta_id']);
                $cuota = $cuotas->get((int) $linea['cuota_id']);
                abort_unless(
                    (int) $cuota->cuenta_por_cobrar_id === (int) $cuenta->getKey()
                    && (int) $cuenta->tercero_id === (int) $nota->tercero_id
                    && $cuenta->moneda === $nota->moneda,
                    422,
                    'El vencimiento debe pertenecer a una cuenta del mismo cliente y moneda de la nota.'
                );

                $importe = BigDecimal::of($linea['importe'])->toScale(2, RoundingMode::Unnecessary);
                abort_unless($importe->isGreaterThan('0'), 422, 'El importe aplicado debe ser mayor que cero.');
                abort_if($importe->isGreaterThan($disponible), 422, 'La aplicación excede el saldo a favor disponible.');
                $pendiente = $this->saldoPendienteCuota($bloqueada, $cuota);
                abort_if($importe->isGreaterThan($pendiente), 422, 'La aplicación excede el saldo pendiente del vencimiento.');

                $importeBaseCuenta = $importe->multipliedBy((string) $cuenta->tipo_cambio)->toScale(2, RoundingMode::HalfUp);
                $importeBaseCredito = $importe->multipliedBy((string) $nota->tipo_cambio)->toScale(2, RoundingMode::HalfUp);
                $aplicacion = new NotaCreditoVentaAplicacion;
                $aplicacion->forceFill([
                    'empresa_id' => $bloqueada->getKey(),
                    'nota_credito_venta_id' => $nota->getKey(),
                    'cuenta_por_cobrar_id' => $cuenta->getKey(),
                    'cuenta_por_cobrar_cuota_id' => $cuota->getKey(),
                    'importe_cuenta' => (string) $importe,
                    'importe_moneda_base' => (string) $importeBaseCuenta,
                    'diferencia_cambio' => (string) $importeBaseCredito->minus($importeBaseCuenta)->toScale(2),
                    'clave_idempotencia' => $claves[$indice],
                    'solicitud_hash' => $this->hash($linea),
                ])->save();
                $creadas[] = $aplicacion;
                $disponible = $disponible->minus($importe)->toScale(2);
            }

            return $creadas;
        });
    }

    /** @param array{clave_idempotencia: string, fecha: string, motivo: string} $datos */
    public function revertir(Empresa $empresa, User $usuario, int $notaId, array $datos): ReversionNotaCreditoVenta
    {
        $hash = $this->hash([$notaId, $datos['fecha'], trim($datos['motivo'])]);

        return $this->transaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $notaId, $datos, $hash): ReversionNotaCreditoVenta {
            $nota = $bloqueada->notasCreditoVenta()->whereKey($notaId)->lockForUpdate()->firstOrFail();
            $existente = $nota->reversion()->first();
            if ($existente !== null) {
                abort_unless(hash_equals((string) $existente->solicitud_hash, $hash), 409, 'La nota ya fue revertida con otros datos.');

                return $existente;
            }

            $reversion = new ReversionNotaCreditoVenta;
            $reversion->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'nota_credito_venta_id' => $nota->getKey(),
                'usuario_registra_id' => $usuario->getKey(),
                'fecha' => $datos['fecha'],
                'clave_idempotencia' => $datos['clave_idempotencia'],
                'solicitud_hash' => $hash,
                'revertido_at' => now(),
                'motivo' => trim($datos['motivo']),
            ])->save();

            return $reversion->load('usuarioRegistra');
        });
    }

    public function saldoDisponible(NotaCreditoVenta $nota): BigDecimal
    {
        if ($nota->reversion()->exists()) {
            return BigDecimal::zero()->toScale(2);
        }

        $aplicado = $nota->aplicaciones()->sum('importe_cuenta');

        return BigDecimal::of((string) $nota->importe_total)->minus((string) $aplicado)->toScale(2);
    }

    private function aplicarAutomaticamenteAlDocumentoOrigen(Empresa $empresa, NotaCreditoVenta $nota, array $lineas): void
    {
        $porCuenta = [];
        foreach ($lineas as $linea) {
            $cuentaId = (int) $linea['cuenta']->getKey();
            $porCuenta[$cuentaId] = ($porCuenta[$cuentaId] ?? BigDecimal::zero()->toScale(2))
                ->plus($linea['importe_total'])->toScale(2);
        }

        foreach ($porCuenta as $cuentaId => $credito) {
            /** @var CuentaPorCobrar $cuenta */
            $cuenta = $empresa->cuentasPorCobrar()->whereKey($cuentaId)->firstOrFail();
            $cuotas = $cuenta->cuotas()->orderBy('fecha_vencimiento')->orderBy('id')->lockForUpdate()->get();
            foreach ($cuotas as $cuota) {
                $pendiente = $this->saldoPendienteCuota($empresa, $cuota);
                if (! $pendiente->isGreaterThan('0') || ! $credito->isGreaterThan('0')) {
                    continue;
                }
                $importe = $credito->isLessThan($pendiente) ? $credito : $pendiente;
                $importeBaseCuenta = $importe->multipliedBy((string) $cuenta->tipo_cambio)->toScale(2, RoundingMode::HalfUp);
                $importeBaseCredito = $importe->multipliedBy((string) $nota->tipo_cambio)->toScale(2, RoundingMode::HalfUp);
                $aplicacion = new NotaCreditoVentaAplicacion;
                $aplicacion->forceFill([
                    'empresa_id' => $empresa->getKey(),
                    'nota_credito_venta_id' => $nota->getKey(),
                    'cuenta_por_cobrar_id' => $cuenta->getKey(),
                    'cuenta_por_cobrar_cuota_id' => $cuota->getKey(),
                    'importe_cuenta' => (string) $importe,
                    'importe_moneda_base' => (string) $importeBaseCuenta,
                    'diferencia_cambio' => (string) $importeBaseCredito->minus($importeBaseCuenta)->toScale(2),
                    'clave_idempotencia' => 'nota_credito_venta:'.$nota->getKey().':origen:'.$cuota->getKey(),
                    'solicitud_hash' => $this->hash([$nota->getKey(), $cuenta->getKey(), $cuota->getKey(), (string) $importe]),
                ])->save();
                $credito = $credito->minus($importe)->toScale(2);
            }
        }
    }

    private function saldoPendienteCuota(Empresa $empresa, CuentaPorCobrarCuota $cuota): BigDecimal
    {
        if ($cuota->notaDebitoVenta()->whereHas('reversion')->exists()) {
            return BigDecimal::zero()->toScale(2);
        }

        $cobrado = CobroAplicacion::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('cuenta_por_cobrar_cuota_id', $cuota->getKey())
            ->whereHas('cobro', fn ($consulta) => $consulta->whereDoesntHave('reversion'))
            ->with('reversiones')
            ->get(['id', 'importe_cuenta'])
            ->reduce(function (BigDecimal $total, CobroAplicacion $aplicacion): BigDecimal {
                $revertido = $aplicacion->reversiones->reduce(
                    fn (BigDecimal $suma, Model $reversion): BigDecimal => $suma->plus((string) $reversion->importe_cuenta)->toScale(2),
                    BigDecimal::zero()->toScale(2),
                );
                $neto = BigDecimal::of((string) $aplicacion->importe_cuenta)->minus($revertido)->toScale(2);

                return $total->plus($neto->isNegative() ? BigDecimal::zero()->toScale(2) : $neto)->toScale(2);
            }, BigDecimal::zero()->toScale(2));
        $creditos = NotaCreditoVentaAplicacion::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('cuenta_por_cobrar_cuota_id', $cuota->getKey())
            ->whereHas('nota', fn ($consulta) => $consulta->whereDoesntHave('reversion'))
            ->sum('importe_cuenta');

        return BigDecimal::of((string) $cuota->importe)->minus($cobrado)->minus((string) $creditos)->toScale(2);
    }

    public function anexarSaldoFavor(NotaCreditoVenta $nota): NotaCreditoVenta
    {
        $nota->load(['cliente', 'serie', 'usuarioRegistra', 'detalles', 'aplicaciones.cuenta', 'aplicaciones.cuota', 'reversion']);
        $aplicado = $nota->reversion === null
            ? $nota->aplicaciones->reduce(fn (BigDecimal $suma, NotaCreditoVentaAplicacion $aplicacion): BigDecimal => $suma->plus((string) $aplicacion->importe_cuenta)->toScale(2), BigDecimal::zero()->toScale(2))
            : BigDecimal::zero()->toScale(2);
        $nota->setAttribute('importe_aplicado', (string) $aplicado);
        $nota->setAttribute('saldo_favor_disponible', (string) ($nota->reversion === null
            ? BigDecimal::of((string) $nota->importe_total)->minus($aplicado)->toScale(2)
            : BigDecimal::zero()->toScale(2)));

        return $nota;
    }

    private function cargar(NotaCreditoVenta $nota): NotaCreditoVenta
    {
        $wasRecentlyCreated = $nota->wasRecentlyCreated;
        $notaActual = $this->anexarSaldoFavor($nota->fresh());
        $notaActual->wasRecentlyCreated = $wasRecentlyCreated;

        return $notaActual;
    }

    /** @template T @param callable(Empresa): T $operacion @return T */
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
