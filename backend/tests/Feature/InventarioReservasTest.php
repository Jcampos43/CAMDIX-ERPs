<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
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

    public function test_reserva_aisla_empresas_y_rechaza_empresa_id_y_productos_con_trazabilidad(): void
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

    private function crearPedido(string $token, int $clienteId, int $productoId, string $cantidad): array
    {
        $respuesta = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'tercero_id' => $clienteId,
            'fecha' => '2026-12-17',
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
            'fecha' => '2026-12-17',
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
