<?php

namespace Tests\Feature;

use App\Models\DespachoVenta;
use App\Models\Empresa;
use App\Models\ExistenciaAlmacen;
use App\Models\InventarioLote;
use App\Models\InventarioLoteSaldo;
use App\Models\InventarioSerie;
use App\Models\OrdenCompra;
use App\Models\PedidoVenta;
use App\Models\RecepcionCompra;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DevolucionesApiTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    private int $documento = 94500000000;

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

    public function test_devolucion_de_venta_repone_stock_con_costo_historico_y_es_idempotente(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador();
        [$tercero, $producto, $almacen] = $this->prepararTerceroProductoAlmacen($empresa, 'VENTA');
        $this->registrarSaldo($token, $producto->id, $almacen->id, '10', '3.50');
        [$pedido, $despacho, $detalleDespacho] = $this->crearDespachoVenta($token, $tercero->id, $producto->id, $almacen->id, '3');

        $payload = [
            'clave_idempotencia' => 'a8a16f69-2f15-491f-a531-750537ef2997',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleDespacho->id, 'cantidad' => '1.250001']],
        ];
        $url = '/api/ventas/'.$pedido->id.'/despachos/'.$despacho->id.'/devoluciones';

        $payloadInvalido = $payload;
        $payloadInvalido['clave_idempotencia'] = '99d7bc71-c0cb-4c3f-984d-271f37a7a22f';
        $payloadInvalido['detalles'][0]['cantidad'] = '0.0000001';
        $this->solicitudConToken($token)->postJson($url, $payloadInvalido)
            ->assertUnprocessable()->assertJsonValidationErrors(['detalles.0.cantidad']);
        $this->assertDatabaseCount('devoluciones_venta', 0);

        $this->solicitudConToken($token)->postJson($url, $payload)
            ->assertCreated()
            ->assertJsonPath('devolucion.numero', 'DVV-000001')
            ->assertJsonPath('devolucion.detalles.0.cantidad', '1.250001')
            ->assertJsonPath('devolucion.detalles.0.costo_unitario', '3.5000000000')
            ->assertJsonPath('devolucion.detalles.0.operacion_inventario.movimientos.0.tipo', 'devolucion_venta_entrada');

        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '8.250001',
            'costo_promedio' => '3.5000000000',
        ]);
        $this->assertDatabaseHas('operaciones_inventario', [
            'empresa_id' => $empresa->id,
            'usuario_id' => $usuario->id,
            'tipo' => 'devolucion_venta',
            'referencia' => 'DVV-000001',
        ]);

        $this->solicitudConToken($token)->postJson($url, $payload)
            ->assertOk()
            ->assertJsonPath('devolucion.numero', 'DVV-000001');
        $this->assertDatabaseCount('devoluciones_venta', 1);
        $this->assertDatabaseCount('operaciones_inventario', 3);

        $payload['detalles'][0]['cantidad'] = '1.5';
        $this->solicitudConToken($token)->postJson($url, $payload)
            ->assertStatus(409);
        $this->assertDatabaseCount('devoluciones_venta', 1);

        $payload['clave_idempotencia'] = '1dfe8a27-222d-4be2-981c-824f36f6251a';
        $payload['detalles'][0]['cantidad'] = '1.749999';
        $this->solicitudConToken($token)->postJson($url, $payload)
            ->assertCreated()
            ->assertJsonPath('devolucion.numero', 'DVV-000002');

        $payload['clave_idempotencia'] = '9419b867-15bd-48ed-a6e9-a0d00fa8f4ba';
        $payload['detalles'][0]['cantidad'] = '0.01';
        $this->solicitudConToken($token)->postJson($url, $payload)->assertStatus(409);
        $this->assertDatabaseCount('devoluciones_venta', 2);
    }

    public function test_devolucion_de_compra_solo_retira_hasta_lo_recibido_y_no_puede_dejar_stock_negativo(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$tercero, $producto, $almacen] = $this->prepararTerceroProductoAlmacen($empresa, 'COMPRA');
        [$orden, $recepcion, $detalleRecepcion] = $this->crearRecepcionCompra($token, $tercero->id, $producto->id, $almacen->id, '5', '4.25');
        $url = '/api/compras/'.$orden->id.'/recepciones/'.$recepcion->id.'/devoluciones';
        $payload = [
            'clave_idempotencia' => '2af6c28e-1a74-4ab8-8785-2e0a15fce1d8',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleRecepcion->id, 'cantidad' => '2']],
        ];

        $this->solicitudConToken($token)->postJson($url, $payload)
            ->assertCreated()
            ->assertJsonPath('devolucion.numero', 'DVC-000001')
            ->assertJsonPath('devolucion.detalles.0.costo_unitario', '4.2500000000')
            ->assertJsonPath('devolucion.detalles.0.operacion_inventario.movimientos.0.tipo', 'devolucion_compra_salida');
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '3.0000',
        ]);

        $payload['clave_idempotencia'] = 'e38a48d5-b84e-4493-9de4-ce6830db20c5';
        $payload['detalles'][0]['cantidad'] = '4';
        $this->solicitudConToken($token)->postJson($url, $payload)->assertStatus(409);
        $this->assertDatabaseCount('devoluciones_compra', 1);
        $this->assertDatabaseCount('operaciones_inventario', 2);
        $this->assertDatabaseHas('recepcion_compra_detalles', [
            'id' => $detalleRecepcion->id,
            'cantidad' => '5.0000',
        ]);
    }

    public function test_devolucion_y_reversion_de_venta_conservan_el_mismo_lote_y_numero_de_serie(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$tercero, $producto, $almacen] = $this->prepararTerceroProductoAlmacen($empresa, 'TRAZA-VENTA');
        $producto->forceFill([
            'controla_lotes' => true,
            'controla_vencimientos' => true,
            'controla_series' => true,
        ])->save();
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'costo_unitario' => '3.50',
            'lotes' => [[
                'codigo_lote' => 'TRAZA-ORIGEN',
                'cantidad' => '1',
                'fecha_vencimiento' => '2099-01-01',
                'series' => ['SERIE-TRAZA-001'],
            ]],
        ])->assertCreated();
        $lote = InventarioLote::query()->where('empresa_id', $empresa->id)->where('codigo_lote', 'TRAZA-ORIGEN')->firstOrFail();
        $serie = InventarioSerie::query()->where('empresa_id', $empresa->id)->where('numero_serie', 'SERIE-TRAZA-001')->firstOrFail();
        [$pedido, $despacho, $detalleDespacho] = $this->crearDespachoVenta($token, $tercero->id, $producto->id, $almacen->id, '1');
        $movimientoOrigen = $detalleDespacho->operacionInventario->movimientos()->firstOrFail();

        $url = '/api/ventas/'.$pedido->id.'/despachos/'.$despacho->id.'/devoluciones';
        $respuesta = $this->solicitudConToken($token)->postJson($url, [
            'clave_idempotencia' => '19a5a934-c342-40d5-a1a0-38e88004abc8',
            'fecha' => '2026-12-16',
            'detalles' => [[
                'detalle_origen_id' => $detalleDespacho->id,
                'cantidad' => '1',
                'series' => [$serie->id],
            ]],
        ])->assertCreated();
        $devolucion = $respuesta->json('devolucion');
        $movimientoDevolucion = $respuesta->json('devolucion.detalles.0.operacion_inventario.movimientos.0');

        $this->assertDatabaseHas('movimiento_inventario_lotes', [
            'empresa_id' => $empresa->id,
            'movimiento_id' => $movimientoDevolucion['id'],
            'movimiento_origen_id' => $movimientoOrigen->id,
            'lote_id' => $lote->id,
            'sentido' => 'entrada',
            'cantidad' => '1',
        ]);
        $this->assertDatabaseHas('movimiento_inventario_series', [
            'empresa_id' => $empresa->id,
            'movimiento_id' => $movimientoDevolucion['id'],
            'serie_id' => $serie->id,
            'sentido' => 'entrada',
        ]);

        $this->solicitudConToken($token)->postJson($url.'/'.$devolucion['id'].'/revertir', [
            'clave_idempotencia' => 'b5087cac-2c2e-49cd-aee1-e81267aa0b5d',
        ])->assertCreated();

        $this->assertDatabaseHas('movimiento_inventario_lotes', [
            'empresa_id' => $empresa->id,
            'movimiento_origen_id' => $movimientoDevolucion['id'],
            'lote_id' => $lote->id,
            'sentido' => 'salida',
            'cantidad' => '1',
        ]);
        $this->assertDatabaseHas('movimiento_inventario_series', [
            'empresa_id' => $empresa->id,
            'movimiento_origen_id' => $movimientoDevolucion['id'],
            'serie_id' => $serie->id,
            'sentido' => 'salida',
        ]);
        $this->assertSame('0.000000', (string) BigDecimal::of((string) ExistenciaAlmacen::query()->where('empresa_id', $empresa->id)
            ->where('almacen_id', $almacen->id)->where('producto_id', $producto->id)->value('cantidad'))->toScale(6));
        $this->assertSame('0.000000', (string) BigDecimal::of((string) InventarioLoteSaldo::query()->where('empresa_id', $empresa->id)->where('lote_id', $lote->id)->value('cantidad'))->toScale(6));
        $this->assertSame(InventarioSerie::ESTADO_DESPACHADA, $serie->fresh()->estado);
    }

    public function test_devolucion_y_reversion_de_compra_conservan_el_lote_y_la_serie_originales(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$tercero, $producto, $almacen] = $this->prepararTerceroProductoAlmacen($empresa, 'TRAZA-COMPRA');
        $producto->forceFill([
            'controla_lotes' => true,
            'controla_vencimientos' => true,
            'controla_series' => true,
        ])->save();
        [$orden, $recepcion, $detalleRecepcion] = $this->crearRecepcionCompra(
            $token,
            $tercero->id,
            $producto->id,
            $almacen->id,
            '2',
            '4.25',
            ['lotes' => [[
                'codigo_lote' => 'TRAZA-COMPRA-ORIGEN',
                'cantidad' => '2',
                'fecha_vencimiento' => '2099-01-01',
                'series' => ['SERIE-COMPRA-001', 'SERIE-COMPRA-002'],
            ]]],
        );
        $lote = InventarioLote::query()->where('empresa_id', $empresa->id)->where('codigo_lote', 'TRAZA-COMPRA-ORIGEN')->firstOrFail();
        $serie = InventarioSerie::query()->where('empresa_id', $empresa->id)->where('numero_serie', 'SERIE-COMPRA-001')->firstOrFail();
        $url = '/api/compras/'.$orden->id.'/recepciones/'.$recepcion->id.'/devoluciones';
        $respuesta = $this->solicitudConToken($token)->postJson($url, [
            'clave_idempotencia' => '601c2897-3ee7-45f7-a405-30b99ed4ba54',
            'fecha' => '2026-12-16',
            'detalles' => [[
                'detalle_origen_id' => $detalleRecepcion->id,
                'cantidad' => '1',
                'lotes' => [['lote_id' => $lote->id, 'cantidad' => '1']],
                'series' => [$serie->id],
                'motivo_seleccion_lote' => 'Devolución física identificada en proveedor',
            ]],
        ])->assertCreated();
        $devolucion = $respuesta->json('devolucion');
        $movimientoDevolucion = $respuesta->json('devolucion.detalles.0.operacion_inventario.movimientos.0');

        $this->assertDatabaseHas('movimiento_inventario_lotes', [
            'empresa_id' => $empresa->id,
            'movimiento_id' => $movimientoDevolucion['id'],
            'lote_id' => $lote->id,
            'movimiento_origen_id' => $detalleRecepcion->operacionInventario->movimientos()->firstOrFail()->id,
            'sentido' => 'salida',
            'cantidad' => '1',
        ]);
        $this->assertSame(InventarioSerie::ESTADO_DEVUELTA_PROVEEDOR, $serie->fresh()->estado);

        $this->solicitudConToken($token)->postJson($url.'/'.$devolucion['id'].'/revertir', [
            'clave_idempotencia' => 'ce280beb-70a5-430f-98d4-7ab4cc1df6ef',
        ])->assertCreated();

        $this->assertDatabaseHas('movimiento_inventario_lotes', [
            'empresa_id' => $empresa->id,
            'movimiento_origen_id' => $movimientoDevolucion['id'],
            'lote_id' => $lote->id,
            'sentido' => 'entrada',
            'cantidad' => '1',
        ]);
        $this->assertSame(InventarioSerie::ESTADO_DISPONIBLE, $serie->fresh()->estado);
        $this->assertSame((int) $almacen->id, (int) $serie->fresh()->almacen_id);
    }

    public function test_fallo_en_una_linea_revierte_toda_la_devolucion_y_la_reserva_de_serie(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$tercero, $producto, $almacen] = $this->prepararTerceroProductoAlmacen($empresa, 'ATOMICIDAD');
        [$orden, $recepcion, $detalleRecepcion] = $this->crearRecepcionCompra($token, $tercero->id, $producto->id, $almacen->id, '5', '2');
        $this->solicitudConToken($token)->postJson('/api/inventario/salidas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '4',
            'observacion' => 'Consumo antes del retorno',
        ])->assertCreated();

        $url = '/api/compras/'.$orden->id.'/recepciones/'.$recepcion->id.'/devoluciones';
        $this->solicitudConToken($token)->postJson($url, [
            'clave_idempotencia' => '82ec567a-85a8-4115-bac0-a800c8f8a89b',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleRecepcion->id, 'cantidad' => '2']],
        ])->assertStatus(409);

        $this->assertDatabaseCount('devoluciones_compra', 0);
        $this->assertDatabaseCount('devolucion_compra_detalles', 0);
        $this->assertDatabaseMissing('series_documentos', [
            'empresa_id' => $empresa->id,
            'tipo_documento' => 'devolucion_compra',
        ]);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1.0000',
        ]);

        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/recepciones/'.$recepcion->id.'/devoluciones', [
            'clave_idempotencia' => 'c81322c2-9601-4fd3-b19d-2d5a1f9dd0a2',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleRecepcion->id, 'cantidad' => '1']],
        ])->assertCreated()->assertJsonPath('devolucion.numero', 'DVC-000001');
    }

    public function test_reversion_de_compra_agrega_movimientos_compensatorios_y_es_idempotente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$tercero, $producto, $almacen] = $this->prepararTerceroProductoAlmacen($empresa, 'REVERSA-COMPRA');
        [$orden, $recepcion, $detalleRecepcion] = $this->crearRecepcionCompra($token, $tercero->id, $producto->id, $almacen->id, '5', '4.25');
        $devolucionUrl = '/api/compras/'.$orden->id.'/recepciones/'.$recepcion->id.'/devoluciones';
        $devolucion = $this->solicitudConToken($token)->postJson($devolucionUrl, [
            'clave_idempotencia' => 'fa4e7052-8a91-43f4-975d-66e6b10db779',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleRecepcion->id, 'cantidad' => '2']],
        ])->assertCreated()->json('devolucion');

        $url = $devolucionUrl.'/'.$devolucion['id'].'/revertir';
        $payload = ['clave_idempotencia' => '35d47f35-7ba5-4c43-9920-248f315f26d8'];
        $this->solicitudConToken($token)->postJson($url, $payload)
            ->assertCreated()
            ->assertJsonPath('reversion.numero', 'RDVC-000001')
            ->assertJsonPath('reversion.detalles.0.operacion_inventario.movimientos.0.tipo', 'reversion_devolucion_compra_entrada')
            ->assertJsonPath('devolucion.reversion.numero', 'RDVC-000001');

        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '5.0000',
            'costo_promedio' => '4.2500000000',
        ]);
        $this->assertDatabaseCount('reversiones_devolucion_compra', 1);
        $this->assertDatabaseHas('operaciones_inventario', [
            'empresa_id' => $empresa->id,
            'tipo' => 'reversion_devolucion_compra',
            'referencia' => 'RDVC-000001',
        ]);

        $this->solicitudConToken($token)->postJson($url, $payload)->assertOk();
        $payload['clave_idempotencia'] = '47b6e395-c85f-40b7-80af-434f477414da';
        $this->solicitudConToken($token)->postJson($url, $payload)->assertStatus(409);
        $this->assertDatabaseCount('reversiones_devolucion_compra', 1);

        $this->solicitudConToken($token)->postJson($devolucionUrl, [
            'clave_idempotencia' => 'a0b30dc1-ef1e-4b4a-9734-1dd144efca19',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleRecepcion->id, 'cantidad' => '2']],
        ])->assertCreated();
        $this->assertDatabaseCount('devoluciones_compra', 2);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '3.0000',
        ]);
    }

    public function test_reversion_de_venta_falla_atomicamente_si_el_stock_devuelto_ya_se_consumio(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$tercero, $producto, $almacen] = $this->prepararTerceroProductoAlmacen($empresa, 'REVERSA-VENTA');
        $this->registrarSaldo($token, $producto->id, $almacen->id, '10', '3.50');
        [$pedido, $despacho, $detalleDespacho] = $this->crearDespachoVenta($token, $tercero->id, $producto->id, $almacen->id, '3');
        $devolucionUrl = '/api/ventas/'.$pedido->id.'/despachos/'.$despacho->id.'/devoluciones';
        $devolucion = $this->solicitudConToken($token)->postJson($devolucionUrl, [
            'clave_idempotencia' => '1e60f679-28ca-4fad-8e0b-3a9b5d337449',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleDespacho->id, 'cantidad' => '1.25']],
        ])->assertCreated()->json('devolucion');

        $this->crearDespachoVenta($token, $tercero->id, $producto->id, $almacen->id, '8');
        $url = $devolucionUrl.'/'.$devolucion['id'].'/revertir';
        $payload = ['clave_idempotencia' => 'caab10a4-5b30-4c06-8d67-2e359f843cbf'];

        $this->solicitudConToken($token)->postJson($url, $payload)->assertStatus(409);
        $this->assertDatabaseCount('reversiones_devolucion_venta', 0);
        $this->assertDatabaseMissing('series_documentos', [
            'empresa_id' => $empresa->id,
            'tipo_documento' => 'reversion_devolucion_venta',
        ]);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '0.2500',
        ]);

        $this->solicitudConToken($token)->postJson('/api/inventario/entradas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'costo_unitario' => '3.50',
        ])->assertCreated();

        $this->solicitudConToken($token)->postJson($url, $payload)
            ->assertCreated()
            ->assertJsonPath('reversion.numero', 'RDVV-000001')
            ->assertJsonPath('reversion.detalles.0.operacion_inventario.movimientos.0.tipo', 'reversion_devolucion_venta_salida');
        $this->assertDatabaseCount('reversiones_devolucion_venta', 1);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '0.0000',
        ]);

        $this->solicitudConToken($token)->postJson($devolucionUrl, [
            'clave_idempotencia' => '286a6de4-18ed-45a6-93c2-764ab1aebf41',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleDespacho->id, 'cantidad' => '1.25']],
        ])->assertCreated();
        $this->assertDatabaseCount('devoluciones_venta', 2);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1.2500',
        ]);
    }

    public function test_devoluciones_rechazan_fuentes_de_otra_empresa_y_permisos_insuficientes(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [$terceroA, $productoA, $almacenA] = $this->prepararTerceroProductoAlmacen($empresaA, 'AISLAR-A');
        $this->registrarSaldo($tokenA, $productoA->id, $almacenA->id, '5', '1');
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [$terceroB, $productoB, $almacenB] = $this->prepararTerceroProductoAlmacen($empresaB, 'AISLAR-B');
        [, $recepcionB, $detalleRecepcionB] = $this->crearRecepcionCompra($tokenB, $terceroB->id, $productoB->id, $almacenB->id, '2', '1');

        [$pedidoB, $despachoB, $detalleDespachoB] = $this->crearDespachoVenta($tokenB, $terceroB->id, $productoB->id, $almacenB->id, '1');
        $devolucionVentaB = $this->solicitudConToken($tokenB)->postJson('/api/ventas/'.$pedidoB->id.'/despachos/'.$despachoB->id.'/devoluciones', [
            'clave_idempotencia' => 'ec9000c9-7bfb-49d0-9f85-a877c86a80a6',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleDespachoB->id, 'cantidad' => '1']],
        ])->assertCreated()->json('devolucion');

        $this->solicitudConToken($tokenA)->postJson('/api/compras/999999/recepciones/'.$recepcionB->id.'/devoluciones', [
            'clave_idempotencia' => '2bd48112-ea70-42c0-9b84-2d363ebd03c5',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleRecepcionB->id, 'cantidad' => '1']],
        ])->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/ventas/'.$pedidoB->id.'/despachos/'.$despachoB->id.'/devoluciones')->assertNotFound();
        $this->solicitudConToken($tokenA)->postJson('/api/ventas/'.$pedidoB->id.'/despachos/'.$despachoB->id.'/devoluciones', [
            'clave_idempotencia' => 'd8b2cf59-30e4-450c-ae8b-32677c9ec8ee',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleDespachoB->id, 'cantidad' => '1']],
        ])->assertNotFound();
        $this->solicitudConToken($tokenA)->postJson('/api/ventas/'.$pedidoB->id.'/despachos/'.$despachoB->id.'/devoluciones/'.$devolucionVentaB['id'].'/revertir', [
            'clave_idempotencia' => '358c0ad3-3227-44ec-89ef-1ab0edb26673',
        ])->assertNotFound();

        $user = User::factory()->create();
        $empresaA->usuarios()->attach($user->id, ['rol' => 'vendedor', 'activo' => true]);
        $this->registrar->setPermissionsTeamId($empresaA->id);
        $user->assignRole(Role::query()->where('empresa_id', $empresaA->id)->where('codigo_sistema', 'vendedor')->firstOrFail());
        $tokenVendedor = $this->crearToken($user, $empresaA, 'vendedor');
        [$pedido, $despacho, $detalleDespacho] = $this->crearDespachoVenta($tokenA, $terceroA->id, $productoA->id, $almacenA->id, '1');

        $this->solicitudConToken($tokenVendedor)->getJson('/api/ventas/'.$pedido->id.'/despachos/'.$despacho->id.'/devoluciones')
            ->assertOk();
        $this->solicitudConToken($tokenVendedor)->postJson('/api/ventas/'.$pedido->id.'/despachos/'.$despacho->id.'/devoluciones', [
            'clave_idempotencia' => '1656e11c-5a3b-4b83-bfbd-76f6d96a31d2',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleDespacho->id, 'cantidad' => '1']],
        ])->assertForbidden();

        $devolucion = $this->solicitudConToken($tokenA)->postJson('/api/ventas/'.$pedido->id.'/despachos/'.$despacho->id.'/devoluciones', [
            'clave_idempotencia' => '12d645a8-7ef9-4535-9158-a3bb470f9499',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_origen_id' => $detalleDespacho->id, 'cantidad' => '0.5']],
        ])->assertCreated()->json('devolucion');
        $this->solicitudConToken($tokenVendedor)->postJson('/api/ventas/'.$pedido->id.'/despachos/'.$despacho->id.'/devoluciones/'.$devolucion['id'].'/revertir', [
            'clave_idempotencia' => '18a19dfd-3148-48c3-a52a-cc75fdc0d3db',
        ])->assertForbidden();

        $this->assertDatabaseCount('devoluciones_venta', 2);
        $this->assertDatabaseCount('reversiones_devolucion_venta', 0);
        $this->assertDatabaseCount('devoluciones_compra', 0);
    }

    public function test_solicitudes_exigen_autenticacion_empresa_activa_y_no_aceptan_campos_financieros(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$tercero, $producto, $almacen] = $this->prepararTerceroProductoAlmacen($empresa, 'VALIDAR');
        [$orden, $recepcion, $detalleRecepcion] = $this->crearRecepcionCompra($token, $tercero->id, $producto->id, $almacen->id, '2', '1');
        $url = '/api/compras/'.$orden->id.'/recepciones/'.$recepcion->id.'/devoluciones';
        $payload = [
            'clave_idempotencia' => '0afe2d13-8c0d-4a68-bbf1-d1b8765a2350',
            'fecha' => '2026-12-07',
            'empresa_id' => $empresa->id,
            'detalles' => [[
                'detalle_origen_id' => $detalleRecepcion->id,
                'cantidad' => '1',
                'costo_unitario' => '0.01',
            ]],
        ];

        Auth::forgetGuards();
        $this->flushHeaders()->postJson($url, $payload)->assertUnauthorized();
        $this->solicitudConToken($token)->postJson($url, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id', 'detalles.0']);
        $this->assertDatabaseCount('devoluciones_compra', 0);
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa devoluciones '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin')];
    }

    private function prepararTerceroProductoAlmacen(Empresa $empresa, string $prefijo): array
    {
        $tercero = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => (string) $this->documento++,
            'razon_social' => 'Tercero '.$prefijo,
            'es_cliente' => true,
            'es_proveedor' => true,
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
        $almacen = $empresa->almacenes()->create([
            'codigo' => 'ALM-'.$prefijo,
            'nombre' => 'Almacén '.$prefijo,
            'activo' => true,
        ]);

        return [$tercero, $producto, $almacen];
    }

    private function crearRecepcionCompra(string $token, int $terceroId, int $productoId, int $almacenId, string $cantidad, string $costo, array $detallesAdicionales = []): array
    {
        $creacion = $this->solicitudConToken($token)->postJson('/api/compras', [
            'numero' => 'OC-DEV-'.$this->documento,
            'tercero_id' => $terceroId,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $productoId, 'cantidad' => $cantidad, 'precio_unitario' => $costo]],
        ])->assertCreated();
        $ordenId = (int) $creacion->json('compra.id');
        $this->solicitudConToken($token)->postJson('/api/compras/'.$ordenId.'/aprobar')->assertOk();
        $orden = OrdenCompra::query()->findOrFail($ordenId);
        $detalleOrden = $orden->detalles()->firstOrFail();
        $creacionRecepcion = $this->solicitudConToken($token)->postJson('/api/compras/'.$ordenId.'/recepciones', [
            'numero' => 'REC-DEV-'.$this->documento++,
            'almacen_id' => $almacenId,
            'fecha' => '2026-12-07',
            'detalles' => [array_merge(['detalle_id' => $detalleOrden->id, 'cantidad' => $cantidad, 'costo_unitario' => $costo], $detallesAdicionales)],
        ])->assertCreated();
        $recepcion = RecepcionCompra::query()->findOrFail($creacionRecepcion->json('recepcion.id'));

        return [$orden, $recepcion, $recepcion->detalles()->firstOrFail()];
    }

    private function crearDespachoVenta(string $token, int $terceroId, int $productoId, int $almacenId, string $cantidad): array
    {
        $creacion = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'tercero_id' => $terceroId,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $productoId, 'cantidad' => $cantidad]],
        ])->assertCreated();
        $pedido = PedidoVenta::query()->findOrFail($creacion->json('pedido.id'));
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/aprobar')->assertOk();
        $creacionDespacho = $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/despachos', [
            'numero' => 'DESP-DEV-'.$this->documento++,
            'almacen_id' => $almacenId,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $pedido->detalles()->firstOrFail()->id, 'cantidad' => $cantidad]],
        ])->assertCreated();
        $despacho = DespachoVenta::query()->findOrFail($creacionDespacho->json('despacho.id'));

        return [$pedido, $despacho, $despacho->detalles()->firstOrFail()];
    }

    private function registrarSaldo(string $token, int $productoId, int $almacenId, string $cantidad, string $costo): void
    {
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacenId,
            'producto_id' => $productoId,
            'cantidad' => $cantidad,
            'costo_unitario' => $costo,
        ])->assertCreated();
    }

    private function crearToken(User $usuario, Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken($nombre);
        $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return $token->plainTextToken;
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
