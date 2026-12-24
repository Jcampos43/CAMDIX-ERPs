<?php

namespace App\Services;

use App\Models\Cobro;
use App\Models\CobroAplicacion;
use App\Models\CuentaBancaria;
use App\Models\CuentaPorCobrar;
use App\Models\CuentaPorCobrarCuota;
use App\Models\CuentaPorPagar;
use App\Models\CuentaPorPagarCuota;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\MedioPago;
use App\Models\MovimientoTesoreria;
use App\Models\NotaCreditoVentaAplicacion;
use App\Models\Pago;
use App\Models\PagoAplicacion;
use App\Models\ReembolsoFinanciero;
use App\Models\ReversionCobro;
use App\Models\ReversionPago;
use App\Models\SesionCaja;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LiquidacionFinancieraService
{
    public function anexarSaldoCuenta(CuentaPorCobrar|CuentaPorPagar $cuenta): CuentaPorCobrar|CuentaPorPagar
    {
        $esCobrar = $cuenta instanceof CuentaPorCobrar;
        $relacionOperacion = $esCobrar ? 'cobro' : 'pago';
        $cuenta->loadMissing([
            'cuotas.aplicaciones.'.$relacionOperacion.'.reversion',
            'cuotas.aplicaciones.reversiones',
        ]);
        if ($esCobrar) {
            $cuenta->loadMissing([
                'cuotas.aplicacionesNotasCredito.nota.reversion',
                'cuotas.notaDebitoVenta.reversion',
            ]);
        }
        $totalPendiente = BigDecimal::zero()->toScale(2);
        $totalAplicado = BigDecimal::zero()->toScale(2);
        $totalDebitos = BigDecimal::zero()->toScale(2);

        foreach ($cuenta->cuotas as $cuota) {
            $debitoRevertido = $esCobrar && $cuota->notaDebitoVenta?->reversion !== null;
            if ($cuota->notaDebitoVenta !== null && ! $debitoRevertido) {
                $totalDebitos = $totalDebitos->plus((string) $cuota->notaDebitoVenta->importe_total)->toScale(2);
            }
            $cobrado = $cuota->aplicaciones
                ->filter(fn (Model $aplicacion): bool => $aplicacion->{$relacionOperacion}?->reversion === null)
                ->reduce(function (BigDecimal $suma, Model $aplicacion): BigDecimal {
                    $revertido = $aplicacion->reversiones->reduce(
                        fn (BigDecimal $total, Model $reversion): BigDecimal => $total->plus((string) $reversion->importe_cuenta)->toScale(2),
                        BigDecimal::zero()->toScale(2),
                    );
                    $neto = BigDecimal::of((string) $aplicacion->importe_cuenta)->minus($revertido)->toScale(2);

                    return $suma->plus($neto->isNegative() ? BigDecimal::zero()->toScale(2) : $neto)->toScale(2);
                }, BigDecimal::zero()->toScale(2));
            $credito = $esCobrar
                ? $cuota->aplicacionesNotasCredito
                    ->filter(fn (NotaCreditoVentaAplicacion $aplicacion): bool => $aplicacion->nota?->reversion === null)
                    ->reduce(fn (BigDecimal $suma, NotaCreditoVentaAplicacion $aplicacion): BigDecimal => $suma->plus((string) $aplicacion->importe_cuenta)->toScale(2), BigDecimal::zero()->toScale(2))
                : BigDecimal::zero()->toScale(2);
            if ($debitoRevertido) {
                $cobrado = BigDecimal::zero()->toScale(2);
                $credito = BigDecimal::zero()->toScale(2);
            }
            $aplicado = $cobrado->plus($credito)->toScale(2);
            $saldo = $debitoRevertido
                ? BigDecimal::zero()->toScale(2)
                : BigDecimal::of((string) $cuota->importe)->minus($aplicado)->toScale(2);
            $cuota->setAttribute('importe_cobrado', (string) $cobrado);
            $cuota->setAttribute('importe_ajustado_por_creditos', (string) $credito);
            $cuota->setAttribute('importe_aplicado', (string) $aplicado);
            $cuota->setAttribute('saldo_pendiente', (string) $saldo);
            $cuota->setAttribute('estado_saldo', $debitoRevertido
                ? 'anulada'
                : (! $saldo->isGreaterThan('0')
                ? 'pagada'
                : ($cuota->fecha_vencimiento->format('Y-m-d') < now()->toDateString() ? 'vencida' : 'pendiente')));
            $totalAplicado = $totalAplicado->plus($aplicado)->toScale(2);
            $totalPendiente = $totalPendiente->plus($saldo)->toScale(2);
        }

        $cuenta->setAttribute('importe_aplicado', (string) $totalAplicado);
        $cuenta->setAttribute('saldo_pendiente', (string) $totalPendiente);
        $cuenta->setAttribute('importe_debitos', (string) $totalDebitos);
        $cuenta->setAttribute('importe_total_ajustado', (string) BigDecimal::of((string) ($esCobrar ? $cuenta->importe_total : $cuenta->total))->plus($totalDebitos)->toScale(2));

        return $cuenta;
    }

    /** @param array<string, mixed> $datos */
    public function registrarCobro(Empresa $empresa, User $usuario, array $datos): Cobro
    {
        return $this->registrarOperacion($empresa, $usuario, $datos, 'cobro');
    }

    /** @param array<string, mixed> $datos */
    public function registrarPago(Empresa $empresa, User $usuario, array $datos): Pago
    {
        return $this->registrarOperacion($empresa, $usuario, $datos, 'pago');
    }

    /** @param array<string, mixed> $datos
     * @return list<CobroAplicacion>
     */
    public function aplicarCobro(Empresa $empresa, User $usuario, int $cobroId, array $datos): array
    {
        return $this->aplicarSaldo($empresa, $usuario, $cobroId, $datos, 'cobro');
    }

    /** @param array<string, mixed> $datos
     * @return list<PagoAplicacion>
     */
    public function aplicarPago(Empresa $empresa, User $usuario, int $pagoId, array $datos): array
    {
        return $this->aplicarSaldo($empresa, $usuario, $pagoId, $datos, 'pago');
    }

    /** @param array<string, mixed> $datos */
    public function revertirCobro(Empresa $empresa, User $usuario, int $cobroId, array $datos): ReversionCobro
    {
        return $this->revertirOperacion($empresa, $usuario, $cobroId, $datos, 'cobro');
    }

    /** @param array<string, mixed> $datos */
    public function revertirPago(Empresa $empresa, User $usuario, int $pagoId, array $datos): ReversionPago
    {
        return $this->revertirOperacion($empresa, $usuario, $pagoId, $datos, 'pago');
    }

    public function saldoDisponible(Cobro|Pago $operacion): string
    {
        if ($operacion->reversion()->exists()) {
            return '0.00';
        }

        $totalAplicado = $operacion->aplicaciones()
            ->whereHas($operacion instanceof Cobro ? 'cobro' : 'pago', fn ($consulta) => $consulta->whereDoesntHave('reversion'))
            ->with('reversiones')
            ->get(['id', 'importe_operacion'])
            ->reduce(function (BigDecimal $total, Model $aplicacion): BigDecimal {
                $revertido = $aplicacion->reversiones->reduce(
                    fn (BigDecimal $suma, Model $reversion): BigDecimal => $suma->plus((string) $reversion->importe_operacion)->toScale(2),
                    BigDecimal::zero()->toScale(2),
                );
                $neto = BigDecimal::of((string) $aplicacion->importe_operacion)->minus($revertido)->toScale(2);

                return $total->plus($neto->isNegative() ? BigDecimal::zero()->toScale(2) : $neto)->toScale(2);
            }, BigDecimal::zero()->toScale(2));

        $tipo = $operacion instanceof Cobro ? 'cobro' : 'pago';
        $reembolsado = ReembolsoFinanciero::query()
            ->where('empresa_id', $operacion->empresa_id)
            ->where('operacion_tipo', $tipo)
            ->where($tipo.'_id', $operacion->getKey())
            ->sum('importe');
        $disponible = BigDecimal::of((string) $operacion->importe_total)
            ->minus($totalAplicado)
            ->minus((string) $reembolsado)
            ->toScale(2);

        return (string) ($disponible->isNegative() ? BigDecimal::zero()->toScale(2) : $disponible);
    }

    /** @param array<string, mixed> $datos */
    private function registrarOperacion(Empresa $empresa, User $usuario, array $datos, string $tipo): Cobro|Pago
    {
        $datos = $this->validarDatosOperacion($datos, $tipo);
        $hash = $this->hash($datos);

        return $this->enTransaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $datos, $tipo, $hash): Cobro|Pago {
            $config = $this->configuracion($tipo);
            $existente = $config['modelo']::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $datos['clave_idempotencia'])
                ->first();

            if ($existente !== null) {
                if (! hash_equals((string) $existente->solicitud_hash, $hash)) {
                    throw ValidationException::withMessages(['clave_idempotencia' => 'La clave ya se utilizó con datos diferentes.']);
                }

                return $this->cargarOperacion($existente, $tipo);
            }

            $tercero = $bloqueada->terceros()->withTrashed()->whereKey($datos[$config['tercero']])->firstOrFail();
            abort_unless((bool) $tercero->{$config['esTercero']}, 404, 'El cliente o proveedor no está disponible en la empresa activa.');
            $origen = $this->validarOrigen($bloqueada, $datos);
            $medio = MedioPago::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->whereKey($datos['medio_pago_id'])
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($medio->activo, 409, 'El medio de pago está inactivo.');

            if ($datos['moneda'] !== $origen['moneda']) {
                throw ValidationException::withMessages(['moneda' => 'La moneda del movimiento debe coincidir con la caja o cuenta bancaria de origen.']);
            }
            $tasa = BigDecimal::of($datos['tipo_cambio'])->toScale(10, RoundingMode::Unnecessary);
            $this->validarTasa($bloqueada, $datos['moneda'], $tasa, 'tipo_cambio');
            $importeTotal = BigDecimal::of($datos['importe_total'])->toScale(2, RoundingMode::Unnecessary);
            if (! $importeTotal->isGreaterThan('0')) {
                throw ValidationException::withMessages(['importe_total' => 'El importe debe ser mayor que cero.']);
            }
            if ($tipo === 'pago') {
                $saldoOrigen = $origen['sesion_caja_id'] !== null
                    ? $this->saldoEnMonedaDeCaja((int) $origen['sesion_caja_id'])
                    : $this->saldoEnMonedaDeBanco((int) $bloqueada->getKey(), (int) $origen['cuenta_bancaria_id']);
                if ($importeTotal->isGreaterThan($saldoOrigen)) {
                    throw ValidationException::withMessages(['importe_total' => 'El egreso excede el saldo disponible en la caja o cuenta bancaria.']);
                }
            }

            $importeBase = $importeTotal->multipliedBy($tasa)->toScale(2, RoundingMode::HalfUp);
            $operacion = new $config['modelo'];
            $operacion->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                $config['tercero'] => $tercero->getKey(),
                'caja_id' => $origen['caja_id'],
                'sesion_caja_id' => $origen['sesion_caja_id'],
                'cuenta_bancaria_id' => $origen['cuenta_bancaria_id'],
                'medio_pago_id' => $medio->getKey(),
                'usuario_registra_id' => $usuario->getKey(),
                'fecha' => $datos['fecha'],
                'moneda' => $datos['moneda'],
                'tipo_cambio' => (string) $tasa,
                'importe_total' => (string) $importeTotal,
                'importe_total_moneda_base' => (string) $importeBase,
                'clave_idempotencia' => $datos['clave_idempotencia'],
                'solicitud_hash' => $hash,
            ])->save();

            $this->crearAplicaciones(
                $bloqueada,
                $usuario,
                $operacion,
                $datos['aplicaciones'] ?? [],
                $tipo,
                $datos['clave_idempotencia'],
                $importeTotal,
                $tercero->getKey()
            );
            $this->crearMovimiento($bloqueada, $usuario, $operacion, $origen, $datos['fecha'], (string) $tasa, (string) $importeTotal, (string) $importeBase, $tipo, $datos['descripcion'] ?? null);

            return $this->cargarOperacion($operacion, $tipo);
        });
    }

    /** @param array<string, mixed> $datos
     * @return list<CobroAplicacion|PagoAplicacion>
     */
    private function aplicarSaldo(Empresa $empresa, User $usuario, int $operacionId, array $datos, string $tipo): array
    {
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'aplicaciones' => ['required', 'array', 'min:1', 'max:100'],
            'aplicaciones.*.cuenta_id' => ['required', 'integer', 'min:1'],
            'aplicaciones.*.cuota_id' => ['required', 'integer', 'min:1'],
            'aplicaciones.*.importe_operacion' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'aplicaciones.*.importe_cuenta' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
        ])->validate();
        $hashes = array_map(fn (array $linea): string => $this->hash($linea), $validado['aplicaciones']);

        return $this->enTransaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $operacionId, $validado, $hashes, $tipo): array {
            $config = $this->configuracion($tipo);
            $operacion = $config['modelo']::query()->where('empresa_id', $bloqueada->getKey())->whereKey($operacionId)->lockForUpdate()->firstOrFail();
            abort_if($operacion->reversion()->exists(), 409, 'No se aplican saldos de un movimiento revertido.');

            $this->validarMembresiaActiva($bloqueada, $usuario);
            $terceroId = (int) $operacion->{$config['tercero']};
            $disponible = BigDecimal::of($this->saldoDisponible($operacion))->toScale(2);
            $lineas = $this->crearAplicaciones(
                $bloqueada,
                $usuario,
                $operacion,
                $validado['aplicaciones'],
                $tipo,
                $validado['clave_idempotencia'],
                $disponible,
                $terceroId,
                $hashes
            );

            return $lineas;
        });
    }

    /** @param array<string, mixed> $datos */
    private function revertirOperacion(Empresa $empresa, User $usuario, int $operacionId, array $datos, string $tipo): ReversionCobro|ReversionPago
    {
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'origen_tipo' => ['required', Rule::in(['caja', 'banco'])],
            'caja_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'caja'), 'nullable', 'integer', 'min:1'],
            'sesion_caja_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'caja'), 'nullable', 'integer', 'min:1'],
            'cuenta_bancaria_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'banco'), 'nullable', 'integer', 'min:1'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'tipo_cambio' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$/'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ])->validate();
        $hash = $this->hash($validado);

        return $this->enTransaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $operacionId, $validado, $hash, $tipo): ReversionCobro|ReversionPago {
            $config = $this->configuracion($tipo);
            $operacion = $config['modelo']::query()->where('empresa_id', $bloqueada->getKey())->whereKey($operacionId)->lockForUpdate()->firstOrFail();
            $reversionPorClave = $config['reversionModelo']::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $validado['clave_idempotencia'])
                ->lockForUpdate()
                ->first();
            if ($reversionPorClave !== null) {
                if ((int) $reversionPorClave->{$config['operacionId']} === (int) $operacion->getKey()
                    && hash_equals((string) $reversionPorClave->solicitud_hash, $hash)) {
                    return $reversionPorClave->load('movimiento');
                }

                abort(409, 'La clave de idempotencia ya fue utilizada para otra reversión.');
            }

            $reversionExistente = $operacion->reversion()->lockForUpdate()->first();
            if ($reversionExistente !== null) {
                if (hash_equals((string) $reversionExistente->solicitud_hash, $hash)) {
                    return $reversionExistente->load('movimiento');
                }
                abort(409, 'El movimiento ya fue revertido con otra solicitud.');
            }

            abort_if(ReembolsoFinanciero::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('operacion_tipo', $tipo)
                ->where($tipo.'_id', $operacion->getKey())
                ->exists(), 409, 'Una operación reembolsada no puede revertirse además como si no tuviera reembolsos.');

            $origen = $this->validarOrigenReversion($bloqueada, $validado, $operacion);
            $tasa = BigDecimal::of($validado['tipo_cambio'])->toScale(10, RoundingMode::Unnecessary);
            $this->validarTasa($bloqueada, $operacion->moneda, $tasa, 'tipo_cambio');
            $importe = BigDecimal::of((string) $operacion->importe_total)->toScale(2);
            if ($tipo === 'cobro') {
                $saldoOrigen = $origen['sesion_caja_id'] !== null
                    ? $this->saldoEnMonedaDeCaja((int) $origen['sesion_caja_id'])
                    : $this->saldoEnMonedaDeBanco((int) $bloqueada->getKey(), (int) $origen['cuenta_bancaria_id']);

                if ($importe->isGreaterThan($saldoOrigen)) {
                    throw ValidationException::withMessages(['origen_tipo' => 'El origen no tiene saldo suficiente para revertir el cobro.']);
                }
            }
            $importeBase = $importe->multipliedBy($tasa)->toScale(2, RoundingMode::HalfUp);
            $configReversion = $config['reversionModelo'];
            $reversion = new $configReversion;
            $reversion->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                $config['operacionId'] => $operacion->getKey(),
                'caja_id' => $origen['caja_id'],
                'sesion_caja_id' => $origen['sesion_caja_id'],
                'cuenta_bancaria_id' => $origen['cuenta_bancaria_id'],
                'usuario_registra_id' => $usuario->getKey(),
                'fecha' => $validado['fecha'],
                'tipo_cambio' => (string) $tasa,
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $importeBase,
                'diferencia_cambio' => (string) BigDecimal::of((string) $operacion->importe_total_moneda_base)->minus($importeBase)->toScale(2),
                'clave_idempotencia' => $validado['clave_idempotencia'],
                'solicitud_hash' => $hash,
                'revertido_at' => now(),
                'motivo' => trim($validado['motivo']),
            ])->save();

            $sentido = $tipo === 'cobro' ? 'egreso' : 'ingreso';
            $movimiento = new MovimientoTesoreria;
            $movimiento->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'caja_id' => $origen['caja_id'],
                'sesion_caja_id' => $origen['sesion_caja_id'],
                'cuenta_bancaria_id' => $origen['cuenta_bancaria_id'],
                'reversion_cobro_id' => $tipo === 'cobro' ? $reversion->getKey() : null,
                'reversion_pago_id' => $tipo === 'pago' ? $reversion->getKey() : null,
                'usuario_registra_id' => $usuario->getKey(),
                'tipo' => 'reversion_'.$tipo,
                'sentido' => $sentido,
                'fecha' => Carbon::parse($validado['fecha']),
                'moneda' => $operacion->moneda,
                'tipo_cambio' => (string) $tasa,
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $importeBase,
                'descripcion' => 'Reversión de '.$tipo.' '.$operacion->getKey().': '.trim($validado['motivo']),
                'clave_idempotencia' => 'reversion_'.$tipo.':'.$reversion->getKey(),
            ])->save();

            return $reversion->load('movimiento');
        });
    }

    /** @param list<array<string, mixed>> $lineas
     * @param  list<string>|null  $hashes
     * @return list<CobroAplicacion|PagoAplicacion>
     */
    private function crearAplicaciones(
        Empresa $empresa,
        User $usuario,
        Cobro|Pago $operacion,
        array $lineas,
        string $tipo,
        string $claveGrupo,
        BigDecimal $disponible,
        int $terceroId,
        ?array $hashes = null
    ): array {
        if ($lineas === []) {
            return [];
        }

        $config = $this->configuracion($tipo);
        $indicesCuota = [];
        $idsCuentas = [];
        $idsCuotas = [];
        $sumaOperacion = BigDecimal::zero()->toScale(2);
        foreach ($lineas as $indice => $linea) {
            $cuotaId = (int) $linea['cuota_id'];
            if (isset($indicesCuota[$cuotaId])) {
                throw ValidationException::withMessages(["aplicaciones.{$indice}.cuota_id" => 'No repita el mismo vencimiento en una operación.']);
            }
            $indicesCuota[$cuotaId] = true;
            $idsCuentas[] = (int) $linea['cuenta_id'];
            $idsCuotas[] = $cuotaId;
            $importe = BigDecimal::of($linea['importe_operacion'])->toScale(2, RoundingMode::Unnecessary);
            if (! $importe->isGreaterThan('0')) {
                throw ValidationException::withMessages(["aplicaciones.{$indice}.importe_operacion" => 'El importe aplicado debe ser mayor que cero.']);
            }
            $sumaOperacion = $sumaOperacion->plus($importe)->toScale(2);
        }

        $applicationModel = $config['aplicacionModelo'];
        $operationRelation = $tipo;
        $keys = array_map(fn (int $indice): string => $claveGrupo.':'.$indice, array_keys($lineas));
        $existentes = $applicationModel::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereIn('clave_idempotencia', $keys)
            ->orderBy('id')
            ->get();
        if ($existentes->isNotEmpty()) {
            if ($existentes->count() !== count($lineas)) {
                abort(409, 'La aplicación idempotente está incompleta; requiere revisión de integridad.');
            }
            foreach ($existentes as $existente) {
                if ((int) $existente->{$config['aplicacionOperacionId']} !== (int) $operacion->getKey()) {
                    abort(409, 'La clave de aplicación ya fue utilizada para otro cobro o pago.');
                }
            }
            foreach ($lineas as $indice => $linea) {
                $clave = $claveGrupo.':'.$indice;
                $existente = $existentes->firstWhere('clave_idempotencia', $clave);
                $hashEsperado = $hashes[$indice] ?? $this->hash($linea);
                if ($existente === null || ! hash_equals((string) $existente->solicitud_hash, $hashEsperado)) {
                    throw ValidationException::withMessages(['clave_idempotencia' => 'La clave de aplicación ya se utilizó con datos diferentes.']);
                }
            }

            return $existentes->all();
        }

        if ($sumaOperacion->isGreaterThan($disponible)) {
            throw ValidationException::withMessages(['aplicaciones' => 'Las aplicaciones superan el saldo disponible del cobro o pago.']);
        }

        $cuentas = $config['cuentaModelo']::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereIn('id', array_values(array_unique($idsCuentas)))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy(fn (Model $cuenta): int => (int) $cuenta->getKey());
        if ($cuentas->count() !== count(array_unique($idsCuentas))) {
            throw ValidationException::withMessages(['aplicaciones' => 'Una cuenta no pertenece a la empresa activa.']);
        }

        $cuotas = $config['cuotaModelo']::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereIn('id', array_values(array_unique($idsCuotas)))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy(fn (Model $cuota): int => (int) $cuota->getKey());
        if ($cuotas->count() !== count(array_unique($idsCuotas))) {
            throw ValidationException::withMessages(['aplicaciones' => 'Un vencimiento no pertenece a la empresa activa.']);
        }

        $tipoCambioOperacion = BigDecimal::of((string) $operacion->tipo_cambio)->toScale(10, RoundingMode::Unnecessary);
        $importeTotalAplicado = BigDecimal::zero()->toScale(2);
        $creadas = [];
        foreach ($lineas as $indice => $linea) {
            $cuentaId = (int) $linea['cuenta_id'];
            $cuotaId = (int) $linea['cuota_id'];
            $cuenta = $cuentas->get($cuentaId);
            $cuota = $cuotas->get($cuotaId);
            if ((int) $cuota->{$config['cuotaCuentaId']} !== $cuentaId
                || (int) $cuenta->{$config['cuentaTercero']} !== $terceroId) {
                throw ValidationException::withMessages(["aplicaciones.{$indice}" => 'El vencimiento no corresponde a una cuenta del cliente o proveedor de esta operación.']);
            }

            $importeOperacion = BigDecimal::of($linea['importe_operacion'])->toScale(2, RoundingMode::Unnecessary);
            $importeCuenta = BigDecimal::of($linea['importe_cuenta'])->toScale(2, RoundingMode::Unnecessary);
            if (! $importeCuenta->isGreaterThan('0')) {
                throw ValidationException::withMessages(["aplicaciones.{$indice}.importe_cuenta" => 'El importe aplicado a la cuenta debe ser mayor que cero.']);
            }
            $tipoCambioCuenta = BigDecimal::of((string) $cuenta->tipo_cambio)->toScale(10, RoundingMode::Unnecessary);
            $importeBaseCuenta = $importeCuenta->multipliedBy($tipoCambioCuenta)->toScale(2, RoundingMode::HalfUp);
            $importeBaseAplicado = $importeOperacion->multipliedBy($tipoCambioOperacion)->toScale(2, RoundingMode::HalfUp);

            $aplicadoPreviamente = $applicationModel::query()
                ->where('empresa_id', $empresa->getKey())
                ->where($config['aplicacionCuotaId'], $cuotaId)
                ->whereHas($operationRelation, fn ($consulta) => $consulta->whereDoesntHave('reversion'))
                ->with('reversiones')
                ->get(['id', 'importe_cuenta'])
                ->reduce(function (BigDecimal $suma, Model $aplicacion): BigDecimal {
                    $revertido = $aplicacion->reversiones->reduce(
                        fn (BigDecimal $total, Model $reversion): BigDecimal => $total->plus((string) $reversion->importe_cuenta)->toScale(2),
                        BigDecimal::zero()->toScale(2),
                    );
                    $neto = BigDecimal::of((string) $aplicacion->importe_cuenta)->minus($revertido)->toScale(2);

                    return $suma->plus($neto->isNegative() ? BigDecimal::zero()->toScale(2) : $neto)->toScale(2);
                }, BigDecimal::zero()->toScale(2));
            if ($tipo === 'cobro') {
                $creditosActivos = NotaCreditoVentaAplicacion::query()
                    ->where('empresa_id', $empresa->getKey())
                    ->where('cuenta_por_cobrar_cuota_id', $cuotaId)
                    ->whereHas('nota', fn ($consulta) => $consulta->whereDoesntHave('reversion'))
                    ->sum('importe_cuenta');
                $aplicadoPreviamente = $aplicadoPreviamente->plus((string) $creditosActivos)->toScale(2);
            }
            $pendiente = BigDecimal::of((string) $cuota->importe)->minus($aplicadoPreviamente)->toScale(2);
            if (! $pendiente->isGreaterThan('0') || $importeCuenta->isGreaterThan($pendiente)) {
                throw ValidationException::withMessages(["aplicaciones.{$indice}.importe_operacion" => 'La aplicación excede el saldo pendiente del vencimiento.']);
            }

            $hash = $hashes[$indice] ?? $this->hash($linea);
            $aplicacion = new $applicationModel;
            $aplicacion->forceFill([
                'empresa_id' => $empresa->getKey(),
                $config['aplicacionOperacionId'] => $operacion->getKey(),
                $config['aplicacionCuentaId'] => $cuentaId,
                $config['aplicacionCuotaId'] => $cuotaId,
                'importe_operacion' => (string) $importeOperacion,
                'importe_cuenta' => (string) $importeCuenta,
                'importe_moneda_base' => (string) $importeBaseCuenta,
                'diferencia_cambio' => (string) $importeBaseAplicado->minus($importeBaseCuenta)->toScale(2),
                'clave_idempotencia' => $claveGrupo.':'.$indice,
                'solicitud_hash' => $hash,
            ])->save();
            $creadas[] = $aplicacion;
            $importeTotalAplicado = $importeTotalAplicado->plus($importeOperacion)->toScale(2);
        }

        return $creadas;
    }

    /** @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function validarDatosOperacion(array $datos, string $tipo): array
    {
        $config = $this->configuracion($tipo);
        $datos = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'usuario_registra_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'cliente_id' => [$tipo === 'cobro' ? 'required' : 'prohibited', 'integer', 'min:1'],
            'proveedor_id' => [$tipo === 'pago' ? 'required' : 'prohibited', 'integer', 'min:1'],
            'origen_tipo' => ['required', Rule::in(['caja', 'banco'])],
            'caja_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'caja'), 'nullable', 'integer', 'min:1'],
            'sesion_caja_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'caja'), 'nullable', 'integer', 'min:1'],
            'cuenta_bancaria_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'banco'), 'nullable', 'integer', 'min:1'],
            'medio_pago_id' => ['required', 'integer', 'min:1'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'moneda' => ['required', Rule::in(['PEN', 'USD'])],
            'tipo_cambio' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$/'],
            'importe_total' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'descripcion' => ['nullable', 'string', 'max:250'],
            'aplicaciones' => ['sometimes', 'array', 'max:100'],
            'aplicaciones.*.cuenta_id' => ['required', 'integer', 'min:1'],
            'aplicaciones.*.cuota_id' => ['required', 'integer', 'min:1'],
            'aplicaciones.*.importe_operacion' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'aplicaciones.*.importe_cuenta' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
        ])->validate();

        if ($datos['origen_tipo'] === 'caja' && isset($datos['cuenta_bancaria_id'])) {
            throw ValidationException::withMessages(['cuenta_bancaria_id' => 'Una operación de caja no puede indicar una cuenta bancaria.']);
        }
        if ($datos['origen_tipo'] === 'banco' && (isset($datos['caja_id']) || isset($datos['sesion_caja_id']))) {
            throw ValidationException::withMessages(['origen_tipo' => 'Una operación bancaria no puede indicar una caja o sesión de caja.']);
        }

        $datos['tipo_cambio'] = (string) BigDecimal::of($datos['tipo_cambio'])->toScale(10, RoundingMode::Unnecessary);
        $datos['importe_total'] = (string) BigDecimal::of($datos['importe_total'])->toScale(2, RoundingMode::Unnecessary);
        $datos['aplicaciones'] ??= [];
        foreach ($datos['aplicaciones'] as &$linea) {
            $linea['importe_operacion'] = (string) BigDecimal::of($linea['importe_operacion'])->toScale(2, RoundingMode::Unnecessary);
            $linea['importe_cuenta'] = (string) BigDecimal::of($linea['importe_cuenta'])->toScale(2, RoundingMode::Unnecessary);
        }
        unset($linea);

        return $datos;
    }

    /** @param array<string, mixed> $datos
     * @return array{caja_id: int|null, sesion_caja_id: int|null, cuenta_bancaria_id: int|null, moneda: string}
     */
    private function validarOrigen(Empresa $empresa, array $datos): array
    {
        if ($datos['origen_tipo'] === 'caja') {
            $caja = $empresa->cajas()->whereKey($datos['caja_id'])->lockForUpdate()->firstOrFail();
            abort_unless($caja->activo, 409, 'La caja está inactiva.');
            $sesion = $empresa->sesionesCaja()
                ->whereKey($datos['sesion_caja_id'])
                ->where('caja_id', $caja->getKey())
                ->where('estado', SesionCaja::ESTADO_ABIERTA)
                ->lockForUpdate()
                ->firstOrFail();

            return ['caja_id' => (int) $caja->getKey(), 'sesion_caja_id' => (int) $sesion->getKey(), 'cuenta_bancaria_id' => null, 'moneda' => $caja->moneda];
        }

        $cuenta = CuentaBancaria::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($datos['cuenta_bancaria_id'])
            ->lockForUpdate()
            ->firstOrFail();
        abort_unless($cuenta->activo, 409, 'La cuenta bancaria está inactiva.');

        return ['caja_id' => null, 'sesion_caja_id' => null, 'cuenta_bancaria_id' => (int) $cuenta->getKey(), 'moneda' => $cuenta->moneda];
    }

    /** @param array<string, mixed> $datos
     * @return array{caja_id: int|null, sesion_caja_id: int|null, cuenta_bancaria_id: int|null}
     */
    private function validarOrigenReversion(Empresa $empresa, array $datos, Cobro|Pago $operacion): array
    {
        if ($datos['origen_tipo'] === 'caja') {
            if ($operacion->caja_id === null || (int) $operacion->caja_id !== (int) $datos['caja_id']) {
                throw ValidationException::withMessages(['caja_id' => 'La reversión debe retornar al mismo código de caja del movimiento original.']);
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
            throw ValidationException::withMessages(['cuenta_bancaria_id' => 'La reversión debe retornar a la misma cuenta bancaria del movimiento original.']);
        }
        $cuenta = CuentaBancaria::query()
            ->where('empresa_id', $empresa->getKey())
            ->whereKey($datos['cuenta_bancaria_id'])
            ->lockForUpdate()
            ->firstOrFail();
        abort_unless($cuenta->moneda === $operacion->moneda, 409, 'La moneda de la cuenta de reversión no coincide con el movimiento original.');

        return ['caja_id' => null, 'sesion_caja_id' => null, 'cuenta_bancaria_id' => (int) $cuenta->getKey()];
    }

    private function crearMovimiento(
        Empresa $empresa,
        User $usuario,
        Cobro|Pago $operacion,
        array $origen,
        string $fecha,
        string $tasa,
        string $importe,
        string $importeBase,
        string $tipo,
        ?string $descripcion
    ): MovimientoTesoreria {
        $movimiento = new MovimientoTesoreria;
        $movimiento->forceFill([
            'empresa_id' => $empresa->getKey(),
            'caja_id' => $origen['caja_id'],
            'sesion_caja_id' => $origen['sesion_caja_id'],
            'cuenta_bancaria_id' => $origen['cuenta_bancaria_id'],
            'cobro_id' => $tipo === 'cobro' ? $operacion->getKey() : null,
            'pago_id' => $tipo === 'pago' ? $operacion->getKey() : null,
            'usuario_registra_id' => $usuario->getKey(),
            'tipo' => $tipo,
            'sentido' => $tipo === 'cobro' ? 'ingreso' : 'egreso',
            'fecha' => Carbon::parse($fecha),
            'moneda' => $operacion->moneda,
            'tipo_cambio' => $tasa,
            'importe' => $importe,
            'importe_moneda_base' => $importeBase,
            'descripcion' => $descripcion,
            'clave_idempotencia' => $tipo.':'.$operacion->getKey(),
        ])->save();

        return $movimiento;
    }

    private function saldoEnMonedaDeCaja(int $sesionCajaId): BigDecimal
    {
        $movimientos = MovimientoTesoreria::query()
            ->where('sesion_caja_id', $sesionCajaId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['sentido', 'importe']);
        $saldo = BigDecimal::zero()->toScale(2);
        foreach ($movimientos as $movimiento) {
            $importe = BigDecimal::of((string) $movimiento->importe)->toScale(2);
            $saldo = $movimiento->sentido === 'ingreso'
                ? $saldo->plus($importe)->toScale(2)
                : $saldo->minus($importe)->toScale(2);
        }

        return $saldo;
    }

    private function saldoEnMonedaDeBanco(int $empresaId, int $cuentaBancariaId): BigDecimal
    {
        $movimientos = MovimientoTesoreria::query()
            ->where('empresa_id', $empresaId)
            ->where('cuenta_bancaria_id', $cuentaBancariaId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['sentido', 'importe']);
        $saldo = BigDecimal::zero()->toScale(2);
        foreach ($movimientos as $movimiento) {
            $importe = BigDecimal::of((string) $movimiento->importe)->toScale(2);
            $saldo = $movimiento->sentido === 'ingreso'
                ? $saldo->plus($importe)->toScale(2)
                : $saldo->minus($importe)->toScale(2);
        }

        return $saldo;
    }

    private function cargarOperacion(Cobro|Pago $operacion, string $tipo): Cobro|Pago
    {
        $terceroRelation = $tipo === 'cobro' ? 'cliente' : 'proveedor';
        $operacion->load([
            $terceroRelation, 'caja', 'sesionCaja', 'cuentaBancaria', 'medioPago', 'usuarioRegistra',
            'aplicaciones.cuenta', 'aplicaciones.cuota', 'reversion', 'movimientos',
        ]);
        $operacion->setAttribute('saldo_no_aplicado', $this->saldoDisponible($operacion));

        return $operacion;
    }

    /** @param array<string, mixed> $datos */
    private function validarTasa(Empresa $empresa, string $moneda, BigDecimal $tasa, string $campo): void
    {
        if (! $tasa->isGreaterThan('0')) {
            throw ValidationException::withMessages([$campo => 'El tipo de cambio debe ser positivo.']);
        }
        if ($moneda === $empresa->codigo_moneda && ! $tasa->isEqualTo('1')) {
            throw ValidationException::withMessages([$campo => 'El tipo de cambio debe ser 1 para la moneda base de la empresa.']);
        }
    }

    /** @param array<string, mixed> $datos */
    private function hash(array $datos): string
    {
        return hash('sha256', json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** @return array<string, class-string| string> */
    private function configuracion(string $tipo): array
    {
        if ($tipo === 'cobro') {
            return [
                'modelo' => Cobro::class,
                'tercero' => 'cliente_id',
                'esTercero' => 'es_cliente',
                'cuentaModelo' => CuentaPorCobrar::class,
                'cuotaModelo' => CuentaPorCobrarCuota::class,
                'aplicacionModelo' => CobroAplicacion::class,
                'reversionModelo' => ReversionCobro::class,
                'operacionId' => 'cobro_id',
                'cuentaTercero' => 'tercero_id',
                'cuotaCuentaId' => 'cuenta_por_cobrar_id',
                'aplicacionOperacionId' => 'cobro_id',
                'aplicacionCuentaId' => 'cuenta_por_cobrar_id',
                'aplicacionCuotaId' => 'cuenta_por_cobrar_cuota_id',
            ];
        }

        return [
            'modelo' => Pago::class,
            'tercero' => 'proveedor_id',
            'esTercero' => 'es_proveedor',
            'cuentaModelo' => CuentaPorPagar::class,
            'cuotaModelo' => CuentaPorPagarCuota::class,
            'aplicacionModelo' => PagoAplicacion::class,
            'reversionModelo' => ReversionPago::class,
            'operacionId' => 'pago_id',
            'cuentaTercero' => 'proveedor_id',
            'cuotaCuentaId' => 'cuenta_por_pagar_id',
            'aplicacionOperacionId' => 'pago_id',
            'aplicacionCuentaId' => 'cuenta_por_pagar_id',
            'aplicacionCuotaId' => 'cuenta_por_pagar_cuota_id',
        ];
    }

    private function enTransaccion(Empresa $empresa, User $usuario, callable $operacion): mixed
    {
        return DB::transaction(function () use ($empresa, $usuario, $operacion): mixed {
            $bloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($bloqueada->activo, 409, 'La empresa está inactiva.');
            $this->validarMembresiaActiva($bloqueada, $usuario);

            return $operacion($bloqueada);
        });
    }

    private function validarMembresiaActiva(Empresa $empresa, User $usuario): void
    {
        abort_unless(EmpresaUsuario::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('user_id', $usuario->getKey())
            ->where('activo', true)
            ->exists(), 403, 'El usuario no tiene una membresía activa en esta empresa.');
    }
}
