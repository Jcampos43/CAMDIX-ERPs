<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InventarioReservasTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    private int $documento = 94600000000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registrar = app(PermissionRegistrar::class);
        $this->registrar->setPermissionsTeamId(null);
    }

    protected function tearDown(): void
    {
        $this->registrar->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_reserva_explicita_es_idempotente_reduce_disponible_y_no_cambia_stock_ni_kardex(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'RESERVA');
        $this->registrarSaldo($token, $producto->id, $almacen->id, '10');
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '5');

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();
        $this->assertDatabaseCount('inventario_reservas', 0);

        $payload = ['almacen_id' => $almacen->id, 'cantidad' => '4.000001', 'clave_idempotencia' => 'reserva-explicita-01'];
        $ruta = '/api/ventas/'.$pedido['id'].'/detalles/'.$pedido['detalle_id'].'/reservas';
        $this->solicitudConToken($token)->postJson($ruta, $payload)
            ->assertCreated()->assertJsonPath('reserva.cantidad_reservada', '4.000001');
        $this->solicitudConToken($token)->postJson($ruta, $payload)
            ->assertOk()->assertJsonPath('repetida', true);
        $this->solicitudConToken($token)->postJson($ruta, array_merge($payload, ['cantidad' => '3']))
            ->assertStatus(409);

        $this->assertDatabaseCount('inventario_reservas', 1);
        $this->assertDatabaseCount('inventario_reserva_eventos', 1);
        $this->assertDatabaseCount('movimientos_inventario', 1);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10.0000',
        ]);

        $this->solicitudConToken($token)->getJson('/api/ventas/'.$pedido['id'].'/reservas')
            ->assertOk()
            ->assertJsonPath('reservas.data.0.almacen_nombre', $almacen->nombre)
            ->assertJsonPath('reservas.data.0.cantidad_disponible', '5.999999')
            ->assertJsonPath('disponibilidades.0.cantidad_disponible', '5.999999');
    }

    public function test_reservas_genericas_siguen_operativas_si_falta_el_esquema_de_asignaciones_fisicas(): void
    {
        Schema::dropIfExists('inventario_reserva_evento_asignaciones');
        Schema::dropIfExists('inventario_reserva_asignaciones');

        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'RESERVA-LEGADA');
        $this->registrarSaldo($token, $producto->id, $almacen->id, '5');
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '3');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();
        $ruta = '/api/ventas/'.$pedido['id'].'/detalles/'.$pedido['detalle_id'].'/reservas';

        $this->solicitudConToken($token)->postJson($ruta, [
            'almacen_id' => $almacen->id,
            'cantidad' => '2',
            'clave_idempotencia' => 'reserva-sin-esquema-fisico',
        ])->assertCreated();
        $this->solicitudConToken($token)->getJson('/api/ventas/'.$pedido['id'].'/reservas')->assertOk();

        $reserva = DB::table('inventario_reservas')->first();
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/reservas/'.$reserva->id.'/liberar', [
            'cantidad' => '1',
            'motivo' => 'Liberación compatible',
            'clave_idempotencia' => 'liberar-sin-esquema-fisico',
        ])->assertOk()->assertJsonPath('reserva.cantidad_liberada', '1.000000');
    }

    public function test_reservas_trazables_fallan_cerradas_si_falta_el_esquema_de_asignaciones(): void
    {
        Schema::dropIfExists('inventario_reserva_evento_asignaciones');
        Schema::dropIfExists('inventario_reserva_asignaciones');

        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'RESERVA-TRAZA-PENDIENTE');
        $producto->forceFill(['controla_lotes' => true, 'controla_vencimientos' => true])->save();
        $this->registrarSaldoConLotes($token, $producto->id, $almacen->id, '2', [
            ['codigo_lote' => 'LOTE-ESQUEMA-PENDIENTE', 'cantidad' => '2', 'fecha_vencimiento' => now()->addMonths(4)->toDateString()],
        ]);
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '2');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();

        $this->solicitudConToken($token)->postJson(
            '/api/ventas/'.$pedido['id'].'/detalles/'.$pedido['detalle_id'].'/reservas',
            ['almacen_id' => $almacen->id, 'cantidad' => '1', 'clave_idempotencia' => 'reserva-trazable-sin-esquema'],
        )->assertStatus(503);
        $this->assertDatabaseCount('inventario_reservas', 0);
    }

    public function test_esquema_parcial_de_asignaciones_fisicas_falla_cerrado_sin_liberar_reservas(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'RESERVA-ESQUEMA-PARCIAL');
        $this->registrarSaldo($token, $producto->id, $almacen->id, '5');
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '3');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();
        $rutaReservar = '/api/ventas/'.$pedido['id'].'/detalles/'.$pedido['detalle_id'].'/reservas';
        $this->solicitudConToken($token)->postJson($rutaReservar, [
            'almacen_id' => $almacen->id,
            'cantidad' => '2',
            'clave_idempotencia' => 'reserva-esquema-parcial',
        ])->assertCreated();

        $reserva = DB::table('inventario_reservas')->first();
        Schema::drop('inventario_reserva_evento_asignaciones');

        $this->solicitudConToken($token)->getJson('/api/ventas/'.$pedido['id'].'/reservas')->assertStatus(503);
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/reservas/'.$reserva->id.'/liberar', [
            'cantidad' => '1',
            'motivo' => 'No liberar con esquema incompleto',
            'clave_idempotencia' => 'liberar-esquema-parcial',
        ])->assertStatus(503);
        $this->assertDatabaseHas('inventario_reservas', ['id' => $reserva->id, 'cantidad_liberada' => '0.000000']);
    }

    public function test_salida_manual_respeta_reservas_y_liberacion_parcial_o_total_es_transaccional(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'SALIDA');
        $destino = $empresa->almacenes()->create(['codigo' => 'SALIDA-DESTINO', 'nombre' => 'Destino', 'activo' => true]);
        $this->registrarSaldo($token, $producto->id, $almacen->id, '10');
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '5');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();
        $reserva = $this->reservar($token, $pedido, $almacen->id, '5', 'salida-reserva');

        $this->solicitudConToken($token)->postJson('/api/inventario/salidas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '6',
        ])->assertStatus(409);
        $this->solicitudConToken($token)->postJson('/api/inventario/transferencias', [
            'almacen_origen_id' => $almacen->id,
            'almacen_destino_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '6',
            'clave_idempotencia' => '0eeaf7ea-4e70-48bb-8ab4-6d99efc1a519',
        ])->assertStatus(409);
        $this->assertDatabaseCount('movimientos_inventario', 1);

        $liberar = '/api/ventas/'.$pedido['id'].'/reservas/'.$reserva['id'].'/liberar';
        $this->solicitudConToken($token)->postJson($liberar, [
            'cantidad' => '2', 'motivo' => 'Liberación parcial', 'clave_idempotencia' => 'liberar-parte-01',
        ])->assertOk()->assertJsonPath('reserva.cantidad_liberada', '2.000000');

        $eventosAntes = \DB::table('inventario_reserva_eventos')->count();
        $this->solicitudConToken($token)->postJson($liberar, [
            'cantidad' => '4', 'motivo' => 'Excede saldo', 'clave_idempotencia' => 'liberar-exceso-01',
        ])->assertStatus(409);
        $this->assertDatabaseCount('inventario_reserva_eventos', $eventosAntes);
        $this->assertDatabaseHas('inventario_reservas', ['id' => $reserva['id'], 'cantidad_liberada' => '2.000000']);

        $this->solicitudConToken($token)->postJson('/api/inventario/salidas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '6',
        ])->assertCreated();
        $this->solicitudConToken($token)->postJson($liberar, [
            'cantidad' => '3', 'motivo' => 'Liberación del saldo', 'clave_idempotencia' => 'liberar-resto-01',
        ])->assertOk()->assertJsonPath('reserva.estado', 'liberada');

        $this->solicitudConToken($token)->postJson('/api/inventario/salidas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '4',
        ])->assertCreated();
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id, 'almacen_id' => $almacen->id, 'producto_id' => $producto->id, 'cantidad' => '0.0000',
        ]);
    }

    public function test_despacho_consume_solo_reserva_de_su_detalle_y_almacen_y_libera_al_completar(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacenA] = $this->prepararCatalogo($empresa, 'DESPACHO-A');
        $almacenB = $empresa->almacenes()->create(['codigo' => 'DESPACHO-B', 'nombre' => 'Despacho B', 'activo' => true]);
        $this->registrarSaldo($token, $producto->id, $almacenA->id, '10');
        $this->registrarSaldo($token, $producto->id, $almacenB->id, '10');
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '5');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();
        $reserva = $this->reservar($token, $pedido, $almacenA->id, '4', 'dispatch-reserva');

        $this->despachar($token, $pedido, $almacenB->id, '5', 'DESP-OTRO-ALMACEN')->assertCreated();
        $this->assertDatabaseHas('inventario_reservas', [
            'id' => $reserva['id'], 'cantidad_consumida' => '0.000000', 'cantidad_liberada' => '4.000000', 'estado' => 'liberada',
        ]);
        $this->assertDatabaseHas('inventario_reserva_eventos', [
            'empresa_id' => $empresa->id, 'reserva_id' => $reserva['id'], 'tipo' => 'liberada', 'cantidad' => '4.000000',
        ]);

        $pedidoOtro = $this->crearPedido($token, $cliente->id, $producto->id, '5');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoOtro['id'].'/aprobar')->assertOk();
        $reservaOtra = $this->reservar($token, $pedidoOtro, $almacenA->id, '4', 'dispatch-reserva-2');
        $this->despachar($token, $pedidoOtro, $almacenA->id, '2', 'DESP-PARCIAL-01')->assertCreated();
        $this->assertDatabaseHas('inventario_reservas', [
            'id' => $reservaOtra['id'], 'cantidad_consumida' => '2.000000', 'cantidad_liberada' => '0.000000', 'estado' => 'parcial',
        ]);
        $this->despachar($token, $pedidoOtro, $almacenA->id, '3', 'DESP-FINAL-01')->assertCreated();
        $this->assertDatabaseHas('inventario_reservas', [
            'id' => $reservaOtra['id'], 'cantidad_consumida' => '4.000000', 'cantidad_liberada' => '0.000000', 'estado' => 'consumida',
        ]);
        $this->assertDatabaseHas('inventario_reserva_eventos', [
            'empresa_id' => $empresa->id, 'reserva_id' => $reservaOtra['id'], 'tipo' => 'consumida', 'cantidad' => '2.000000',
        ]);
    }

    public function test_despacho_parcial_en_otro_almacen_ajusta_la_reserva_a_la_cantidad_pendiente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacenReservado] = $this->prepararCatalogo($empresa, 'PARCIAL-RESERVA');
        $almacenDespacho = $empresa->almacenes()->create(['codigo' => 'PARCIAL-DESP', 'nombre' => 'Despacho parcial', 'activo' => true]);
        $this->registrarSaldo($token, $producto->id, $almacenReservado->id, '10');
        $this->registrarSaldo($token, $producto->id, $almacenDespacho->id, '10');
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '5');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();
        $reserva = $this->reservar($token, $pedido, $almacenReservado->id, '5', 'parcial-reserva-cruzada');

        $this->despachar($token, $pedido, $almacenDespacho->id, '2', 'DESP-PARCIAL-OTRO')->assertCreated();

        $this->assertDatabaseHas('inventario_reservas', [
            'id' => $reserva['id'],
            'cantidad_reservada' => '5.000000',
            'cantidad_consumida' => '0.000000',
            'cantidad_liberada' => '2.000000',
            'estado' => 'parcial',
        ]);
        $evento = \DB::table('inventario_reserva_eventos')->where('reserva_id', $reserva['id'])->where('tipo', 'liberada')->first();
        $this->assertNotNull($evento);
        $this->assertTrue(BigDecimal::of((string) $evento->cantidad)->isEqualTo('2.000000'));
        $this->assertNotNull($evento->operacion_inventario_id);
        $this->assertStringContainsString('despacho parcial', $evento->motivo);

        $this->solicitudConToken($token)->postJson('/api/inventario/salidas', [
            'almacen_id' => $almacenReservado->id,
            'producto_id' => $producto->id,
            'cantidad' => '8',
        ])->assertStatus(409);
        $this->solicitudConToken($token)->postJson('/api/inventario/salidas', [
            'almacen_id' => $almacenReservado->id,
            'producto_id' => $producto->id,
            'cantidad' => '7',
        ])->assertCreated();
    }

    public function test_reserva_aisla_empresas_y_rechaza_empresa_id_y_reconciliacion_trazable_incompleta(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [$clienteA, $productoA, $almacenA] = $this->prepararCatalogo($empresaA, 'AISLA-A');
        $this->registrarSaldo($tokenA, $productoA->id, $almacenA->id, '8');
        $pedidoA = $this->crearPedido($tokenA, $clienteA->id, $productoA->id, '2');
        $this->solicitudConToken($tokenA)->postJson('/api/ventas/'.$pedidoA['id'].'/aprobar')->assertOk();

        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [$clienteB, $productoB, $almacenB] = $this->prepararCatalogo($empresaB, 'AISLA-B');
        $this->registrarSaldo($tokenB, $productoB->id, $almacenB->id, '8');
        $pedidoB = $this->crearPedido($tokenB, $clienteB->id, $productoB->id, '2');
        $this->solicitudConToken($tokenB)->postJson('/api/ventas/'.$pedidoB['id'].'/aprobar')->assertOk();

        $this->solicitudConToken($tokenA)->getJson('/api/ventas/'.$pedidoB['id'].'/reservas')->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/ventas/'.$pedidoA['id'].'/reservas?empresa_id='.$empresaB->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($tokenA)->postJson('/api/ventas/'.$pedidoB['id'].'/detalles/'.$pedidoB['detalle_id'].'/reservas', [
            'almacen_id' => $almacenB->id, 'cantidad' => '1', 'clave_idempotencia' => 'reserva-cruzada',
        ])->assertNotFound();
        $this->solicitudConToken($tokenA)->postJson('/api/ventas/'.$pedidoA['id'].'/detalles/'.$pedidoA['detalle_id'].'/reservas', [
            'empresa_id' => $empresaB->id,
            'almacen_id' => $almacenA->id,
            'cantidad' => '1',
            'clave_idempotencia' => 'reserva-con-empresa',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $lector = User::factory()->create();
        $empresaA->usuarios()->attach($lector->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenLector = $this->crearToken($lector, $empresaA);
        $this->solicitudConToken($tokenLector)->getJson('/api/ventas/'.$pedidoA['id'].'/reservas')->assertForbidden();
        $this->solicitudConToken($tokenLector)->postJson('/api/ventas/'.$pedidoA['id'].'/detalles/'.$pedidoA['detalle_id'].'/reservas', [
            'almacen_id' => $almacenA->id, 'cantidad' => '1', 'clave_idempotencia' => 'sin-permiso',
        ])->assertForbidden();

        $productoA->forceFill(['controla_lotes' => true])->save();
        $this->solicitudConToken($tokenA)->postJson('/api/ventas/'.$pedidoA['id'].'/detalles/'.$pedidoA['detalle_id'].'/reservas', [
            'almacen_id' => $almacenA->id, 'cantidad' => '1', 'clave_idempotencia' => 'reserva-trazable',
        ])->assertStatus(409);
        $this->assertDatabaseCount('inventario_reservas', 0);
    }

    public function test_reserva_trazable_usa_fefo_y_el_despacho_consume_las_identidades_exactas(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'FEFO-RESERVA');
        $producto->forceFill(['controla_lotes' => true, 'controla_vencimientos' => true])->save();
        $fechaTemprana = now()->addMonths(4)->toDateString();
        $fechaTardia = now()->addMonths(8)->toDateString();
        $this->registrarSaldoConLotes($token, $producto->id, $almacen->id, '6', [
            ['codigo_lote' => 'LOTE-TARDIO', 'cantidad' => '4', 'fecha_vencimiento' => $fechaTardia],
            ['codigo_lote' => 'LOTE-FEFO', 'cantidad' => '2', 'fecha_vencimiento' => $fechaTemprana],
        ]);
        $loteFefo = $empresa->lotesInventario()->where('codigo_lote', 'LOTE-FEFO')->firstOrFail();
        $loteTardio = $empresa->lotesInventario()->where('codigo_lote', 'LOTE-TARDIO')->firstOrFail();
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '5');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();

        $reserva = $this->solicitudConToken($token)->postJson(
            '/api/ventas/'.$pedido['id'].'/detalles/'.$pedido['detalle_id'].'/reservas',
            ['almacen_id' => $almacen->id, 'cantidad' => '5', 'clave_idempotencia' => 'reserva-fefo-01'],
        )->assertCreated()->json('reserva');

        $asignaciones = \DB::table('inventario_reserva_asignaciones')->where('reserva_id', $reserva['id'])->orderBy('id')->get();
        $this->assertCount(2, $asignaciones);
        $this->assertSame((int) $loteFefo->id, (int) $asignaciones[0]->lote_id);
        $this->assertTrue(BigDecimal::of((string) $asignaciones[0]->cantidad_reservada)->isEqualTo('2.000000'));
        $this->assertSame((int) $loteTardio->id, (int) $asignaciones[1]->lote_id);
        $this->assertTrue(BigDecimal::of((string) $asignaciones[1]->cantidad_reservada)->isEqualTo('3.000000'));
        $eventoCreacion = \DB::table('inventario_reserva_eventos')->where('reserva_id', $reserva['id'])->firstOrFail();
        $this->assertSame(2, \DB::table('inventario_reserva_evento_asignaciones')->where('evento_id', $eventoCreacion->id)->count());

        $this->despachar($token, $pedido, $almacen->id, '3', 'DESP-FEFO-PARCIAL')->assertCreated();
        $salida = \DB::table('movimientos_inventario')->where('tipo', 'salida')->orderByDesc('id')->first();
        $this->assertNotNull($salida);
        $lotesMovimiento = \DB::table('movimiento_inventario_lotes')->where('movimiento_id', $salida->id)->orderBy('id')->get();
        $this->assertCount(2, $lotesMovimiento);
        $this->assertSame((int) $loteFefo->id, (int) $lotesMovimiento[0]->lote_id);
        $this->assertTrue(BigDecimal::of((string) $lotesMovimiento[0]->cantidad)->isEqualTo('2.000000'));
        $this->assertSame((int) $loteTardio->id, (int) $lotesMovimiento[1]->lote_id);
        $this->assertTrue(BigDecimal::of((string) $lotesMovimiento[1]->cantidad)->isEqualTo('1.000000'));
        $this->assertDatabaseHas('inventario_reserva_asignaciones', [
            'id' => $asignaciones[0]->id, 'cantidad_consumida' => '2.000000', 'cantidad_liberada' => '0.000000',
        ]);
        $this->assertDatabaseHas('inventario_reserva_asignaciones', [
            'id' => $asignaciones[1]->id, 'cantidad_consumida' => '1.000000', 'cantidad_liberada' => '0.000000',
        ]);
        $eventoConsumo = \DB::table('inventario_reserva_eventos')->where('reserva_id', $reserva['id'])->where('tipo', 'consumida')->firstOrFail();
        $this->assertSame(2, \DB::table('inventario_reserva_evento_asignaciones')->where('evento_id', $eventoConsumo->id)->count());
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id, 'almacen_id' => $almacen->id, 'producto_id' => $producto->id, 'cantidad' => '3.000000',
        ]);
    }

    public function test_reserva_serializada_retiene_series_individuales_y_no_permite_doble_reserva(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'SERIE-RESERVA');
        $producto->forceFill(['controla_series' => true])->save();
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id, 'producto_id' => $producto->id, 'cantidad' => '3', 'costo_unitario' => '1',
            'series' => ['SER-RES-A', 'SER-RES-B', 'SER-RES-C'],
        ])->assertCreated();
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '2');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();
        $reserva = $this->reservar($token, $pedido, $almacen->id, '2', 'reserva-series-01');
        $asignaciones = \DB::table('inventario_reserva_asignaciones')->where('reserva_id', $reserva['id'])->orderBy('id')->get();
        $this->assertCount(2, $asignaciones);
        $this->assertCount(2, $asignaciones->pluck('serie_id')->unique());
        foreach ($asignaciones as $asignacion) {
            $this->assertTrue(BigDecimal::of((string) $asignacion->cantidad_reservada)->isEqualTo('1.000000'));
        }

        $conteoEventos = \DB::table('inventario_reserva_eventos')->where('reserva_id', $reserva['id'])->count();
        $rutaLiberacion = '/api/ventas/'.$pedido['id'].'/reservas/'.$reserva['id'].'/liberar';
        $this->solicitudConToken($token)->postJson($rutaLiberacion, [
            'cantidad' => '0.5', 'motivo' => 'No se permiten fracciones de serie', 'clave_idempotencia' => 'liberar-serie-fraccion',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('inventario_reserva_eventos', $conteoEventos);
        $this->assertDatabaseHas('inventario_reservas', ['id' => $reserva['id'], 'cantidad_liberada' => '0.000000']);

        $this->solicitudConToken($token)->postJson($rutaLiberacion, [
            'cantidad' => '1', 'motivo' => 'Retiro de una serie reservada', 'clave_idempotencia' => 'liberar-serie-entera',
        ])->assertOk()->assertJsonPath('reserva.cantidad_liberada', '1.000000');
        $eventoLiberacion = \DB::table('inventario_reserva_eventos')->where('reserva_id', $reserva['id'])->where('tipo', 'liberada')->firstOrFail();
        $this->assertDatabaseHas('inventario_reserva_evento_asignaciones', [
            'evento_id' => $eventoLiberacion->id, 'asignacion_id' => $asignaciones[1]->id,
            'serie_id' => $asignaciones[1]->serie_id, 'cantidad' => '1.000000',
        ]);

        $otroPedido = $this->crearPedido($token, $cliente->id, $producto->id, '1');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$otroPedido['id'].'/aprobar')->assertOk();
        $segunda = $this->reservar($token, $otroPedido, $almacen->id, '1', 'reserva-series-02');
        $asignacionesActivas = \DB::table('inventario_reserva_asignaciones')->whereIn('reserva_id', [$reserva['id'], $segunda['id']])
            ->whereRaw('cantidad_reservada > cantidad_consumida + cantidad_liberada')->get();
        $this->assertCount(2, $asignacionesActivas);
        $this->assertCount(2, $asignacionesActivas->pluck('serie_id')->unique());
        $this->despachar($token, $pedido, $almacen->id, '1', 'DESP-SERIE-RESERVADA')->assertCreated();
        $this->assertSame(1, \DB::table('movimiento_inventario_series')->where('sentido', 'salida')->count());
        $consumo = \DB::table('inventario_reserva_eventos')->where('reserva_id', $reserva['id'])->where('tipo', 'consumida')->firstOrFail();
        $this->assertSame(1, \DB::table('inventario_reserva_evento_asignaciones')->where('evento_id', $consumo->id)->count());
    }

    public function test_seleccion_manual_requiere_permiso_y_motivo_y_es_idempotente_por_identidades(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'MANUAL-RESERVA');
        $producto->forceFill(['controla_lotes' => true, 'controla_vencimientos' => true])->save();
        $this->registrarSaldoConLotes($token, $producto->id, $almacen->id, '4', [
            ['codigo_lote' => 'MANUAL-LOTE-A', 'cantidad' => '2', 'fecha_vencimiento' => now()->addMonths(2)->toDateString()],
            ['codigo_lote' => 'MANUAL-LOTE-B', 'cantidad' => '2', 'fecha_vencimiento' => now()->addMonths(5)->toDateString()],
        ]);
        $loteA = $empresa->lotesInventario()->where('codigo_lote', 'MANUAL-LOTE-A')->firstOrFail();
        $loteB = $empresa->lotesInventario()->where('codigo_lote', 'MANUAL-LOTE-B')->firstOrFail();
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '1');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();

        $this->registrar->setPermissionsTeamId($empresa->id);
        $rolAdministrador = Role::query()->where('empresa_id', $empresa->id)
            ->where('codigo_sistema', 'administrador')->firstOrFail();
        $rolAdministrador->revokePermissionTo('inventario.lotes.seleccion_manual');
        $this->registrar->forgetCachedPermissions();
        $ruta = '/api/ventas/'.$pedido['id'].'/detalles/'.$pedido['detalle_id'].'/reservas';
        $payload = [
            'almacen_id' => $almacen->id,
            'cantidad' => '1',
            'clave_idempotencia' => 'reserva-manual-auditoria',
            'seleccion_manual' => true,
            'motivo_seleccion' => 'Pedido urgente priorizado por supervisión',
            'lotes' => [['lote_id' => $loteB->id, 'cantidad' => '1']],
        ];
        $this->solicitudConToken($token)->postJson($ruta, $payload)->assertForbidden();
        $this->assertDatabaseCount('inventario_reservas', 0);

        $rolAdministrador->givePermissionTo('inventario.lotes.seleccion_manual');
        $this->registrar->forgetCachedPermissions();
        $reserva = $this->solicitudConToken($token)->postJson($ruta, $payload)
            ->assertCreated()->json('reserva');
        $this->assertDatabaseHas('inventario_reserva_asignaciones', [
            'reserva_id' => $reserva['id'], 'lote_id' => $loteB->id,
            'seleccion_manual' => true, 'seleccionado_por' => $usuario->id,
            'motivo_seleccion' => 'Pedido urgente priorizado por supervisión',
        ]);

        $payload['lotes'] = [['lote_id' => $loteA->id, 'cantidad' => '1']];
        $this->solicitudConToken($token)->postJson($ruta, $payload)->assertStatus(409);
        $this->assertDatabaseCount('inventario_reservas', 1);
        $this->assertDatabaseCount('inventario_reserva_eventos', 1);
    }

    public function test_no_acepta_lotes_ni_series_de_otra_empresa_en_reserva_manual(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [$clienteA, $productoA, $almacenA] = $this->prepararCatalogo($empresaA, 'CRUCE-LOTE-A');
        $productoA->forceFill(['controla_lotes' => true])->save();
        $this->registrarSaldoConLotes($tokenA, $productoA->id, $almacenA->id, '2', [
            ['codigo_lote' => 'CRUCE-LOTE-A', 'cantidad' => '2'],
        ]);
        $pedidoA = $this->crearPedido($tokenA, $clienteA->id, $productoA->id, '1');
        $this->solicitudConToken($tokenA)->postJson('/api/ventas/'.$pedidoA['id'].'/aprobar')->assertOk();

        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [$clienteB, $productoB, $almacenB] = $this->prepararCatalogo($empresaB, 'CRUCE-LOTE-B');
        $productoB->forceFill(['controla_lotes' => true])->save();
        $this->registrarSaldoConLotes($tokenB, $productoB->id, $almacenB->id, '2', [
            ['codigo_lote' => 'CRUCE-LOTE-B', 'cantidad' => '2'],
        ]);
        $loteB = $empresaB->lotesInventario()->where('codigo_lote', 'CRUCE-LOTE-B')->firstOrFail();

        $rutaA = '/api/ventas/'.$pedidoA['id'].'/detalles/'.$pedidoA['detalle_id'].'/reservas';
        $this->solicitudConToken($tokenA)->postJson($rutaA, [
            'almacen_id' => $almacenA->id, 'cantidad' => '1', 'clave_idempotencia' => 'lote-ajeno-reserva',
            'seleccion_manual' => true, 'motivo_seleccion' => 'Prueba de aislamiento de lote',
            'lotes' => [['lote_id' => $loteB->id, 'cantidad' => '1']],
        ])->assertNotFound();
        $this->assertDatabaseCount('inventario_reservas', 0);

        [$clienteSerialA, $productoSerialA, $almacenSerialA] = $this->prepararCatalogo($empresaA, 'CRUCE-SERIE-A');
        $productoSerialA->forceFill(['controla_series' => true])->save();
        $this->solicitudConToken($tokenA)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacenSerialA->id, 'producto_id' => $productoSerialA->id, 'cantidad' => '1',
            'costo_unitario' => '1', 'series' => ['SERIE-LOCAL-A'],
        ])->assertCreated();
        $pedidoSerialA = $this->crearPedido($tokenA, $clienteSerialA->id, $productoSerialA->id, '1');
        $this->solicitudConToken($tokenA)->postJson('/api/ventas/'.$pedidoSerialA['id'].'/aprobar')->assertOk();

        [$clienteSerialB, $productoSerialB, $almacenSerialB] = $this->prepararCatalogo($empresaB, 'CRUCE-SERIE-B');
        $productoSerialB->forceFill(['controla_series' => true])->save();
        $this->solicitudConToken($tokenB)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacenSerialB->id, 'producto_id' => $productoSerialB->id, 'cantidad' => '1',
            'costo_unitario' => '1', 'series' => ['SERIE-AJENA-B'],
        ])->assertCreated();
        $serieB = $empresaB->seriesInventario()->where('numero_serie', 'SERIE-AJENA-B')->firstOrFail();
        $rutaSerieA = '/api/ventas/'.$pedidoSerialA['id'].'/detalles/'.$pedidoSerialA['detalle_id'].'/reservas';
        $this->solicitudConToken($tokenA)->postJson($rutaSerieA, [
            'almacen_id' => $almacenSerialA->id, 'cantidad' => '1', 'clave_idempotencia' => 'serie-ajena-reserva',
            'seleccion_manual' => true, 'motivo_seleccion' => 'Prueba de aislamiento de serie',
            'series' => [['serie_id' => $serieB->id]],
        ])->assertNotFound();
        $this->assertDatabaseCount('inventario_reservas', 0);
    }

    public function test_lote_que_vence_despues_de_reservarse_no_se_puede_despachar_y_la_reserva_se_puede_liberar(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'VENCE-RESERVA');
        $producto->forceFill(['controla_lotes' => true, 'controla_vencimientos' => true])->save();
        $this->registrarSaldoConLotes($token, $producto->id, $almacen->id, '1', [
            ['codigo_lote' => 'LOTE-VENCE-RESERVA', 'cantidad' => '1', 'fecha_vencimiento' => now()->addDay()->toDateString()],
        ]);
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '1');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();
        $reserva = $this->reservar($token, $pedido, $almacen->id, '1', 'reserva-vence');

        $this->travelTo(now()->addDays(2));
        try {
            $this->despachar($token, $pedido, $almacen->id, '1', 'DESP-LOTE-VENCIDO')->assertStatus(409);
            $this->assertDatabaseHas('inventario_reservas', [
                'id' => $reserva['id'], 'cantidad_consumida' => '0.000000', 'cantidad_liberada' => '0.000000',
            ]);
            $this->assertDatabaseHas('existencias_almacen', [
                'empresa_id' => $empresa->id, 'almacen_id' => $almacen->id, 'producto_id' => $producto->id, 'cantidad' => '1.000000',
            ]);
            $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/reservas/'.$reserva['id'].'/liberar', [
                'cantidad' => '1', 'motivo' => 'Lote vencido luego de la reserva', 'clave_idempotencia' => 'liberar-lote-vencido',
            ])->assertOk()->assertJsonPath('reserva.estado', 'liberada');
        } finally {
            $this->travelBack();
        }
    }

    public function test_lote_vencido_o_en_cuarentena_no_se_puede_reservar_ni_despachar(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'LOTE-BLOQUEADO');
        $producto->forceFill(['controla_lotes' => true, 'controla_vencimientos' => true])->save();
        $this->registrarSaldoConLotes($token, $producto->id, $almacen->id, '2', [
            ['codigo_lote' => 'LOTE-CUARENTENA', 'cantidad' => '2', 'fecha_vencimiento' => now()->addMonths(2)->toDateString()],
        ]);
        $lote = $empresa->lotesInventario()->where('codigo_lote', 'LOTE-CUARENTENA')->firstOrFail();
        $lote->forceFill(['estado' => 'cuarentena'])->save();
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '1');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();

        $this->solicitudConToken($token)->postJson(
            '/api/ventas/'.$pedido['id'].'/detalles/'.$pedido['detalle_id'].'/reservas',
            ['almacen_id' => $almacen->id, 'cantidad' => '1', 'clave_idempotencia' => 'reserva-lote-cuarentena'],
        )->assertStatus(409);
        $this->assertDatabaseCount('inventario_reservas', 0);
    }

    public function test_pasar_lote_reservado_a_cuarentena_libera_la_asignacion_con_trazabilidad(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'RESERVA-CUARENTENA');
        $producto->forceFill(['controla_lotes' => true, 'controla_vencimientos' => true])->save();
        $this->registrarSaldoConLotes($token, $producto->id, $almacen->id, '1', [
            ['codigo_lote' => 'LOTE-RESERVADO-CUARENTENA', 'cantidad' => '1', 'fecha_vencimiento' => '2030-12-31'],
        ]);
        $lote = $empresa->lotesInventario()->where('codigo_lote', 'LOTE-RESERVADO-CUARENTENA')->firstOrFail();
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '1');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();
        $reserva = $this->reservar($token, $pedido, $almacen->id, '1', 'reserva-cuarentena-lote');
        $asignacion = DB::table('inventario_reserva_asignaciones')->where('reserva_id', $reserva['id'])->first();

        $this->solicitudConToken($token)->patchJson('/api/inventario/lotes/'.$lote->id.'/estado', [
            'estado' => 'cuarentena',
            'motivo' => 'Inspección preventiva',
        ])->assertOk();

        $this->assertDatabaseHas('inventario_reservas', [
            'id' => $reserva['id'], 'cantidad_consumida' => '0.000000',
            'cantidad_liberada' => '1.000000', 'estado' => 'liberada',
        ]);
        $evento = DB::table('inventario_reserva_eventos')->where('reserva_id', $reserva['id'])
            ->where('tipo', 'liberada_cuarentena')->first();
        $this->assertNotNull($evento);
        $this->assertStringContainsString('Inspección preventiva', (string) $evento->motivo);
        $this->assertDatabaseHas('inventario_reserva_evento_asignaciones', [
            'evento_id' => $evento->id,
            'asignacion_id' => $asignacion->id,
            'lote_id' => $lote->id,
            'cantidad' => '1.000000',
        ]);

        $this->solicitudConToken($token)->patchJson('/api/inventario/lotes/'.$lote->id.'/estado', [
            'estado' => 'disponible',
            'motivo' => 'Inspección concluida',
        ])->assertOk();
        $this->assertDatabaseHas('inventario_reservas', ['id' => $reserva['id'], 'estado' => 'liberada']);
        $nueva = $this->reservar($token, $pedido, $almacen->id, '1', 'reserva-cuarentena-revalidada');
        $this->assertNotSame($reserva['id'], $nueva['id']);
    }

    public function test_anular_pedido_libera_saldo_restante_y_rutas_exigen_autenticacion(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararCatalogo($empresa, 'ANULAR');
        $this->registrarSaldo($token, $producto->id, $almacen->id, '5');
        $pedido = $this->crearPedido($token, $cliente->id, $producto->id, '3');

        $this->solicitudConToken($token)->getJson('/api/ventas/'.$pedido['id'].'/reservas')->assertOk();
        $this->solicitudConToken('token-invalido')->getJson('/api/ventas/'.$pedido['id'].'/reservas')->assertUnauthorized();
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();
        $reserva = $this->reservar($token, $pedido, $almacen->id, '2', 'anular-reserva');

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/anular')->assertOk();
        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedido['id'], 'estado' => 'anulado']);
        $this->assertDatabaseHas('inventario_reservas', [
            'id' => $reserva['id'], 'cantidad_liberada' => '2.000000', 'estado' => 'liberada',
        ]);
        $this->assertDatabaseHas('inventario_reserva_eventos', [
            'empresa_id' => $empresa->id, 'reserva_id' => $reserva['id'], 'tipo' => 'liberada', 'cantidad' => '2.000000',
        ]);
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa Reservas '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa)];
    }

    private function prepararCatalogo(Empresa $empresa, string $prefijo): array
    {
        $cliente = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => $prefijo.'-'.$this->documento,
            'razon_social' => 'Cliente '.$prefijo,
            'es_cliente' => true,
            'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-'.$prefijo,
            'descripcion' => 'Unidad',
            'simbolo' => 'und',
            'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'PROD-'.$prefijo,
            'nombre' => 'Producto '.$prefijo,
            'tipo' => 'producto',
            'precio_venta' => '10.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-'.$prefijo, 'nombre' => 'Almacén '.$prefijo, 'activo' => true]);

        return [$cliente, $producto, $almacen];
    }

    private function registrarSaldo(string $token, int $productoId, int $almacenId, string $cantidad): void
    {
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacenId,
            'producto_id' => $productoId,
            'cantidad' => $cantidad,
            'costo_unitario' => '1',
        ])->assertCreated();
    }

    private function registrarSaldoConLotes(string $token, int $productoId, int $almacenId, string $cantidad, array $lotes): void
    {
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacenId,
            'producto_id' => $productoId,
            'cantidad' => $cantidad,
            'costo_unitario' => '1',
            'lotes' => $lotes,
        ])->assertCreated();
    }

    private function crearPedido(string $token, int $clienteId, int $productoId, string $cantidad): array
    {
        $respuesta = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'tercero_id' => $clienteId,
            'fecha' => now()->toDateString(),
            'detalles' => [['producto_id' => $productoId, 'cantidad' => $cantidad]],
        ])->assertCreated();

        return ['id' => $respuesta->json('pedido.id'), 'detalle_id' => $respuesta->json('pedido.detalles.0.id')];
    }

    private function reservar(string $token, array $pedido, int $almacenId, string $cantidad, string $clave): array
    {
        $respuesta = $this->solicitudConToken($token)->postJson(
            '/api/ventas/'.$pedido['id'].'/detalles/'.$pedido['detalle_id'].'/reservas',
            ['almacen_id' => $almacenId, 'cantidad' => $cantidad, 'clave_idempotencia' => $clave]
        )->assertCreated();

        return $respuesta->json('reserva');
    }

    private function despachar(string $token, array $pedido, int $almacenId, string $cantidad, string $numero): TestResponse
    {
        return $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/despachos', [
            'almacen_id' => $almacenId,
            'fecha' => now()->toDateString(),
            'numero' => $numero,
            'detalles' => [['detalle_id' => $pedido['detalle_id'], 'cantidad' => $cantidad]],
        ]);
    }

    private function crearToken(User $usuario, Empresa $empresa): string
    {
        $token = $usuario->createToken('reservas');
        $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return $token->plainTextToken;
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
