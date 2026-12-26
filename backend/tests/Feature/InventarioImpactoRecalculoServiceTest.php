<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\Empresa;
use App\Models\InventarioLote;
use App\Models\Producto;
use App\Models\User;
use App\Services\InventarioImpactoRecalculoService;
use App\Services\InventarioService;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventarioImpactoRecalculoServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 94100000000;

    public function test_identifica_movimientos_y_operaciones_solo_dentro_de_la_empresa_recibida(): void
    {
        [$usuarioA, $empresaA, $almacenA, $productoA] = $this->prepararEmpresaConArticulo('IMPACTO-A');
        [$usuarioB, $empresaB, $almacenB, $productoB] = $this->prepararEmpresaConArticulo('IMPACTO-B');
        $productoA->forceFill(['controla_lotes' => true, 'controla_vencimientos' => true])->save();
        $productoB->forceFill(['controla_series' => true])->save();

        $movimientoA = app(InventarioService::class)->registrarSaldoInicial($empresaA, $usuarioA, [
            'almacen_id' => $almacenA->id,
            'producto_id' => $productoA->id,
            'cantidad' => '4',
            'costo_unitario' => '2.50',
            'lotes' => [['codigo_lote' => 'LOTE-IMPACTO-A', 'cantidad' => '4', 'fecha_vencimiento' => '2099-01-01']],
        ])->movimientos()->firstOrFail();

        $movimientoB = app(InventarioService::class)->registrarSaldoInicial($empresaB, $usuarioB, [
            'almacen_id' => $almacenB->id,
            'producto_id' => $productoB->id,
            'cantidad' => '1',
            'costo_unitario' => '7.00',
            'series' => ['SERIE-IMPACTO-B'],
        ])->movimientos()->firstOrFail();

        $impacto = app(InventarioImpactoRecalculoService::class)->identificar(
            $empresaA,
            [(string) $movimientoB->id, $movimientoA->id, $movimientoA->id, 999999999, 'invalido'],
        );

        $this->assertSame((int) $empresaA->id, $impacto['empresa_id']);
        $this->assertSame([(int) $movimientoA->id], array_column($impacto['movimientos'], 'id'));
        $this->assertSame([(int) $movimientoA->operacion_id], $impacto['operacion_ids']);
        $this->assertSame(0, array_sum(array_map('count', $impacto['documentos'])));
        $this->assertSame([], $impacto['snapshots']['consumos_produccion']);
        $this->assertSame([], $impacto['snapshots']['mermas_produccion']);
        $this->assertCount(1, $impacto['asignaciones_fisicas']['lotes']);
        $this->assertSame((int) $movimientoA->id, $impacto['asignaciones_fisicas']['lotes'][0]['movimiento_id']);
        $this->assertSame('LOTE-IMPACTO-A', InventarioLote::query()->findOrFail($impacto['asignaciones_fisicas']['lotes'][0]['lote_id'])->codigo_lote);
        $this->assertNotContains((int) $movimientoB->id, array_column($impacto['movimientos'], 'id'));

        $impactoEmpresaB = app(InventarioImpactoRecalculoService::class)->identificar($empresaB, [(int) $movimientoB->id]);
        $this->assertCount(1, $impactoEmpresaB['asignaciones_fisicas']['series']);
        $this->assertSame((int) $movimientoB->id, $impactoEmpresaB['asignaciones_fisicas']['series'][0]['movimiento_id']);
    }

    public function test_ignora_lista_vacia_y_ids_que_no_pertenecen_a_la_empresa(): void
    {
        [, $empresa] = $this->prepararEmpresa('IMPACTO-C');

        $impacto = app(InventarioImpactoRecalculoService::class)->identificar($empresa, [0, -1, 'abc', 88888888]);

        $this->assertSame([], $impacto['movimientos']);
        $this->assertSame([], $impacto['operacion_ids']);
        $this->assertSame(0, array_sum(array_map('count', $impacto['documentos'])));
        $this->assertSame(4, count($impacto['impactos_no_automaticos']));
    }

    /** @return array{User, Empresa, Almacen, Producto} */
    private function prepararEmpresaConArticulo(string $sufijo): array
    {
        [$usuario, $empresa] = $this->prepararEmpresa($sufijo);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND',
            'descripcion' => 'Unidad',
            'simbolo' => 'und',
            'activo' => true,
        ]);
        $almacen = $empresa->almacenes()->create([
            'codigo' => $sufijo,
            'nombre' => 'Almacen '.$sufijo,
            'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'P-'.$sufijo,
            'nombre' => 'Producto '.$sufijo,
            'tipo' => 'producto',
            'precio_venta' => '1.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);

        return [$usuario, $empresa, $almacen, $producto];
    }

    /** @return array{User, Empresa} */
    private function prepararEmpresa(string $sufijo): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa '.$sufijo,
            'numero_documento' => (string) $this->documento++,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        return [$usuario, $empresa];
    }
}
