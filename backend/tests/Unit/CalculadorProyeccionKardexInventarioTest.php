<?php

namespace Tests\Unit;

use App\Services\CalculadorProyeccionKardexInventario;
use DomainException;
use PHPUnit\Framework\TestCase;

class CalculadorProyeccionKardexInventarioTest extends TestCase
{
    public function test_recalcula_promedio_ponderado_y_valoriza_salidas_con_el_promedio_vigente(): void
    {
        $resultado = (new CalculadorProyeccionKardexInventario)->calcular([
            $this->movimiento(1, '2026-12-01T09:00:00Z', '10', '0', '10', '10'),
            $this->movimiento(2, '2026-12-02T09:00:00Z', '10', '10', '20', '20'),
            $this->movimiento(3, '2026-12-03T09:00:00Z', '5', '20', '15', '0'),
        ]);

        $this->assertSame('15.000000', $resultado['saldo_final']['cantidad']);
        $this->assertSame('15.0000000000', $resultado['saldo_final']['costo_promedio']);
        $this->assertSame('75.0000000000', $resultado['movimientos'][2]['costo_total']);
        $this->assertSame('15.0000000000', $resultado['movimientos'][2]['costo_unitario']);
    }

    public function test_orden_determinista_usa_fecha_efectiva_y_id_como_desempate(): void
    {
        $resultado = (new CalculadorProyeccionKardexInventario)->calcular([
            $this->movimiento(2, '2026-12-02T09:00:00Z', '5', '5', '0', '0'),
            $this->movimiento(1, '2026-12-01T09:00:00Z', '5', '0', '5', '10'),
            $this->movimiento(4, '2026-12-03T09:00:00Z', '2', '10', '12', '20'),
            $this->movimiento(3, '2026-12-03T09:00:00Z', '1', '10', '11', '20'),
        ]);

        $this->assertSame([1, 2, 3, 4], array_column($resultado['movimientos'], 'movimiento_id'));
        $this->assertSame('20.0000000000', $resultado['saldo_final']['costo_promedio']);
    }

    public function test_rechaza_stock_negativo_en_cualquier_punto_de_la_secuencia(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('produciría stock negativo');

        (new CalculadorProyeccionKardexInventario)->calcular([
            $this->movimiento(1, '2026-12-02T09:00:00Z', '5', '0', '5', '10'),
            $this->movimiento(2, '2026-12-01T09:00:00Z', '5', '5', '0', '0'),
        ]);
    }

    public function test_recalcula_salida_antes_de_una_entrada_y_detecta_stock_negativo_tras_reorden(): void
    {
        $this->expectException(DomainException::class);

        (new CalculadorProyeccionKardexInventario)->calcular([
            $this->movimiento(1, '2026-12-02T09:00:00Z', '10', '0', '10', '10'),
            $this->movimiento(2, '2026-12-01T09:00:00Z', '8', '10', '2', '0'),
        ]);
    }

    public function test_resuelve_costos_de_entrada_vinculados_sin_alterar_el_movimiento_original(): void
    {
        $entrada = $this->movimiento(2, '2026-12-02T09:00:00Z', '4', '10', '14', '10');
        $entrada['costo_entrada_resuelto'] = '12.0000000000';
        $resultado = (new CalculadorProyeccionKardexInventario)->calcular([
            $this->movimiento(1, '2026-12-01T09:00:00Z', '10', '0', '10', '10'),
            $entrada,
        ]);

        $this->assertSame('12.0000000000', $resultado['movimientos'][1]['costo_unitario']);
        $this->assertSame('10', $entrada['costo_unitario']);
        $this->assertSame('10.5714285714', $resultado['saldo_final']['costo_promedio']);
    }

    public function test_rechaza_movimiento_cuya_cantidad_no_coincide_con_sus_snapshots(): void
    {
        $movimiento = $this->movimiento(1, '2026-12-01T09:00:00Z', '2', '0', '3', '10');
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('no permite determinar');

        (new CalculadorProyeccionKardexInventario)->calcular([$movimiento]);
    }

    private function movimiento(int $id, string $fecha, string $cantidad, string $anterior, string $posterior, string $costo): array
    {
        $entrada = bccomp($posterior, $anterior, 6) > 0;
        $costoTotal = bcmul($cantidad, $costo, 10);

        return [
            'id' => $id,
            'fecha_efectiva' => $fecha,
            'cantidad' => $cantidad,
            'cantidad_anterior' => $anterior,
            'cantidad_posterior' => $posterior,
            'costo_unitario' => $costo,
            'costo_total' => $costoTotal,
            'costo_promedio_anterior' => '10.0000000000',
            'tipo' => $entrada ? 'entrada' : 'salida',
        ];
    }
}
