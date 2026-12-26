<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\CierreInventarioService;
use App\Services\InventarioRecalculoService;
use App\Services\InventarioService;
use App\Services\VersionKardexInventarioQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InventarioRecalculoServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 98500000000;

    public function test_simula_y_aplica_una_version_sin_modificar_movimientos_y_es_idempotente(): void
    {
        [$usuario, $empresa, $almacen, $producto] = $this->prepararEmpresaConArticulo('REPLAY-A');
        $saldo = $this->registrarEntradaInicial($empresa, $usuario, $almacen->id, $producto->id, '10', '5', '2026-12-01 09:00:00');
        $entradaPosterior = $this->registrarEntrada($empresa, $usuario, $almacen->id, $producto->id, '10', '20', '2026-12-10 09:00:00');
        $objetivo = $this->registrarEntrada($empresa, $usuario, $almacen->id, $producto->id, '10', '10', '2026-12-25 09:00:00');
        $salida = app(InventarioService::class)->registrarSalida($empresa, $usuario, [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10',
        ]);
        $this->fijarFecha($salida, '2026-12-20 09:00:00');

        $idObjetivo = (int) $objetivo->movimientos()->firstOrFail()->id;
        $original = DB::table('movimientos_inventario')->where('id', $idObjetivo)->first();
        $servicio = app(InventarioRecalculoService::class);
        $datos = [
            'operacion_inventario_id' => (int) $objetivo->id,
            'fecha_efectiva' => '2026-12-05 09:00:00',
            'motivo' => 'Reordenamiento por fecha documentada.',
            'clave_idempotencia' => '9df6b89a-ef15-4bf7-82cb-bff2001c0001',
        ];

        $simulacion = $servicio->simular($empresa, $usuario, $datos);
        $this->assertSame('11.6666666667', $simulacion['movimientos'][3]['costo_unitario']);
        $this->assertDatabaseCount('recalculos_inventario', 0);
        $this->assertDatabaseCount('proyecciones_inventario_actuales', 0);

        $aplicado = $servicio->aplicar($empresa, $usuario, [...$datos, 'hash_proyeccion' => $simulacion['hash_proyeccion']]);
        $repetido = $servicio->aplicar($empresa, $usuario, [...$datos, 'hash_proyeccion' => $simulacion['hash_proyeccion']]);

        $this->assertFalse($aplicado['idempotente']);
        $this->assertTrue($repetido['idempotente']);
        $this->assertSame(1, $aplicado['recalculo']->version);
        $this->assertDatabaseCount('recalculos_inventario', 1);
        $this->assertDatabaseCount('recalculo_inventario_detalles', 4);
        $this->assertDatabaseHas('proyecciones_inventario_actuales', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'recalculo_id' => $aplicado['recalculo']->id,
            'cantidad' => '20.000000',
        ]);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '20.0000',
            'costo_promedio' => '11.6666666667',
        ]);
        $this->assertSame($original->cantidad_posterior, DB::table('movimientos_inventario')->where('id', $idObjetivo)->value('cantidad_posterior'));
        $this->assertSame($original->costo_unitario, DB::table('movimientos_inventario')->where('id', $idObjetivo)->value('costo_unitario'));
        $this->assertSame('2026-12-25 09:00:00', DB::table('operaciones_inventario')->where('id', $objetivo->id)->value('fecha_efectiva'));

        // A documented target date can be changed without mutating that original field.
        $this->assertDatabaseHas('recalculo_inventario_detalles', [
            'empresa_id' => $empresa->id,
            'recalculo_id' => $aplicado['recalculo']->id,
            'movimiento_id' => $idObjetivo,
            'fecha_efectiva' => '2026-12-05 14:00:00',
        ]);
        $detalleActual = DB::table('movimientos_inventario as mi')
            ->join('operaciones_inventario as oi', fn ($join) => $join->on('oi.empresa_id', '=', 'mi.empresa_id')->on('oi.id', '=', 'mi.operacion_id'))
            ->where('mi.empresa_id', $empresa->id)
            ->where('mi.id', $idObjetivo)
            ->select('mi.id');
        app(VersionKardexInventarioQuery::class)->agregarVersionActual($detalleActual, 'mi', 'oi');
        $this->assertSame('2026-12-05 14:00:00', (string) $detalleActual->first()->version_kardex_fecha_efectiva);
        $this->assertNotSame($entradaPosterior->id, $objetivo->id);
        $this->assertNotSame($saldo->id, $objetivo->id);

        $nuevaSimulacion = $servicio->simular($empresa, $usuario, [
            ...$datos,
            'fecha_efectiva' => '2026-12-08 09:00:00',
            'clave_idempotencia' => '9df6b89a-ef15-4bf7-82cb-bff2001c0007',
        ]);
        $this->assertSame('2026-12-05 14:00:00', $nuevaSimulacion['fecha_efectiva_anterior']);

        $cierre = app(CierreInventarioService::class)
            ->cerrar($empresa, $usuario, '2026-12-01', '2026-12-15')['cierre'];
        $this->assertDatabaseHas('cierres_inventario_detalles', [
            'cierre_id' => $cierre->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '30.000000',
            'costo_promedio' => '11.6666666667',
            'costo_total' => '350.0000000010',
        ]);
    }

    public function test_no_aplica_una_simulacion_cuyo_hash_quedo_obsoleto(): void
    {
        [$usuario, $empresa, $almacen, $producto] = $this->prepararEmpresaConArticulo('REPLAY-B');
        $this->registrarEntradaInicial($empresa, $usuario, $almacen->id, $producto->id, '4', '2', '2026-12-01 09:00:00');
        $objetivo = $this->registrarEntrada($empresa, $usuario, $almacen->id, $producto->id, '2', '3', '2026-12-10 09:00:00');
        $datos = [
            'operacion_inventario_id' => (int) $objetivo->id,
            'fecha_efectiva' => '2026-12-05 09:00:00',
            'motivo' => 'Ajuste de orden efectivo.',
            'clave_idempotencia' => '9df6b89a-ef15-4bf7-82cb-bff2001c0002',
        ];
        $servicio = app(InventarioRecalculoService::class);
        $simulacion = $servicio->simular($empresa, $usuario, $datos);
        $this->registrarEntrada($empresa, $usuario, $almacen->id, $producto->id, '1', '9', '2026-12-11 09:00:00');

        try {
            $servicio->aplicar($empresa, $usuario, [...$datos, 'hash_proyeccion' => $simulacion['hash_proyeccion']]);
            $this->fail('Debe rechazarse una simulación obsoleta.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertDatabaseCount('recalculos_inventario', 0);
        $this->assertDatabaseCount('recalculo_inventario_detalles', 0);
    }

    public function test_un_periodo_cerrado_en_fecha_original_no_se_elude_moviendo_la_operacion(): void
    {
        [$usuario, $empresa, $almacen, $producto] = $this->prepararEmpresaConArticulo('REPLAY-C');
        $objetivo = $this->registrarEntradaInicial($empresa, $usuario, $almacen->id, $producto->id, '2', '5', '2026-12-10 09:00:00');
        DB::table('cierres_inventario')->insert([
            'empresa_id' => $empresa->id,
            'periodo_inicio' => '2026-12-01',
            'periodo_fin' => '2026-12-15',
            'version' => 1,
            'estado' => 'cerrado',
            'cerrado_at' => now(),
            'snapshot_sha256' => hash('sha256', 'prueba cierre'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(InventarioRecalculoService::class)->simular($empresa, $usuario, [
                'operacion_inventario_id' => (int) $objetivo->id,
                'fecha_efectiva' => '2026-12-20 09:00:00',
                'motivo' => 'Cambio a un periodo abierto.',
                'clave_idempotencia' => '9df6b89a-ef15-4bf7-82cb-bff2001c0003',
            ]);
            $this->fail('No debe permitir sacar una operación de un periodo que estaba cerrado.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('recalculos_inventario', 0);
    }

    public function test_rechaza_venta_reproyectada_despues_del_vencimiento_del_lote_asignado(): void
    {
        [$usuario, $empresa, $almacen, $producto] = $this->prepararEmpresaConArticulo('REPLAY-VENCE');
        $producto->forceFill(['controla_lotes' => true, 'controla_vencimientos' => true])->save();
        $inicial = app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '5',
            'costo_unitario' => '2',
            'lotes' => [[
                'codigo_lote' => 'LOTE-REPLAY-VENCE',
                'cantidad' => '5',
                'fecha_vencimiento' => '2027-01-10',
            ]],
        ]);
        $this->fijarFecha($inicial, '2026-12-26 09:00:00');
        $salida = app(InventarioService::class)->registrarSalida($empresa, $usuario, [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
        ]);
        $this->fijarFecha($salida, '2027-01-05 09:00:00');

        try {
            app(InventarioRecalculoService::class)->simular($empresa, $usuario, [
                'operacion_inventario_id' => (int) $salida->id,
                'fecha_efectiva' => '2027-01-11 09:00:00',
                'motivo' => 'Mover salida después de vencimiento para validar lote.',
                'clave_idempotencia' => '9df6b89a-ef15-4bf7-82cb-bff2001c0007',
            ]);
            $this->fail('No debe permitir vender un lote vencido al nuevo corte efectivo.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertDatabaseCount('recalculos_inventario', 0);
        $this->assertDatabaseCount('proyecciones_inventario_actuales', 0);
    }

    public function test_replay_de_traslado_resuelve_el_costo_de_entrada_desde_la_salida_proyectada(): void
    {
        [$usuario, $empresa, $origen, $producto] = $this->prepararEmpresaConArticulo('REPLAY-D');
        $destino = $empresa->almacenes()->create(['codigo' => 'REPLAY-D2', 'nombre' => 'Destino', 'activo' => true]);
        $this->registrarEntradaInicial($empresa, $usuario, $origen->id, $producto->id, '10', '5', '2026-12-01 09:00:00');
        $objetivo = $this->registrarEntrada($empresa, $usuario, $origen->id, $producto->id, '10', '10', '2026-12-25 09:00:00');
        $this->registrarEntrada($empresa, $usuario, $origen->id, $producto->id, '10', '20', '2026-12-10 09:00:00');
        $traslado = app(InventarioService::class)->transferir($empresa, $usuario, [
            'almacen_origen_id' => $origen->id,
            'almacen_destino_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '4',
            'clave_idempotencia' => '9df6b89a-ef15-4bf7-82cb-bff2001c0004',
        ]);
        $this->fijarFecha($traslado['operacion'], '2026-12-27 09:00:00');

        $resultado = app(InventarioRecalculoService::class)->simular($empresa, $usuario, [
            'operacion_inventario_id' => (int) $objetivo->id,
            'fecha_efectiva' => '2026-12-05 09:00:00',
            'motivo' => 'Reordenamiento de entrada de origen.',
            'clave_idempotencia' => '9df6b89a-ef15-4bf7-82cb-bff2001c0005',
        ]);

        $salida = $traslado['operacion']->movimientos->firstWhere('tipo', 'transferencia_salida');
        $entrada = $traslado['operacion']->movimientos->firstWhere('tipo', 'transferencia_entrada');
        $this->assertNotNull($salida);
        $this->assertNotNull($entrada);
        $proyectadaSalida = collect($resultado['movimientos'])->firstWhere('movimiento_id', $salida->id);
        $proyectadaEntrada = collect($resultado['movimientos'])->firstWhere('movimiento_id', $entrada->id);
        $this->assertNotNull($proyectadaSalida);
        $this->assertNotNull($proyectadaEntrada);
        $this->assertSame($proyectadaSalida['costo_unitario'], $proyectadaEntrada['costo_unitario']);
        $this->assertCount(2, $resultado['saldos_por_stream']);
    }

    public function test_falla_de_escritura_revierte_cabecera_detalles_y_punteros(): void
    {
        [$usuario, $empresa, $almacen, $producto] = $this->prepararEmpresaConArticulo('REPLAY-E');
        $objetivo = $this->registrarEntradaInicial($empresa, $usuario, $almacen->id, $producto->id, '2', '5', '2026-12-05 09:00:00');
        $datos = [
            'operacion_inventario_id' => (int) $objetivo->id,
            'fecha_efectiva' => '2026-12-06 09:00:00',
            'motivo' => 'Control de reversión transaccional.',
            'clave_idempotencia' => '9df6b89a-ef15-4bf7-82cb-bff2001c0006',
        ];
        $servicio = app(InventarioRecalculoService::class);
        $simulacion = $servicio->simular($empresa, $usuario, $datos);
        DB::unprepared("CREATE TRIGGER fallar_detalle_replay BEFORE INSERT ON recalculo_inventario_detalles BEGIN SELECT RAISE(ABORT, 'fallo de prueba'); END");

        try {
            $servicio->aplicar($empresa, $usuario, [...$datos, 'hash_proyeccion' => $simulacion['hash_proyeccion']]);
            $this->fail('La escritura de detalle debe fallar por el trigger de prueba.');
        } catch (\Throwable) {
            $this->assertDatabaseCount('recalculos_inventario', 0);
            $this->assertDatabaseCount('recalculo_inventario_detalles', 0);
            $this->assertDatabaseCount('proyecciones_inventario_actuales', 0);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS fallar_detalle_replay');
        }
    }

    public function test_replay_bloquea_un_producto_con_lotes_sin_asignaciones_historicas(): void
    {
        [$usuario, $empresa, $almacen, $producto] = $this->prepararEmpresaConArticulo('REPLAY-LOT');
        $operacion = $this->registrarEntradaInicial($empresa, $usuario, $almacen->id, $producto->id, '3', '4', '2026-12-05 09:00:00');
        DB::table('productos')->where('id', $producto->id)->update(['controla_lotes' => true]);

        try {
            app(InventarioRecalculoService::class)->simular($empresa, $usuario, [
                'operacion_inventario_id' => (int) $operacion->id,
                'fecha_efectiva' => '2026-12-06 09:00:00',
                'motivo' => 'Verificar trazabilidad de lotes.',
                'clave_idempotencia' => '9df6b89a-ef15-4bf7-82cb-bff2001c0008',
            ]);
            $this->fail('No debe inventar asignaciones para un movimiento histórico sin lotes registrados.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('recalculos_inventario', 0);
    }

    public function test_replay_bloquea_una_serie_si_su_salida_quedaria_antes_de_su_entrada(): void
    {
        [$usuario, $empresa, $almacen, $producto] = $this->prepararEmpresaConArticulo('REPLAY-SER');
        DB::table('productos')->where('id', $producto->id)->update(['controla_series' => true]);
        $inventario = app(InventarioService::class);
        $saldo = $inventario->registrarSaldoInicial($empresa, $usuario, [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'costo_unitario' => '5',
            'series' => ['SERIE-BASE'],
        ]);
        $this->fijarFecha($saldo, '2026-12-01 09:00:00');
        $entrada = $inventario->registrarEntrada($empresa, $usuario, [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'costo_unitario' => '10',
            'series' => ['SERIE-OBJETIVO'],
        ]);
        $this->fijarFecha($entrada, '2026-12-10 09:00:00');
        $serieObjetivoId = (int) DB::table('inventario_series')->where('empresa_id', $empresa->id)->where('numero_serie', 'SERIE-OBJETIVO')->value('id');
        $salida = $inventario->registrarSalida($empresa, $usuario, [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'asignaciones_series' => [['serie_id' => $serieObjetivoId]],
        ]);
        $this->fijarFecha($salida, '2026-12-20 09:00:00');

        try {
            app(InventarioRecalculoService::class)->simular($empresa, $usuario, [
                'operacion_inventario_id' => (int) $entrada->id,
                'fecha_efectiva' => '2026-12-25 09:00:00',
                'motivo' => 'La salida precedería el alta de la serie.',
                'clave_idempotencia' => '9df6b89a-ef15-4bf7-82cb-bff2001c0009',
            ]);
            $this->fail('La salida no puede consumir una serie antes de su entrada histórica.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('recalculos_inventario', 0);
    }

    /** @return array{User,Empresa,object,object} */
    private function prepararEmpresaConArticulo(string $sufijo): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa '.$sufijo,
            'numero_documento' => (string) $this->documento++,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        $unidad = $empresa->unidadesMedida()->create(['codigo' => 'UND', 'descripcion' => 'Unidad', 'simbolo' => 'und', 'activo' => true]);
        $almacen = $empresa->almacenes()->create(['codigo' => $sufijo, 'nombre' => 'Almacén '.$sufijo, 'activo' => true]);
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

    private function registrarEntradaInicial(Empresa $empresa, User $usuario, int $almacenId, int $productoId, string $cantidad, string $costo, string $fecha): object
    {
        $operacion = app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
            'almacen_id' => $almacenId, 'producto_id' => $productoId, 'cantidad' => $cantidad, 'costo_unitario' => $costo,
        ]);
        $this->fijarFecha($operacion, $fecha);

        return $operacion;
    }

    private function registrarEntrada(Empresa $empresa, User $usuario, int $almacenId, int $productoId, string $cantidad, string $costo, string $fecha): object
    {
        $operacion = app(InventarioService::class)->registrarEntrada($empresa, $usuario, [
            'almacen_id' => $almacenId, 'producto_id' => $productoId, 'cantidad' => $cantidad, 'costo_unitario' => $costo,
        ]);
        $this->fijarFecha($operacion, $fecha);

        return $operacion;
    }

    private function fijarFecha(object $operacion, string $fecha): void
    {
        DB::table('operaciones_inventario')->where('id', $operacion->id)->update(['fecha_efectiva' => $fecha]);
    }
}
