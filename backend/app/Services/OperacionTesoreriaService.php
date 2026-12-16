<?php

namespace App\Services;

use App\Models\Caja;
use App\Models\CuentaBancaria;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\MovimientoManualTesoreria;
use App\Models\MovimientoTesoreria;
use App\Models\ReversionMovimientoManualTesoreria;
use App\Models\ReversionTransferenciaTesoreria;
use App\Models\SesionCaja;
use App\Models\TransferenciaTesoreria;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OperacionTesoreriaService
{
    /** @param array<string, mixed> $datos */
    public function registrarMovimientoManual(Empresa $empresa, User $usuario, string $tipo, array $datos): MovimientoManualTesoreria
    {
        abort_unless(in_array($tipo, ['ingreso', 'egreso'], true), 404);
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'usuario_registra_id' => ['prohibited'],
            'tipo' => ['prohibited'],
            'estado' => ['prohibited'],
            'origen_tipo' => ['required', Rule::in(['caja', 'banco'])],
            'caja_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'caja'), 'nullable', 'integer', 'min:1'],
            'sesion_caja_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'caja'), 'nullable', 'integer', 'min:1'],
            'cuenta_bancaria_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'banco'), 'nullable', 'integer', 'min:1'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'tipo_cambio' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$/'],
            'importe' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'descripcion' => ['required', 'string', 'min:3', 'max:250'],
        ])->validate();
        $this->validarOrigenExclusivo($validado);
        $validado['tipo_cambio'] = (string) BigDecimal::of($validado['tipo_cambio'])->toScale(10, RoundingMode::Unnecessary);
        $validado['importe'] = (string) BigDecimal::of($validado['importe'])->toScale(2, RoundingMode::Unnecessary);
        $hash = $this->hash($validado);

        return $this->enTransaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $tipo, $validado, $hash): MovimientoManualTesoreria {
            $existente = MovimientoManualTesoreria::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $validado['clave_idempotencia'])
                ->first();
            if ($existente !== null) {
                $this->verificarHash($existente, $hash);

                return $existente;
            }

            $origen = $this->resolverOrigen($bloqueada, $validado);
            $this->validarTasa($bloqueada, $origen['moneda'], $validado['tipo_cambio']);
            $importe = BigDecimal::of($validado['importe'])->toScale(2);
            if (! $importe->isGreaterThan('0')) {
                throw ValidationException::withMessages(['importe' => 'El importe debe ser mayor que cero.']);
            }
            if ($tipo === 'egreso' && $importe->isGreaterThan($this->saldoOrigen($bloqueada, $origen))) {
                throw ValidationException::withMessages(['importe' => 'El egreso excede el saldo disponible del origen.']);
            }

            $base = $importe->multipliedBy($validado['tipo_cambio'])->toScale(2, RoundingMode::HalfUp);
            $documento = new MovimientoManualTesoreria;
            $documento->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'caja_id' => $origen['caja_id'],
                'sesion_caja_id' => $origen['sesion_caja_id'],
                'cuenta_bancaria_id' => $origen['cuenta_bancaria_id'],
                'usuario_registra_id' => $usuario->getKey(),
                'tipo' => $tipo,
                'fecha' => $validado['fecha'],
                'moneda' => $origen['moneda'],
                'tipo_cambio' => $validado['tipo_cambio'],
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $base,
                'clave_idempotencia' => $validado['clave_idempotencia'],
                'solicitud_hash' => $hash,
                'descripcion' => trim($validado['descripcion']),
            ])->save();
            $this->crearMovimiento($bloqueada, $usuario, $documento, $origen, $tipo === 'ingreso' ? 'ingreso' : 'egreso', $validado['fecha'], $validado['tipo_cambio'], (string) $importe, (string) $base, 'manual_'.$tipo, trim($validado['descripcion']), $tipo.':'.$documento->getKey());

            return $documento;
        });
    }

    /** @param array<string, mixed> $datos */
    public function transferir(Empresa $empresa, User $usuario, array $datos): TransferenciaTesoreria
    {
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'usuario_registra_id' => ['prohibited'],
            'moneda' => ['prohibited'],
            'moneda_destino' => ['prohibited'],
            'importe_moneda_base' => ['prohibited'],
            'importe_destino_moneda_base' => ['prohibited'],
            'tipo_cambio_conversion' => ['prohibited'],
            'diferencia_cambio' => ['prohibited'],
            'origen_tipo' => ['required', Rule::in(['caja', 'banco'])],
            'caja_origen_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'caja'), 'nullable', 'integer', 'min:1'],
            'sesion_caja_origen_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'caja'), 'nullable', 'integer', 'min:1'],
            'cuenta_bancaria_origen_id' => [Rule::requiredIf(($datos['origen_tipo'] ?? null) === 'banco'), 'nullable', 'integer', 'min:1'],
            'destino_tipo' => ['required', Rule::in(['caja', 'banco'])],
            'caja_destino_id' => [Rule::requiredIf(($datos['destino_tipo'] ?? null) === 'caja'), 'nullable', 'integer', 'min:1'],
            'sesion_caja_destino_id' => [Rule::requiredIf(($datos['destino_tipo'] ?? null) === 'caja'), 'nullable', 'integer', 'min:1'],
            'cuenta_bancaria_destino_id' => [Rule::requiredIf(($datos['destino_tipo'] ?? null) === 'banco'), 'nullable', 'integer', 'min:1'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'tipo_cambio' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$/'],
            'importe' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'tipo_cambio_destino' => ['sometimes', 'string', 'regex:/^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$/'],
            'importe_destino' => ['sometimes', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'descripcion' => ['nullable', 'string', 'max:250'],
        ])->validate();
        $this->validarOrigenExclusivo($validado, 'origen');
        $this->validarOrigenExclusivo($validado, 'destino');
        $validado['tipo_cambio'] = (string) BigDecimal::of($validado['tipo_cambio'])->toScale(10, RoundingMode::Unnecessary);
        $validado['importe'] = (string) BigDecimal::of($validado['importe'])->toScale(2, RoundingMode::Unnecessary);
        $hash = $this->hash($validado);

        return $this->enTransaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $validado, $hash): TransferenciaTesoreria {
            $existente = TransferenciaTesoreria::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $validado['clave_idempotencia'])
                ->first();
            if ($existente !== null) {
                $this->verificarHash($existente, $hash);

                return $existente;
            }

            $origen = $this->resolverOrigen($bloqueada, $validado, 'origen');
            $destino = $this->resolverOrigen($bloqueada, $validado, 'destino');
            if ($origen['tipo'] === $destino['tipo'] && $origen['id'] === $destino['id']) {
                throw ValidationException::withMessages(['destino_tipo' => 'El origen y el destino de la transferencia deben ser distintos.']);
            }
            if ($origen['moneda'] !== $destino['moneda'] && (! isset($validado['tipo_cambio_destino']) || ! isset($validado['importe_destino']))) {
                throw ValidationException::withMessages(['destino_tipo' => 'Indique el importe y el tipo de cambio de la moneda de destino.']);
            }
            $this->validarTasa($bloqueada, $origen['moneda'], $validado['tipo_cambio']);
            $importe = BigDecimal::of($validado['importe'])->toScale(2);
            if (! $importe->isGreaterThan('0')) {
                throw ValidationException::withMessages(['importe' => 'El importe debe ser mayor que cero.']);
            }
            if ($importe->isGreaterThan($this->saldoOrigen($bloqueada, $origen))) {
                throw ValidationException::withMessages(['importe' => 'La transferencia excede el saldo disponible del origen.']);
            }

            $monedasDistintas = $origen['moneda'] !== $destino['moneda'];
            $tasaDestino = (string) ($validado['tipo_cambio_destino'] ?? $validado['tipo_cambio']);
            $importeDestino = BigDecimal::of((string) ($validado['importe_destino'] ?? $validado['importe']))->toScale(2, RoundingMode::Unnecessary);
            if (! $importeDestino->isGreaterThan('0')) {
                throw ValidationException::withMessages(['importe_destino' => 'El importe recibido debe ser mayor que cero.']);
            }
            if (! $monedasDistintas && (! $importeDestino->isEqualTo($importe) || ! BigDecimal::of($tasaDestino)->isEqualTo($validado['tipo_cambio']))) {
                throw ValidationException::withMessages(['importe_destino' => 'Una transferencia de la misma moneda debe conservar importe y tipo de cambio.']);
            }
            $this->validarTasa($bloqueada, $destino['moneda'], $tasaDestino);
            $base = $importe->multipliedBy($validado['tipo_cambio'])->toScale(2, RoundingMode::HalfUp);
            $baseDestino = $importeDestino->multipliedBy($tasaDestino)->toScale(2, RoundingMode::HalfUp);
            $conversion = $importeDestino->dividedBy($importe, 10, RoundingMode::HalfUp);
            $diferenciaCambio = $baseDestino->minus($base)->toScale(2);
            $transferencia = new TransferenciaTesoreria;
            $transferencia->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'caja_origen_id' => $origen['caja_id'],
                'sesion_caja_origen_id' => $origen['sesion_caja_id'],
                'cuenta_bancaria_origen_id' => $origen['cuenta_bancaria_id'],
                'caja_destino_id' => $destino['caja_id'],
                'sesion_caja_destino_id' => $destino['sesion_caja_id'],
                'cuenta_bancaria_destino_id' => $destino['cuenta_bancaria_id'],
                'usuario_registra_id' => $usuario->getKey(),
                'fecha' => $validado['fecha'],
                'moneda' => $origen['moneda'],
                'tipo_cambio' => $validado['tipo_cambio'],
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $base,
                'moneda_destino' => $destino['moneda'],
                'importe_destino' => (string) $importeDestino,
                'tipo_cambio_destino' => $tasaDestino,
                'importe_destino_moneda_base' => (string) $baseDestino,
                'tipo_cambio_conversion' => (string) $conversion,
                'diferencia_cambio' => (string) $diferenciaCambio,
                'clave_idempotencia' => $validado['clave_idempotencia'],
                'solicitud_hash' => $hash,
                'descripcion' => isset($validado['descripcion']) ? trim($validado['descripcion']) : null,
            ])->save();

            $this->crearMovimiento($bloqueada, $usuario, $transferencia, $origen, 'egreso', $validado['fecha'], $validado['tipo_cambio'], (string) $importe, (string) $base, 'transferencia_salida', $transferencia->descripcion, 'transferencia:'.$transferencia->getKey().':salida', 'salida');
            $this->crearMovimiento($bloqueada, $usuario, $transferencia, $destino, 'ingreso', $validado['fecha'], $tasaDestino, (string) $importeDestino, (string) $baseDestino, 'transferencia_entrada', $transferencia->descripcion, 'transferencia:'.$transferencia->getKey().':entrada', 'entrada');

            return $transferencia->refresh();
        });
    }

    /** @param array<string, mixed> $datos */
    public function revertirMovimientoManual(Empresa $empresa, User $usuario, int $movimientoId, array $datos): ReversionMovimientoManualTesoreria
    {
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'origen_tipo' => ['required', Rule::in(['caja', 'banco'])],
            'caja_id' => ['sometimes', 'integer', 'min:1'],
            'sesion_caja_id' => ['sometimes', 'integer', 'min:1'],
            'cuenta_bancaria_id' => ['sometimes', 'integer', 'min:1'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'tipo_cambio' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$/'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ])->validate();
        $this->validarOrigenExclusivo($validado);
        $validado['tipo_cambio'] = (string) BigDecimal::of($validado['tipo_cambio'])->toScale(10, RoundingMode::Unnecessary);
        $hash = $this->hash($validado);

        return $this->enTransaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $movimientoId, $validado, $hash): ReversionMovimientoManualTesoreria {
            $original = MovimientoManualTesoreria::query()->where('empresa_id', $bloqueada->getKey())->whereKey($movimientoId)->lockForUpdate()->firstOrFail();
            $reversionPorClave = ReversionMovimientoManualTesoreria::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $validado['clave_idempotencia'])
                ->lockForUpdate()
                ->first();
            if ($reversionPorClave !== null) {
                if ((int) $reversionPorClave->movimiento_manual_id === (int) $original->getKey()
                    && hash_equals((string) $reversionPorClave->solicitud_hash, $hash)) {
                    return $reversionPorClave;
                }

                abort(409, 'La clave de idempotencia ya fue utilizada para otra reversión.');
            }

            $existente = ReversionMovimientoManualTesoreria::query()->where('empresa_id', $bloqueada->getKey())->where('movimiento_manual_id', $original->getKey())->first();
            if ($existente !== null) {
                if (! hash_equals((string) $existente->solicitud_hash, $hash)) {
                    abort(409, 'El movimiento manual ya fue revertido con otra solicitud.');
                }

                return $existente;
            }

            $origen = $this->resolverOrigen($bloqueada, $validado);
            if (($original->caja_id !== null && ((int) $original->caja_id !== $origen['caja_id'] || $validado['origen_tipo'] !== 'caja'))
                || ($original->cuenta_bancaria_id !== null && ((int) $original->cuenta_bancaria_id !== $origen['cuenta_bancaria_id'] || $validado['origen_tipo'] !== 'banco'))) {
                throw ValidationException::withMessages(['origen_tipo' => 'La reversión debe afectar la misma caja o cuenta bancaria del movimiento original.']);
            }
            if ($original->moneda !== $origen['moneda']) {
                throw ValidationException::withMessages(['origen_tipo' => 'La moneda de la reversión debe coincidir con el movimiento original.']);
            }
            $this->validarTasa($bloqueada, $original->moneda, $validado['tipo_cambio']);
            $importe = BigDecimal::of((string) $original->importe)->toScale(2);
            $sentido = $original->tipo === 'ingreso' ? 'egreso' : 'ingreso';
            if ($sentido === 'egreso' && $importe->isGreaterThan($this->saldoOrigen($bloqueada, $origen))) {
                throw ValidationException::withMessages(['movimiento' => 'No se puede revertir el ingreso porque el origen ya no tiene saldo suficiente.']);
            }

            $base = $importe->multipliedBy($validado['tipo_cambio'])->toScale(2, RoundingMode::HalfUp);
            $reversion = new ReversionMovimientoManualTesoreria;
            $reversion->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'movimiento_manual_id' => $original->getKey(),
                'caja_id' => $origen['caja_id'],
                'sesion_caja_id' => $origen['sesion_caja_id'],
                'cuenta_bancaria_id' => $origen['cuenta_bancaria_id'],
                'usuario_registra_id' => $usuario->getKey(),
                'fecha' => $validado['fecha'],
                'tipo_cambio' => $validado['tipo_cambio'],
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $base,
                'clave_idempotencia' => $validado['clave_idempotencia'],
                'solicitud_hash' => $hash,
                'revertido_at' => now(),
                'motivo' => trim($validado['motivo']),
            ])->save();
            $this->crearMovimiento($bloqueada, $usuario, $reversion, $origen, $sentido, $validado['fecha'], $validado['tipo_cambio'], (string) $importe, (string) $base, 'reversion_manual', trim($validado['motivo']), 'reversion_manual:'.$reversion->getKey());

            return $reversion;
        });
    }

    /** @param array<string, mixed> $datos */
    public function revertirTransferencia(Empresa $empresa, User $usuario, int $transferenciaId, array $datos): ReversionTransferenciaTesoreria
    {
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'usuario_registra_id' => ['prohibited'],
            'moneda' => ['prohibited'],
            'importe' => ['prohibited'],
            'importe_moneda_base' => ['prohibited'],
            'sesion_caja_origen_id' => ['sometimes', 'integer', 'min:1'],
            'sesion_caja_destino_id' => ['sometimes', 'integer', 'min:1'],
            'moneda_destino' => ['prohibited'],
            'importe_destino' => ['prohibited'],
            'importe_destino_moneda_base' => ['prohibited'],
            'tipo_cambio_conversion' => ['prohibited'],
            'diferencia_cambio' => ['prohibited'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'tipo_cambio' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$/'],
            'tipo_cambio_destino' => ['sometimes', 'string', 'regex:/^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$/'],
            'clave_idempotencia' => ['required', 'string', 'min:8', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ])->validate();
        $validado['tipo_cambio'] = (string) BigDecimal::of($validado['tipo_cambio'])->toScale(10, RoundingMode::Unnecessary);
        $hash = $this->hash($validado);

        return $this->enTransaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $transferenciaId, $validado, $hash): ReversionTransferenciaTesoreria {
            $original = TransferenciaTesoreria::query()->where('empresa_id', $bloqueada->getKey())->whereKey($transferenciaId)->lockForUpdate()->firstOrFail();
            $reversionPorClave = ReversionTransferenciaTesoreria::query()
                ->where('empresa_id', $bloqueada->getKey())
                ->where('clave_idempotencia', $validado['clave_idempotencia'])
                ->lockForUpdate()
                ->first();
            if ($reversionPorClave !== null) {
                if ((int) $reversionPorClave->transferencia_id === (int) $original->getKey()
                    && hash_equals((string) $reversionPorClave->solicitud_hash, $hash)) {
                    return $reversionPorClave;
                }

                abort(409, 'La clave de idempotencia ya fue utilizada para otra reversión.');
            }

            $existente = ReversionTransferenciaTesoreria::query()->where('empresa_id', $bloqueada->getKey())->where('transferencia_id', $original->getKey())->first();
            if ($existente !== null) {
                if (! hash_equals((string) $existente->solicitud_hash, $hash)) {
                    abort(409, 'La transferencia ya fue revertida con otra solicitud.');
                }

                return $existente;
            }

            $origen = $this->resolverOrigenReversionTransferencia($bloqueada, $original, 'destino', $validado['sesion_caja_origen_id'] ?? null, 'sesion_caja_origen_id');
            $destino = $this->resolverOrigenReversionTransferencia($bloqueada, $original, 'origen', $validado['sesion_caja_destino_id'] ?? null, 'sesion_caja_destino_id');
            $monedaDestinoOriginal = (string) ($original->moneda_destino ?: $original->moneda);
            if ($origen['moneda'] !== $monedaDestinoOriginal || $destino['moneda'] !== $original->moneda) {
                throw ValidationException::withMessages(['transferencia' => 'La reversión debe conservar la moneda de la transferencia.']);
            }
            $monedasDistintas = $origen['moneda'] !== $destino['moneda'];
            $this->validarTasa($bloqueada, $origen['moneda'], $validado['tipo_cambio']);
            if ($monedasDistintas && ! isset($validado['tipo_cambio_destino'])) {
                throw ValidationException::withMessages(['tipo_cambio_destino' => 'Indique el tipo de cambio para la moneda recibida.']);
            }
            $tasaDestino = (string) ($validado['tipo_cambio_destino'] ?? $validado['tipo_cambio']);
            if (! $monedasDistintas && ! BigDecimal::of($tasaDestino)->isEqualTo($validado['tipo_cambio'])) {
                throw ValidationException::withMessages(['tipo_cambio_destino' => 'Una reversión en la misma moneda debe conservar el tipo de cambio.']);
            }
            $this->validarTasa($bloqueada, $destino['moneda'], $tasaDestino);
            $importe = BigDecimal::of((string) ($original->importe_destino ?: $original->importe))->toScale(2);
            $importeDestino = BigDecimal::of((string) $original->importe)->toScale(2);
            if ($importe->isGreaterThan($this->saldoOrigen($bloqueada, $origen))) {
                throw ValidationException::withMessages(['transferencia' => 'El origen de la reversión no tiene saldo suficiente.']);
            }
            $base = $importe->multipliedBy($validado['tipo_cambio'])->toScale(2, RoundingMode::HalfUp);
            $baseDestino = $importeDestino->multipliedBy($tasaDestino)->toScale(2, RoundingMode::HalfUp);
            $conversion = $importeDestino->dividedBy($importe, 10, RoundingMode::HalfUp);
            $diferenciaCambio = $baseDestino->minus($base)->toScale(2);
            $reversion = new ReversionTransferenciaTesoreria;
            $reversion->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'transferencia_id' => $original->getKey(),
                'caja_origen_id' => $origen['caja_id'],
                'sesion_caja_origen_id' => $origen['sesion_caja_id'],
                'cuenta_bancaria_origen_id' => $origen['cuenta_bancaria_id'],
                'caja_destino_id' => $destino['caja_id'],
                'sesion_caja_destino_id' => $destino['sesion_caja_id'],
                'cuenta_bancaria_destino_id' => $destino['cuenta_bancaria_id'],
                'usuario_registra_id' => $usuario->getKey(),
                'fecha' => $validado['fecha'],
                'moneda' => $origen['moneda'],
                'tipo_cambio' => $validado['tipo_cambio'],
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $base,
                'moneda_destino' => $destino['moneda'],
                'importe_destino' => (string) $importeDestino,
                'tipo_cambio_destino' => $tasaDestino,
                'importe_destino_moneda_base' => (string) $baseDestino,
                'tipo_cambio_conversion' => (string) $conversion,
                'diferencia_cambio' => (string) $diferenciaCambio,
                'clave_idempotencia' => $validado['clave_idempotencia'],
                'solicitud_hash' => $hash,
                'revertido_at' => now(),
                'motivo' => trim($validado['motivo']),
            ])->save();
            $this->crearMovimiento($bloqueada, $usuario, $reversion, $origen, 'egreso', $validado['fecha'], $validado['tipo_cambio'], (string) $importe, (string) $base, 'reversion_transfer', trim($validado['motivo']), 'reversion_transfer:'.$reversion->getKey().':salida', 'salida');
            $this->crearMovimiento($bloqueada, $usuario, $reversion, $destino, 'ingreso', $validado['fecha'], $tasaDestino, (string) $importeDestino, (string) $baseDestino, 'reversion_transfer', trim($validado['motivo']), 'reversion_transfer:'.$reversion->getKey().':entrada', 'entrada');

            return $reversion;
        });
    }

    /** Return balances calculated from immutable ledger rows and current open cash sessions. */
    public function saldos(Empresa $empresa): array
    {
        $sesiones = $empresa->sesionesCaja()
            ->where('estado', SesionCaja::ESTADO_ABIERTA)
            ->with('caja')
            ->orderBy('id')
            ->get();
        $cajas = $sesiones->map(function (SesionCaja $sesion): array {
            $saldo = $this->sumarMovimientos(MovimientoTesoreria::query()->where('empresa_id', $sesion->empresa_id)->where('sesion_caja_id', $sesion->getKey())->get(['sentido', 'importe', 'importe_moneda_base']));

            return [
                'caja_id' => $sesion->caja_id,
                'caja' => $sesion->caja?->nombre,
                'sesion_caja_id' => $sesion->getKey(),
                'moneda' => $sesion->caja?->moneda,
                ...$saldo,
            ];
        })->all();

        $bancos = $empresa->cuentasBancarias()->orderBy('id')->get()->map(function (CuentaBancaria $cuenta): array {
            $saldo = $this->sumarMovimientos(MovimientoTesoreria::query()
                ->where('empresa_id', $cuenta->empresa_id)
                ->where('cuenta_bancaria_id', $cuenta->getKey())
                ->get(['sentido', 'importe', 'importe_moneda_base']));

            return [
                'cuenta_bancaria_id' => $cuenta->getKey(),
                'cuenta' => $cuenta->nombre,
                'moneda' => $cuenta->moneda,
                ...$saldo,
            ];
        })->all();

        return ['cajas' => $cajas, 'cuentas_bancarias' => $bancos];
    }

    /** @param array<string, mixed> $datos */
    private function validarOrigenExclusivo(array $datos, string $lado = ''): void
    {
        $tipo = $datos[$lado === '' ? 'origen_tipo' : $lado.'_tipo'] ?? null;
        $caja = $lado === '' ? 'caja_id' : 'caja_'.$lado.'_id';
        $sesion = $lado === '' ? 'sesion_caja_id' : 'sesion_caja_'.$lado.'_id';
        $banco = $lado === '' ? 'cuenta_bancaria_id' : 'cuenta_bancaria_'.$lado.'_id';

        if ($tipo === 'caja' && isset($datos[$banco])) {
            throw ValidationException::withMessages([$banco => 'Una operación de caja no puede indicar una cuenta bancaria.']);
        }
        if ($tipo === 'banco' && (isset($datos[$caja]) || isset($datos[$sesion]))) {
            throw ValidationException::withMessages(['origen_tipo' => 'Una operación bancaria no puede indicar una caja o sesión de caja.']);
        }
    }

    /** @param array<string, mixed> $datos
     * @return array{tipo: string, id: int, caja_id: int|null, sesion_caja_id: int|null, cuenta_bancaria_id: int|null, moneda: string, sesion: SesionCaja|null, cuenta: Model}
     */
    private function resolverOrigen(Empresa $empresa, array $datos, string $lado = ''): array
    {
        $tipo = $datos[$lado === '' ? 'origen_tipo' : $lado.'_tipo'];
        $cajaKey = $lado === '' ? 'caja_id' : 'caja_'.$lado.'_id';
        $sesionKey = $lado === '' ? 'sesion_caja_id' : 'sesion_caja_'.$lado.'_id';
        $bancoKey = $lado === '' ? 'cuenta_bancaria_id' : 'cuenta_bancaria_'.$lado.'_id';
        if ($tipo === 'caja') {
            $caja = Caja::query()->where('empresa_id', $empresa->getKey())->whereKey($datos[$cajaKey])->lockForUpdate()->firstOrFail();
            abort_unless($caja->activo, 409, 'La caja está inactiva.');
            $sesion = SesionCaja::query()
                ->where('empresa_id', $empresa->getKey())
                ->where('caja_id', $caja->getKey())
                ->whereKey($datos[$sesionKey])
                ->where('estado', SesionCaja::ESTADO_ABIERTA)
                ->lockForUpdate()
                ->firstOrFail();

            return ['tipo' => 'caja', 'id' => (int) $caja->getKey(), 'caja_id' => (int) $caja->getKey(), 'sesion_caja_id' => (int) $sesion->getKey(), 'cuenta_bancaria_id' => null, 'moneda' => $caja->moneda, 'sesion' => $sesion, 'cuenta' => $caja];
        }

        $cuenta = CuentaBancaria::query()->where('empresa_id', $empresa->getKey())->whereKey($datos[$bancoKey])->lockForUpdate()->firstOrFail();
        abort_unless($cuenta->activo, 409, 'La cuenta bancaria está inactiva.');

        return ['tipo' => 'banco', 'id' => (int) $cuenta->getKey(), 'caja_id' => null, 'sesion_caja_id' => null, 'cuenta_bancaria_id' => (int) $cuenta->getKey(), 'moneda' => $cuenta->moneda, 'sesion' => null, 'cuenta' => $cuenta];
    }

    /** @return array<string, mixed> */
    private function resolverOrigenReversionTransferencia(Empresa $empresa, TransferenciaTesoreria $transferencia, string $ladoOriginal, ?int $sesionId, string $campoSesion): array
    {
        $prefijo = $ladoOriginal === 'origen' ? 'origen' : 'destino';
        $cajaId = $transferencia->{'caja_'.$prefijo.'_id'};
        $cuentaId = $transferencia->{'cuenta_bancaria_'.$prefijo.'_id'};
        if ($cajaId !== null) {
            if ($sesionId === null) {
                throw ValidationException::withMessages([$campoSesion => 'Indique la sesión de caja abierta para la reversión.']);
            }

            return $this->resolverOrigen($empresa, [
                'origen_tipo' => 'caja',
                'caja_id' => (int) $cajaId,
                'sesion_caja_id' => $sesionId,
            ]);
        }

        if ($sesionId !== null) {
            throw ValidationException::withMessages([$campoSesion => 'No se admite sesión de caja para una cuenta bancaria.']);
        }

        return $this->resolverOrigen($empresa, [
            'origen_tipo' => 'banco',
            'cuenta_bancaria_id' => (int) $cuentaId,
        ]);
    }

    /** @param array<string, mixed> $origen */
    private function saldoOrigen(Empresa $empresa, array $origen): BigDecimal
    {
        $consulta = MovimientoTesoreria::query()->where('empresa_id', $empresa->getKey());
        if ($origen['tipo'] === 'caja') {
            $consulta->where('sesion_caja_id', $origen['sesion_caja_id']);
        } else {
            $consulta->where('cuenta_bancaria_id', $origen['cuenta_bancaria_id']);
        }
        $saldo = BigDecimal::zero()->toScale(2);
        foreach ($consulta->orderBy('id')->lockForUpdate()->get(['sentido', 'importe']) as $movimiento) {
            $importe = BigDecimal::of((string) $movimiento->importe)->toScale(2);
            $saldo = $movimiento->sentido === 'ingreso' ? $saldo->plus($importe)->toScale(2) : $saldo->minus($importe)->toScale(2);
        }

        return $saldo;
    }

    /** @param array<string, mixed> $origen */
    private function crearMovimiento(
        Empresa $empresa,
        User $usuario,
        Model $documento,
        array $origen,
        string $sentido,
        string $fecha,
        string $tasa,
        string $importe,
        string $base,
        string $tipo,
        ?string $descripcion,
        string $clave,
        ?string $lado = null
    ): MovimientoTesoreria {
        $movimiento = new MovimientoTesoreria;
        $movimiento->forceFill([
            'empresa_id' => $empresa->getKey(),
            'caja_id' => $origen['caja_id'],
            'sesion_caja_id' => $origen['sesion_caja_id'],
            'cuenta_bancaria_id' => $origen['cuenta_bancaria_id'],
            'movimiento_manual_id' => $documento instanceof MovimientoManualTesoreria ? $documento->getKey() : null,
            'transferencia_id' => $documento instanceof TransferenciaTesoreria ? $documento->getKey() : null,
            'reversion_movimiento_manual_id' => $documento instanceof ReversionMovimientoManualTesoreria ? $documento->getKey() : null,
            'reversion_transferencia_id' => $documento instanceof ReversionTransferenciaTesoreria ? $documento->getKey() : null,
            'transferencia_lado' => $lado,
            'usuario_registra_id' => $usuario->getKey(),
            'tipo' => $tipo,
            'sentido' => $sentido,
            'fecha' => Carbon::parse($fecha),
            'moneda' => $origen['moneda'],
            'tipo_cambio' => $tasa,
            'importe' => $importe,
            'importe_moneda_base' => $base,
            'descripcion' => $descripcion,
            'clave_idempotencia' => $clave,
        ])->save();

        return $movimiento;
    }

    private function validarTasa(Empresa $empresa, string $moneda, string $tasa): void
    {
        $tipoCambio = BigDecimal::of($tasa)->toScale(10, RoundingMode::Unnecessary);
        if (! $tipoCambio->isGreaterThan('0')) {
            throw ValidationException::withMessages(['tipo_cambio' => 'El tipo de cambio debe ser positivo.']);
        }
        if ($moneda === $empresa->codigo_moneda && ! $tipoCambio->isEqualTo('1')) {
            throw ValidationException::withMessages(['tipo_cambio' => 'El tipo de cambio debe ser 1 cuando la moneda coincide con la base.']);
        }
    }

    /** @param iterable<Model> $movimientos
     * @return array{saldo: string, saldo_moneda_base: string}
     */
    private function sumarMovimientos(iterable $movimientos): array
    {
        $saldo = BigDecimal::zero()->toScale(2);
        $base = BigDecimal::zero()->toScale(2);
        foreach ($movimientos as $movimiento) {
            $signo = $movimiento->sentido === 'ingreso' ? 1 : -1;
            $importe = BigDecimal::of((string) $movimiento->importe)->toScale(2);
            $importeBase = BigDecimal::of((string) $movimiento->importe_moneda_base)->toScale(2);
            $saldo = $signo > 0 ? $saldo->plus($importe)->toScale(2) : $saldo->minus($importe)->toScale(2);
            $base = $signo > 0 ? $base->plus($importeBase)->toScale(2) : $base->minus($importeBase)->toScale(2);
        }

        return ['saldo' => (string) $saldo, 'saldo_moneda_base' => (string) $base];
    }

    private function verificarHash(Model $modelo, string $hash): void
    {
        if (! hash_equals((string) $modelo->solicitud_hash, $hash)) {
            throw ValidationException::withMessages(['clave_idempotencia' => 'La clave ya se utilizó con datos diferentes.']);
        }
    }

    /** @param array<string, mixed> $datos */
    private function hash(array $datos): string
    {
        return hash('sha256', json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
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
                ->exists(), 403, 'El usuario no tiene una membresía activa en esta empresa.');

            return $operacion($bloqueada);
        }, 3);
    }
}
