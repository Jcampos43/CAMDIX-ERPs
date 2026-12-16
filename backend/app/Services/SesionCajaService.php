<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\MovimientoTesoreria;
use App\Models\SesionCaja;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SesionCajaService
{
    /** @param array<string, mixed> $datos */
    public function abrir(Empresa $empresa, User $usuario, array $datos): SesionCaja
    {
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'caja_id' => ['required', 'integer', 'min:1'],
            'importe_apertura' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'tipo_cambio' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$/'],
        ])->validate();
        $importe = BigDecimal::of($validado['importe_apertura'])->toScale(2, RoundingMode::Unnecessary);
        $tasa = BigDecimal::of($validado['tipo_cambio'])->toScale(10, RoundingMode::Unnecessary);

        if ($importe->isLessThan('0')) {
            throw ValidationException::withMessages(['importe_apertura' => 'El fondo de apertura no puede ser negativo.']);
        }

        return $this->enTransaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $validado, $importe, $tasa): SesionCaja {
            $caja = $bloqueada->cajas()->whereKey($validado['caja_id'])->lockForUpdate()->firstOrFail();
            abort_unless($caja->activo, 409, 'La caja está inactiva.');
            $this->validarTasa($bloqueada, $caja->moneda, $tasa, 'tipo_cambio');

            if ($bloqueada->sesionesCaja()->where('caja_id', $caja->getKey())->where('estado', SesionCaja::ESTADO_ABIERTA)->exists()) {
                abort(409, 'La caja ya tiene una sesión abierta.');
            }

            $base = $importe->multipliedBy($tasa)->toScale(2, RoundingMode::HalfUp);
            $sesion = new SesionCaja;
            $sesion->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'caja_id' => $caja->getKey(),
                'usuario_apertura_id' => $usuario->getKey(),
                'estado' => SesionCaja::ESTADO_ABIERTA,
                'abierta_at' => now(),
                'tipo_cambio_apertura' => (string) $tasa,
                'importe_apertura' => (string) $importe,
                'importe_apertura_moneda_base' => (string) $base,
            ])->save();

            $movimiento = new MovimientoTesoreria;
            $movimiento->forceFill([
                'empresa_id' => $bloqueada->getKey(),
                'caja_id' => $caja->getKey(),
                'sesion_caja_id' => $sesion->getKey(),
                'usuario_registra_id' => $usuario->getKey(),
                'tipo' => 'apertura_caja',
                'sentido' => 'ingreso',
                'fecha' => $sesion->abierta_at,
                'moneda' => $caja->moneda,
                'tipo_cambio' => (string) $tasa,
                'importe' => (string) $importe,
                'importe_moneda_base' => (string) $base,
                'descripcion' => 'Fondo de apertura de caja.',
                'clave_idempotencia' => 'sesion_apertura:'.$sesion->getKey(),
            ])->save();

            return $sesion->load(['caja', 'usuarioApertura']);
        });
    }

    /**
     * @param  Collection<int, SesionCaja>  $sesiones
     * @return array<int, array{importe_esperado_cierre_actual: string}>
     */
    public function calcularImportesEsperadosActuales(Empresa $empresa, Collection $sesiones): array
    {
        $ids = $sesiones
            ->where('estado', SesionCaja::ESTADO_ABIERTA)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($ids === []) {
            return [];
        }

        $totalesPorSesion = [];
        foreach ($ids as $id) {
            $totalesPorSesion[$id] = $this->crearTotalesEsperados();
        }

        // El vínculo por empresa acota el cálculo; lazyById evita cargar todo el kardex de caja en memoria.
        $empresa->movimientosTesoreria()
            ->whereIn('sesion_caja_id', $ids)
            ->select(['id', 'sesion_caja_id', 'sentido', 'importe', 'importe_moneda_base'])
            ->orderBy('id')
            ->lazyById(500)
            ->each(function (MovimientoTesoreria $movimiento) use (&$totalesPorSesion): void {
                $sesionId = (int) $movimiento->sesion_caja_id;
                if (! isset($totalesPorSesion[$sesionId])) {
                    return;
                }

                $this->acumularImporteEsperado($totalesPorSesion[$sesionId], $movimiento);
            });

        return array_map(
            static fn (array $totales): array => [
                'importe_esperado_cierre_actual' => (string) $totales['importe']->toScale(2),
            ],
            $totalesPorSesion,
        );
    }

    /** @param array<string, mixed> $datos */
    public function cerrar(Empresa $empresa, User $usuario, int $sesionId, array $datos): SesionCaja
    {
        $validado = Validator::make($datos, [
            'empresa_id' => ['prohibited'],
            'estado' => ['prohibited'],
            'importe_declarado_cierre' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,37})(?:\.\d{1,2})?$/'],
            'tipo_cambio' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,9})(?:\.\d{1,10})?$/'],
        ])->validate();
        $declarado = BigDecimal::of($validado['importe_declarado_cierre'])->toScale(2, RoundingMode::Unnecessary);
        $tasaCierre = BigDecimal::of($validado['tipo_cambio'])->toScale(10, RoundingMode::Unnecessary);

        return $this->enTransaccion($empresa, $usuario, function (Empresa $bloqueada) use ($usuario, $sesionId, $declarado, $tasaCierre): SesionCaja {
            $sesion = $bloqueada->sesionesCaja()->whereKey($sesionId)->lockForUpdate()->firstOrFail();
            $caja = $bloqueada->cajas()->whereKey($sesion->caja_id)->lockForUpdate()->firstOrFail();
            $this->validarTasa($bloqueada, $caja->moneda, $tasaCierre, 'tipo_cambio');

            if ($sesion->estado === SesionCaja::ESTADO_CERRADA) {
                if (BigDecimal::of((string) $sesion->importe_declarado_cierre)->isEqualTo($declarado)
                    && BigDecimal::of((string) $sesion->tipo_cambio_cierre)->isEqualTo($tasaCierre)) {
                    return $sesion->load(['caja', 'usuarioApertura', 'usuarioCierre']);
                }

                abort(409, 'La sesión de caja ya fue cerrada con otro arqueo.');
            }

            $movimientos = $sesion->movimientos()->orderBy('id')->lockForUpdate()->get();
            $totalesEsperados = $this->crearTotalesEsperados();
            foreach ($movimientos as $movimiento) {
                $this->acumularImporteEsperado($totalesEsperados, $movimiento);
            }
            $esperado = $totalesEsperados['importe'];
            $esperadoBase = $totalesEsperados['importe_moneda_base'];

            if ($esperado->isLessThan('0') || $esperadoBase->isLessThan('0')) {
                throw ValidationException::withMessages(['sesion' => 'La caja no puede cerrarse con un saldo teórico negativo.']);
            }

            $declaradoBase = $declarado->multipliedBy($tasaCierre)->toScale(2, RoundingMode::HalfUp);
            $sesion->forceFill([
                'estado' => SesionCaja::ESTADO_CERRADA,
                'usuario_cierre_id' => $usuario->getKey(),
                'cerrada_at' => now(),
                'importe_esperado_cierre' => (string) $esperado,
                'importe_declarado_cierre' => (string) $declarado,
                'diferencia_cierre' => (string) $declarado->minus($esperado)->toScale(2),
                'tipo_cambio_cierre' => (string) $tasaCierre,
                'importe_esperado_cierre_moneda_base' => (string) $esperadoBase,
                'importe_declarado_cierre_moneda_base' => (string) $declaradoBase,
                'diferencia_cierre_moneda_base' => (string) $declaradoBase->minus($esperadoBase)->toScale(2),
            ])->save();

            return $sesion->load(['caja', 'usuarioApertura', 'usuarioCierre']);
        });
    }

    private function validarTasa(Empresa $empresa, string $moneda, BigDecimal $tasa, string $campo): void
    {
        if (! $tasa->isGreaterThan('0')) {
            throw ValidationException::withMessages([$campo => 'El tipo de cambio debe ser positivo.']);
        }
        if ($moneda === $empresa->codigo_moneda && ! $tasa->isEqualTo('1')) {
            throw ValidationException::withMessages([$campo => 'El tipo de cambio debe ser 1 cuando la moneda coincide con la moneda base.']);
        }
    }

    /** @return array{importe: BigDecimal, importe_moneda_base: BigDecimal} */
    private function crearTotalesEsperados(): array
    {
        return [
            'importe' => BigDecimal::zero()->toScale(2),
            'importe_moneda_base' => BigDecimal::zero()->toScale(2),
        ];
    }

    /** @param array{importe: BigDecimal, importe_moneda_base: BigDecimal} $totales */
    private function acumularImporteEsperado(array &$totales, MovimientoTesoreria $movimiento): void
    {
        $ingreso = $movimiento->sentido === 'ingreso';
        foreach ([
            'importe' => $movimiento->importe,
            'importe_moneda_base' => $movimiento->importe_moneda_base,
        ] as $campo => $valor) {
            $monto = BigDecimal::of((string) $valor)->toScale(2);
            $totales[$campo] = $ingreso
                ? $totales[$campo]->plus($monto)->toScale(2)
                : $totales[$campo]->minus($monto)->toScale(2);
        }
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
        });
    }
}
