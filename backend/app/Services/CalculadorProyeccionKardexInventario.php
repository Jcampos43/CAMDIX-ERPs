<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DomainException;

/**
 * Recalcula una secuencia ya ordenada por fecha efectiva e id de movimiento.
 *
 * No escribe en la base de datos. Las entradas usan el costo histórico guardado,
 * o `costo_entrada_resuelto` cuando el coordinador resolvió un vínculo dinámico
 * (por ejemplo, la entrada de un traslado desde su salida recalculada). Las
 * salidas siempre se valorizan al promedio móvil vigente en el instante efectivo.
 */
final class CalculadorProyeccionKardexInventario
{
    private const ESCALA_CANTIDAD = 6;

    private const ESCALA_COSTO = 10;

    /**
     * @param  list<array{
     *     id:int,
     *     fecha_efectiva:string,
     *     cantidad:string,
     *     cantidad_anterior:string,
     *     cantidad_posterior:string,
     *     costo_unitario:string,
     *     costo_total:string,
     *     costo_promedio_anterior:string,
     *     tipo?:string,
     *     costo_entrada_resuelto?:string
     * }>  $movimientos
     * @return array{
     *     saldo_inicial:array{cantidad:string,costo_promedio:string},
     *     saldo_final:array{cantidad:string,costo_promedio:string,valor:string},
     *     movimientos:list<array<string,mixed>>
     * }
     */
    public function calcular(array $movimientos): array
    {
        if ($movimientos === []) {
            throw new DomainException('Se requiere al menos un movimiento para recalcular el kardex.');
        }

        $ids = [];
        foreach ($movimientos as $movimiento) {
            $id = (int) ($movimiento['id'] ?? 0);
            if ($id < 1 || isset($ids[$id])) {
                throw new DomainException('El kardex contiene un id de movimiento inválido o repetido.');
            }
            $ids[$id] = true;
        }

        $registrados = $movimientos;
        usort($registrados, static fn (array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);
        $primeroRegistrado = $registrados[0];
        $cantidad = $this->decimal($primeroRegistrado['cantidad_anterior'], self::ESCALA_CANTIDAD, 'saldo inicial');
        $costoPromedio = $this->decimal($primeroRegistrado['costo_promedio_anterior'], self::ESCALA_COSTO, 'costo inicial');

        if ($cantidad->isLessThan('0') || $costoPromedio->isLessThan('0')) {
            throw new DomainException('El saldo inicial del kardex no puede ser negativo.');
        }

        $saldoInicial = [
            'cantidad' => (string) $cantidad,
            'costo_promedio' => (string) $costoPromedio,
        ];

        usort($movimientos, fn (array $a, array $b): int => $this->compararOrden($a, $b));

        $proyecciones = [];
        foreach ($movimientos as $movimiento) {
            $id = (int) $movimiento['id'];
            $cantidadMovimiento = $this->decimal($movimiento['cantidad'], self::ESCALA_CANTIDAD, "movimiento {$id}");
            $anteriorRegistrado = $this->decimal($movimiento['cantidad_anterior'], self::ESCALA_CANTIDAD, "movimiento {$id}");
            $posteriorRegistrado = $this->decimal($movimiento['cantidad_posterior'], self::ESCALA_CANTIDAD, "movimiento {$id}");
            $deltaRegistrado = $posteriorRegistrado->minus($anteriorRegistrado);

            if ($cantidadMovimiento->isLessThanOrEqualTo('0') || $deltaRegistrado->isZero()
                || ! $deltaRegistrado->abs()->isEqualTo($cantidadMovimiento)) {
                throw new DomainException("El movimiento {$id} no permite determinar una cantidad y dirección coherentes.");
            }

            $cantidadAnterior = $cantidad;
            $costoAnterior = $costoPromedio;
            $entrada = $deltaRegistrado->isGreaterThan('0');

            if ($entrada) {
                $costoMovimiento = $this->decimal(
                    $movimiento['costo_entrada_resuelto'] ?? $movimiento['costo_unitario'],
                    self::ESCALA_COSTO,
                    "costo de entrada del movimiento {$id}",
                );
                if ($costoMovimiento->isLessThan('0')) {
                    throw new DomainException("El movimiento {$id} tiene costo de entrada negativo.");
                }

                $cantidad = $cantidad->plus($cantidadMovimiento)->toScale(self::ESCALA_CANTIDAD, RoundingMode::Unnecessary);
                $valorAnterior = $cantidadAnterior->multipliedBy($costoAnterior);
                $valorEntrada = $cantidadMovimiento->multipliedBy($costoMovimiento);
                $costoPromedio = $valorAnterior
                    ->plus($valorEntrada)
                    ->dividedBy($cantidad, self::ESCALA_COSTO, RoundingMode::HalfUp);
            } else {
                if ($cantidadMovimiento->isGreaterThan($cantidad)) {
                    throw new DomainException("El movimiento {$id} produciría stock negativo en su fecha efectiva.");
                }

                $costoMovimiento = $costoAnterior;
                $cantidad = $cantidad->minus($cantidadMovimiento)->toScale(self::ESCALA_CANTIDAD, RoundingMode::Unnecessary);
                if ($cantidad->isZero()) {
                    $costoPromedio = BigDecimal::zero()->toScale(self::ESCALA_COSTO);
                }
            }

            $costoTotal = $cantidadMovimiento->multipliedBy($costoMovimiento)->toScale(self::ESCALA_COSTO, RoundingMode::HalfUp);
            $registradoTotal = $this->decimal($movimiento['costo_total'], self::ESCALA_COSTO, "costo total del movimiento {$id}");

            $proyecciones[] = [
                'movimiento_id' => $id,
                'tipo' => $movimiento['tipo'] ?? null,
                'fecha_efectiva' => CarbonImmutable::parse($movimiento['fecha_efectiva'])->utc()->toIso8601String(),
                'sentido' => $entrada ? 'entrada' : 'salida',
                'cantidad' => (string) $cantidadMovimiento,
                'cantidad_anterior' => (string) $cantidadAnterior,
                'cantidad_posterior' => (string) $cantidad,
                'costo_unitario' => (string) $costoMovimiento,
                'costo_total' => (string) $costoTotal,
                'costo_promedio_anterior' => (string) $costoAnterior,
                'costo_promedio_posterior' => (string) $costoPromedio,
                'diferencia_valorizada' => (string) $costoTotal->minus($registradoTotal)->toScale(self::ESCALA_COSTO, RoundingMode::HalfUp),
            ];
        }

        return [
            'saldo_inicial' => $saldoInicial,
            'saldo_final' => [
                'cantidad' => (string) $cantidad,
                'costo_promedio' => (string) $costoPromedio,
                'valor' => (string) $cantidad->multipliedBy($costoPromedio)->toScale(self::ESCALA_COSTO, RoundingMode::HalfUp),
            ],
            'movimientos' => $proyecciones,
        ];
    }

    /**
     * Recalcula en una misma línea temporal varios streams de almacén/producto.
     * Se usa cuando una operación enlaza movimientos de streams distintos, como
     * traslados y devoluciones. El origen de un movimiento enlazado debe haberse
     * proyectado antes según fecha efectiva e id; si no, el replay se rechaza.
     *
     * @param  array<string, list<array<string, mixed>>>  $secuencias
     * @return array{streams:array<string,array{saldo_inicial:array{cantidad:string,costo_promedio:string},saldo_final:array{cantidad:string,costo_promedio:string,valor:string},movimientos:list<array<string,mixed>>}>, movimientos:array<int,array<string,mixed>>}
     */
    public function calcularMultiples(array $secuencias): array
    {
        if ($secuencias === []) {
            throw new DomainException('Se requiere al menos un stream de inventario.');
        }

        $estados = [];
        $eventos = [];
        $ids = [];
        foreach ($secuencias as $clave => $movimientos) {
            if ($movimientos === []) {
                throw new DomainException("El stream {$clave} no contiene movimientos.");
            }

            $porRegistro = $movimientos;
            usort($porRegistro, static fn (array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);
            $primero = $porRegistro[0];
            $cantidad = $this->decimal((string) $primero['cantidad_anterior'], self::ESCALA_CANTIDAD, "saldo inicial {$clave}");
            $costo = $this->decimal((string) $primero['costo_promedio_anterior'], self::ESCALA_COSTO, "costo inicial {$clave}");
            if ($cantidad->isLessThan('0') || $costo->isLessThan('0')) {
                throw new DomainException("El saldo inicial del stream {$clave} es inválido.");
            }
            $estados[$clave] = [
                'cantidad_inicial' => $cantidad,
                'costo_inicial' => $costo,
                'cantidad' => $cantidad,
                'costo' => $costo,
                'movimientos' => [],
            ];

            foreach ($movimientos as $movimiento) {
                $id = (int) ($movimiento['id'] ?? 0);
                if ($id < 1 || isset($ids[$id])) {
                    throw new DomainException('El conjunto contiene un id de movimiento inválido o repetido.');
                }
                $ids[$id] = true;
                $movimiento['_stream'] = (string) $clave;
                $eventos[] = $movimiento;
            }
        }

        usort($eventos, fn (array $a, array $b): int => $this->compararOrden($a, $b));
        $proyectadosPorId = [];
        foreach ($eventos as $movimiento) {
            $id = (int) $movimiento['id'];
            $clave = (string) $movimiento['_stream'];
            $estado = $estados[$clave];
            $cantidadMovimiento = $this->decimal((string) $movimiento['cantidad'], self::ESCALA_CANTIDAD, "movimiento {$id}");
            $anteriorRegistrado = $this->decimal((string) $movimiento['cantidad_anterior'], self::ESCALA_CANTIDAD, "movimiento {$id}");
            $posteriorRegistrado = $this->decimal((string) $movimiento['cantidad_posterior'], self::ESCALA_CANTIDAD, "movimiento {$id}");
            $delta = $posteriorRegistrado->minus($anteriorRegistrado);
            if ($cantidadMovimiento->isLessThanOrEqualTo('0') || $delta->isZero() || ! $delta->abs()->isEqualTo($cantidadMovimiento)) {
                throw new DomainException("El movimiento {$id} tiene cantidad o dirección incoherente.");
            }

            $cantidadAnterior = $estado['cantidad'];
            $costoAnterior = $estado['costo'];
            $entrada = $delta->isGreaterThan('0');
            if ($entrada) {
                $origenId = isset($movimiento['movimiento_origen_id']) ? (int) $movimiento['movimiento_origen_id'] : null;
                if ($origenId !== null) {
                    if (! isset($proyectadosPorId[$origenId])) {
                        throw new DomainException("No se puede resolver costo del movimiento origen {$origenId} antes de la entrada {$id}.");
                    }
                    $costoMovimiento = $this->decimal((string) $proyectadosPorId[$origenId]['costo_unitario'], self::ESCALA_COSTO, "costo enlazado {$id}");
                } else {
                    $costoMovimiento = $this->decimal(
                        (string) ($movimiento['costo_entrada_resuelto'] ?? $movimiento['costo_unitario']),
                        self::ESCALA_COSTO,
                        "costo de entrada {$id}",
                    );
                }
                if ($costoMovimiento->isLessThan('0')) {
                    throw new DomainException("El movimiento {$id} tiene costo de entrada negativo.");
                }
                $cantidadPosterior = $cantidadAnterior->plus($cantidadMovimiento)->toScale(self::ESCALA_CANTIDAD, RoundingMode::Unnecessary);
                $valor = $cantidadAnterior->multipliedBy($costoAnterior)
                    ->plus($cantidadMovimiento->multipliedBy($costoMovimiento));
                $costoPosterior = $valor->dividedBy($cantidadPosterior, self::ESCALA_COSTO, RoundingMode::HalfUp);
            } else {
                if ($cantidadMovimiento->isGreaterThan($cantidadAnterior)) {
                    throw new DomainException("El movimiento {$id} produciría stock negativo en su fecha efectiva.");
                }
                $costoMovimiento = $costoAnterior;
                $cantidadPosterior = $cantidadAnterior->minus($cantidadMovimiento)->toScale(self::ESCALA_CANTIDAD, RoundingMode::Unnecessary);
                $costoPosterior = $cantidadPosterior->isZero() ? BigDecimal::zero()->toScale(self::ESCALA_COSTO) : $costoAnterior;
            }

            $costoTotal = $cantidadMovimiento->multipliedBy($costoMovimiento)->toScale(self::ESCALA_COSTO, RoundingMode::HalfUp);
            $registrado = $this->decimal((string) $movimiento['costo_total'], self::ESCALA_COSTO, "costo registrado {$id}");
            $proyeccion = [
                'movimiento_id' => $id,
                'tipo' => $movimiento['tipo'] ?? null,
                'fecha_efectiva' => CarbonImmutable::parse((string) $movimiento['fecha_efectiva'])->utc()->toIso8601String(),
                'sentido' => $entrada ? 'entrada' : 'salida',
                'cantidad' => (string) $cantidadMovimiento,
                'cantidad_anterior' => (string) $cantidadAnterior,
                'cantidad_posterior' => (string) $cantidadPosterior,
                'costo_unitario' => (string) $costoMovimiento,
                'costo_total' => (string) $costoTotal,
                'costo_promedio_anterior' => (string) $costoAnterior,
                'costo_promedio_posterior' => (string) $costoPosterior,
                'diferencia_valorizada' => (string) $costoTotal->minus($registrado)->toScale(self::ESCALA_COSTO, RoundingMode::HalfUp),
                'stream' => $clave,
            ];
            $estados[$clave]['cantidad'] = $cantidadPosterior;
            $estados[$clave]['costo'] = $costoPosterior;
            $estados[$clave]['movimientos'][] = $proyeccion;
            $proyectadosPorId[$id] = $proyeccion;
        }

        $resultadoStreams = [];
        foreach ($estados as $clave => $estado) {
            $resultadoStreams[$clave] = [
                'saldo_inicial' => [
                    'cantidad' => (string) $estado['cantidad_inicial'],
                    'costo_promedio' => (string) $estado['costo_inicial'],
                ],
                'saldo_final' => [
                    'cantidad' => (string) $estado['cantidad'],
                    'costo_promedio' => (string) $estado['costo'],
                    'valor' => (string) $estado['cantidad']->multipliedBy($estado['costo'])->toScale(self::ESCALA_COSTO, RoundingMode::HalfUp),
                ],
                'movimientos' => $estado['movimientos'],
            ];
        }

        return ['streams' => $resultadoStreams, 'movimientos' => $proyectadosPorId];
    }

    private function compararOrden(array $a, array $b): int
    {
        $fechaA = CarbonImmutable::parse($a['fecha_efectiva'])->utc();
        $fechaB = CarbonImmutable::parse($b['fecha_efectiva'])->utc();
        $comparacionFecha = [$fechaA->getTimestamp(), (int) $fechaA->format('u')]
            <=> [$fechaB->getTimestamp(), (int) $fechaB->format('u')];

        return $comparacionFecha !== 0 ? $comparacionFecha : ((int) $a['id'] <=> (int) $b['id']);
    }

    private function decimal(string $valor, int $escala, string $campo): BigDecimal
    {
        try {
            return BigDecimal::of($valor)->toScale($escala, RoundingMode::Unnecessary);
        } catch (\Throwable $exception) {
            throw new DomainException("El {$campo} tiene un decimal inválido o excede su precisión.", previous: $exception);
        }
    }
}
