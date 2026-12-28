<?php

namespace Tests\Feature;

use App\Exceptions\TipoCambioSunatNoDisponibleException;
use App\Models\CotizacionVenta;
use App\Models\Empresa;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use App\Services\TipoCambioSunatService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mockery;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CotizacionesApiTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    private int $documento = 93350000000;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 12:00:00');
        $this->registrar = app(PermissionRegistrar::class);
        $this->registrar->setPermissionsTeamId(null);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->registrar->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_crea_cotizacion_con_precio_y_tipo_de_cambio_fotografiados(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'COT-PRECIO');
        $lista = $this->crearLista($token, $producto->id);

        $respuesta = $this->solicitudConToken($token)->postJson('/api/cotizaciones', [
            'numero' => 'COT-USD-001',
            'tercero_id' => $cliente->id,
            'lista_precio_id' => $lista,
            'fecha' => now()->toDateString(),
            'vigente_hasta' => now()->addDays(10)->toDateString(),
            'tipo_cambio' => '3.750000',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '2.5']],
        ])->assertCreated()
            ->assertJsonPath('cotizacion.empresa_id', $empresa->id)
            ->assertJsonPath('cotizacion.estado', 'borrador')
            ->assertJsonPath('cotizacion.moneda', 'USD')
            ->assertJsonPath('cotizacion.tipo_cambio', '3.750000')
            ->assertJsonPath('cotizacion.subtotal', '20.6300000000')
            ->assertJsonPath('cotizacion.condicion_pago', 'contado')
            ->assertJsonPath('cotizacion.cuotas.0.fecha_vencimiento', now()->toDateString())
            ->assertJsonPath('cotizacion.cuotas.0.importe', '20.6300000000')
            ->assertJsonPath('cotizacion.detalles.0.precio_unitario', '8.2500000000');

        $cotizacionId = $respuesta->json('cotizacion.id');
        $producto->forceFill(['precio_venta' => '99.99'])->save();
        $this->solicitudConToken($token)->getJson('/api/cotizaciones/'.$cotizacionId)
            ->assertOk()
            ->assertJsonPath('cotizacion.detalles.0.precio_unitario', '8.2500000000');
    }

    public function test_previsualiza_precio_base_impuesto_y_total_sin_crear_una_cotizacion(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'COT-PREVIA');
        $producto->forceFill(['tipo_afectacion_tributaria' => 'gravado'])->save();

        $this->solicitudConToken($token)->postJson('/api/cotizaciones/previsualizar', [
            'tercero_id' => $cliente->getKey(),
            'fecha' => now()->toDateString(),
            'vigente_hasta' => now()->addDays(10)->toDateString(),
            'detalles' => [['producto_id' => $producto->getKey(), 'cantidad' => '2']],
        ])->assertOk()
            ->assertJsonPath('previsualizacion.moneda', 'PEN')
            ->assertJsonPath('previsualizacion.subtotal', '20.00')
            ->assertJsonPath('previsualizacion.base_imponible', '20.00')
            ->assertJsonPath('previsualizacion.total_impuesto', '3.60')
            ->assertJsonPath('previsualizacion.total', '23.60')
            ->assertJsonPath('previsualizacion.detalles.0.precio_unitario', '10.00')
            ->assertJsonPath('previsualizacion.detalles.0.impuesto', '3.60');

        $this->assertDatabaseCount('cotizaciones_venta', 0);
    }

    public function test_previsualizacion_rechaza_productos_de_otra_empresa(): void
    {
        [, $empresaActual, $tokenActual] = $this->prepararAdministrador();
        [, $empresaAjena] = $this->prepararAdministrador();
        [$cliente] = $this->prepararClienteYProducto($empresaActual, 'COT-AISLADA');
        [, $productoAjeno] = $this->prepararClienteYProducto($empresaAjena, 'COT-AJENA');

        $this->solicitudConToken($tokenActual)->postJson('/api/cotizaciones/previsualizar', [
            'tercero_id' => $cliente->getKey(),
            'fecha' => now()->toDateString(),
            'vigente_hasta' => now()->addDays(10)->toDateString(),
            'detalles' => [['producto_id' => $productoAjeno->getKey(), 'cantidad' => '1']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['detalles.0.producto_id']);

        $this->assertDatabaseCount('cotizaciones_venta', 0);
    }

    public function test_moneda_usd_usa_tasa_venta_de_sunat_y_convierte_el_precio_base(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'COT-MONEDA-USD');
        $fecha = now()->toDateString();

        $consultaSunat = Mockery::mock(TipoCambioSunatService::class);
        $nivelTransaccionalAntesDeLaSolicitud = DB::transactionLevel();
        $consultaSunat->shouldReceive('consultar')
            ->once()
            ->with($fecha, 'USD', 'PEN')
            ->andReturnUsing(function () use ($fecha, $nivelTransaccionalAntesDeLaSolicitud): array {
                $this->assertLessThanOrEqual($nivelTransaccionalAntesDeLaSolicitud + 1, DB::transactionLevel());

                return [
                    'moneda_origen' => 'USD',
                    'moneda_destino' => 'PEN',
                    'fecha_solicitada' => $fecha,
                    'fecha_publicada' => $fecha,
                    'compra' => '3.4150',
                    'venta' => '3.4250',
                    'fuente' => 'BCRPData-SBS',
                ];
            });
        $this->app->instance(TipoCambioSunatService::class, $consultaSunat);

        $respuesta = $this->solicitudConToken($token)->postJson('/api/cotizaciones', [
            'tercero_id' => $cliente->getKey(),
            'moneda' => 'USD',
            'tipo_cambio' => '99.000000',
            'fecha' => $fecha,
            'vigente_hasta' => now()->addDays(10)->toDateString(),
            'detalles' => [['producto_id' => $producto->getKey(), 'cantidad' => '2']],
        ])->assertCreated()
            ->assertJsonPath('cotizacion.moneda', 'USD')
            ->assertJsonPath('cotizacion.tipo_cambio', '3.425000')
            ->assertJsonPath('cotizacion.detalles.0.precio_unitario', '2.9200000000')
            ->assertJsonPath('cotizacion.subtotal', '5.8400000000');
    }

    public function test_moneda_de_cotizacion_debe_coincidir_con_la_lista_de_precios(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'COT-MONEDA-LISTA');
        $lista = $this->crearLista($token, $producto->getKey());

        $this->solicitudConToken($token)->postJson('/api/cotizaciones', [
            'tercero_id' => $cliente->getKey(),
            'lista_precio_id' => $lista,
            'moneda' => 'PEN',
            'fecha' => now()->toDateString(),
            'vigente_hasta' => now()->addDays(10)->toDateString(),
            'detalles' => [['producto_id' => $producto->getKey(), 'cantidad' => '1']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['moneda']);

        $this->assertDatabaseCount('cotizaciones_venta', 0);
    }

    public function test_falla_de_consulta_sunat_no_crea_una_cotizacion(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'COT-SUNAT-OFF');
        $fecha = now()->toDateString();
        $consultaSunat = Mockery::mock(TipoCambioSunatService::class);
        $consultaSunat->shouldReceive('consultar')->once()->andThrow(new TipoCambioSunatNoDisponibleException('No disponible'));
        $this->app->instance(TipoCambioSunatService::class, $consultaSunat);

        $this->solicitudConToken($token)->postJson('/api/cotizaciones', [
            'tercero_id' => $cliente->getKey(),
            'moneda' => 'USD',
            'fecha' => $fecha,
            'vigente_hasta' => now()->addDays(10)->toDateString(),
            'detalles' => [['producto_id' => $producto->getKey(), 'cantidad' => '1']],
        ])->assertStatus(503)->assertJsonPath('code', 'tipo_cambio_sunat_no_disponible');

        $this->assertDatabaseCount('cotizaciones_venta', 0);
    }

    public function test_cotizacion_bonificada_se_convierte_a_pedido_con_cantidades_y_precio_cobrable(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'COT-BONIF');
        $cotizacion = $this->solicitudConToken($token)->postJson('/api/cotizaciones', [
            'tercero_id' => $cliente->getKey(),
            'fecha' => now()->toDateString(),
            'vigente_hasta' => now()->addDays(10)->toDateString(),
            'detalles' => [[
                'producto_id' => $producto->getKey(),
                'cantidad' => '4',
                'cantidad_bonificada' => '1',
            ]],
        ])->assertCreated()
            ->assertJsonPath('cotizacion.detalles.0.cantidad', '4.000000')
            ->assertJsonPath('cotizacion.detalles.0.cantidad_bonificada', '1.000000')
            ->assertJsonPath('cotizacion.subtotal', '30.0000000000')
            ->json('cotizacion');

        $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacion['id'].'/aceptar')->assertOk();
        $pedido = $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacion['id'].'/convertir')
            ->assertOk()
            ->assertJsonPath('pedido.detalles.0.cantidad', '4.000000')
            ->assertJsonPath('pedido.detalles.0.cantidad_bonificada', '1.000000')
            ->assertJsonPath('pedido.subtotal', '30.0000000000')
            ->json('pedido');

        $this->assertDatabaseHas('pedido_venta_detalles', [
            'id' => $pedido['detalles'][0]['id'],
            'cantidad' => '4.000000',
            'cantidad_bonificada' => '1.000000',
        ]);
    }

    public function test_cantidades_de_cotizacion_admiten_seis_decimales_y_rechazan_siete(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'COT-PRECISION');
        $fechas = [
            'fecha' => now()->toDateString(),
            'vigente_hasta' => now()->addDays(10)->toDateString(),
        ];

        $this->solicitudConToken($token)->postJson('/api/cotizaciones', $fechas + [
            'tercero_id' => $cliente->id,
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '1.0000001']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['detalles.0.cantidad']);
        $this->assertDatabaseCount('cotizaciones_venta', 0);

        $this->solicitudConToken($token)->postJson('/api/cotizaciones', $fechas + [
            'tercero_id' => $cliente->id,
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '1.123456']],
        ])->assertCreated()
            ->assertJsonPath('cotizacion.detalles.0.cantidad', '1.123456');
    }

    public function test_acepta_y_convierte_una_vez_preservando_la_fotografia_de_precios(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'COT-CONVERTIR');
        $lista = $this->crearLista($token, $producto->id);
        $cotizacion = $this->crearCotizacion($token, $cliente->id, $producto->id, 'COT-USD-002', $lista, '3.750000');
        $producto->unidadMedida()->firstOrFail()->forceFill(['codigo_sunat' => 'KGM'])->save();

        $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacion->id.'/aceptar')
            ->assertOk()->assertJsonPath('cotizacion.estado', 'aceptada');

        $producto->forceFill(['precio_venta' => '200.00'])->save();
        $this->solicitudConToken($token)->putJson('/api/listas-precios/'.$lista, [
            'detalles' => [['producto_id' => $producto->id, 'precio_unitario' => '99.99']],
        ])->assertOk();

        $conversion = $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacion->id.'/convertir', [
            'numero_pedido' => 'PV-COT-002',
        ])->assertOk()
            ->assertJsonPath('pedido.numero', 'PV-000001')
            ->assertJsonPath('pedido.cotizacion_venta_id', $cotizacion->id)
            ->assertJsonPath('pedido.moneda', 'USD')
            ->assertJsonPath('pedido.tipo_cambio', '3.750000')
            ->assertJsonPath('pedido.subtotal', '20.6300000000')
            ->assertJsonPath('pedido.detalles.0.precio_unitario', '8.2500000000')
            ->assertJsonPath('pedido.detalles.0.codigo_unidad_sunat', 'NIU');

        $pedidoId = $conversion->json('pedido.id');
        $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacion->id.'/convertir')
            ->assertOk()->assertJsonPath('pedido.id', $pedidoId)->assertJsonPath('pedido.numero', 'PV-000001');

        $this->assertDatabaseCount('pedidos_venta', 1);
        $this->assertDatabaseCount('pedido_venta_detalles', 1);
        $this->assertDatabaseCount('operaciones_inventario', 0);
        $this->assertDatabaseHas('cotizaciones_venta', ['id' => $cotizacion->id, 'estado' => 'convertida']);
        $this->assertDatabaseHas('pedidos_venta', [
            'id' => $pedidoId,
            'empresa_id' => $empresa->id,
            'cotizacion_venta_id' => $cotizacion->id,
        ]);
    }

    public function test_credito_de_cotizacion_copia_cuotas_y_vencimientos_al_pedido(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'COT-CUOTAS');

        $respuesta = $this->solicitudConToken($token)->postJson('/api/cotizaciones', [
            'numero' => 'COT-CREDITO-001',
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'vigente_hasta' => '2026-12-31',
            'condicion_pago' => 'credito',
            'cuotas' => [
                ['fecha_vencimiento' => '2026-12-30', 'porcentaje' => '33.3333'],
                ['fecha_vencimiento' => '2027-01-15', 'porcentaje' => '33.3333'],
                ['fecha_vencimiento' => '2027-02-15', 'porcentaje' => '33.3334'],
            ],
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '1']],
        ])->assertCreated()
            ->assertJsonPath('cotizacion.condicion_pago', 'credito')
            ->assertJsonPath('cotizacion.total', '10.0000000000')
            ->assertJsonPath('cotizacion.cuotas.0.importe', '3.3300000000')
            ->assertJsonPath('cotizacion.cuotas.1.importe', '3.3300000000')
            ->assertJsonPath('cotizacion.cuotas.2.importe', '3.3400000000');

        $cotizacionId = $respuesta->json('cotizacion.id');
        $this->solicitudConToken($token)->getJson('/api/cotizaciones/'.$cotizacionId)
            ->assertOk()
            ->assertJsonPath('cotizacion.cuotas.2.fecha_vencimiento', '2027-02-15')
            ->assertJsonPath('cotizacion.cuotas.2.importe', '3.3400000000');

        $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacionId.'/aceptar')->assertOk();
        $conversion = $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacionId.'/convertir', [
            'numero_pedido' => 'PV-CREDITO-COT-001',
        ])->assertOk()
            ->assertJsonPath('pedido.condicion_pago', 'credito')
            ->assertJsonPath('pedido.cuotas.0.fecha_vencimiento', '2026-12-30')
            ->assertJsonPath('pedido.cuotas.2.fecha_vencimiento', '2027-02-15')
            ->assertJsonPath('pedido.cuotas.2.importe', '3.3400000000');

        $this->assertDatabaseHas('pedido_venta_cuotas', [
            'empresa_id' => $empresa->id,
            'pedido_venta_id' => $conversion->json('pedido.id'),
            'numero' => 3,
            'importe' => '3.3400000000',
        ]);
    }

    public function test_cotizacion_de_servicio_conserva_su_tipo_al_convertirse_y_no_mueve_inventario(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $servicio] = $this->prepararClienteYProducto($empresa, 'COT-SERVICIO');
        $servicio->forceFill(['tipo' => 'servicio', 'controla_existencias' => false])->save();

        $creacion = $this->solicitudConToken($token)->postJson('/api/cotizaciones', [
            'numero' => 'COT-SERVICIO-001',
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'vigente_hasta' => '2026-12-31',
            'detalles' => [['producto_id' => $servicio->id, 'cantidad' => '2']],
        ])->assertCreated()
            ->assertJsonPath('cotizacion.detalles.0.tipo_producto', 'servicio');
        $cotizacionId = $creacion->json('cotizacion.id');

        $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacionId.'/aceptar')->assertOk();
        $conversion = $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacionId.'/convertir', [
            'numero_pedido' => 'PV-COT-SERVICIO-001',
        ])->assertOk()
            ->assertJsonPath('pedido.detalles.0.tipo_producto', 'servicio');

        $pedidoId = $conversion->json('pedido.id');
        $detalleId = $conversion->json('pedido.detalles.0.id');
        $this->assertDatabaseCount('operaciones_inventario', 0);
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/aprobar')->assertOk();
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/servicios', [
            'numero' => 'ENT-COT-SERVICIO-001',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalleId, 'cantidad' => '2']],
        ])->assertCreated();

        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedidoId, 'estado' => 'despachado']);
        $this->assertDatabaseHas('pedido_venta_detalles', [
            'id' => $detalleId,
            'tipo_producto' => 'servicio',
            'cantidad_atendida' => '2.0000',
        ]);
        $this->assertDatabaseCount('operaciones_inventario', 0);
    }

    public function test_cotizacion_conserva_snapshot_de_impuesto_al_cambiar_la_configuracion(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'COT-IMPUESTO');
        $producto->forceFill(['tipo_afectacion_tributaria' => 'gravado'])->save();

        $creacion = $this->solicitudConToken($token)->postJson('/api/cotizaciones', [
            'numero' => 'COT-IMPUESTO-001',
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'vigente_hasta' => '2026-12-31',
            'descuento_documento_porcentaje' => '10.0000',
            'detalles' => [[
                'producto_id' => $producto->id,
                'cantidad' => '1',
                'porcentaje_descuento' => '10.0000',
            ]],
        ])->assertCreated()
            ->assertJsonPath('cotizacion.total_descuento', '1.9000000000')
            ->assertJsonPath('cotizacion.base_imponible', '8.1000000000')
            ->assertJsonPath('cotizacion.total_impuesto', '1.4600000000')
            ->assertJsonPath('cotizacion.total', '9.5600000000')
            ->assertJsonPath('cotizacion.detalles.0.porcentaje_impuesto', '18.0000');
        $cotizacionId = $creacion->json('cotizacion.id');

        $this->solicitudConToken($token)->putJson('/api/configuracion/afectaciones-tributarias', [
            'afectaciones' => [
                'gravado' => ['nombre' => 'Gravado IGV', 'porcentaje' => '5.0000', 'activo' => true],
                'exonerado' => ['nombre' => 'Exonerado', 'porcentaje' => '0.0000', 'activo' => true],
                'inafecto' => ['nombre' => 'Inafecto', 'porcentaje' => '0.0000', 'activo' => true],
            ],
        ])->assertOk()->assertJsonPath('afectaciones.gravado.porcentaje', '5.0000');

        $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacionId.'/aceptar')->assertOk();
        $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacionId.'/convertir', [
            'descuento_documento_porcentaje' => '100.0000',
        ])->assertUnprocessable();
        $conversion = $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacionId.'/convertir', [
            'numero_pedido' => 'PV-COT-IMPUESTO-001',
        ])->assertOk()
            ->assertJsonPath('pedido.total_descuento', '1.9000000000')
            ->assertJsonPath('pedido.base_imponible', '8.1000000000')
            ->assertJsonPath('pedido.total_impuesto', '1.4600000000')
            ->assertJsonPath('pedido.total', '9.5600000000')
            ->assertJsonPath('pedido.detalles.0.porcentaje_impuesto', '18.0000');

        $nueva = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'numero' => 'PV-NUEVA-TASA-001',
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '1']],
        ])->assertCreated()
            ->assertJsonPath('pedido.total_impuesto', '0.5000000000')
            ->assertJsonPath('pedido.total', '10.5000000000')
            ->assertJsonPath('pedido.detalles.0.porcentaje_impuesto', '5.0000');

        $this->assertDatabaseHas('pedidos_venta', [
            'id' => $conversion->json('pedido.id'),
            'total_impuesto' => '1.4600000000',
        ]);
        $this->assertDatabaseHas('pedidos_venta', [
            'id' => $nueva->json('pedido.id'),
            'total_impuesto' => '0.5000000000',
        ]);
    }

    public function test_no_permite_contexto_manipulado_ni_acceso_a_cotizacion_de_otra_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [$clienteA, $productoA] = $this->prepararClienteYProducto($empresaA, 'COT-A');
        $cotizacionA = $this->crearCotizacion($tokenA, $clienteA->id, $productoA->id, 'COT-A-001');

        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        $this->solicitudConToken($tokenB)->getJson('/api/cotizaciones/'.$cotizacionA->id)->assertNotFound();
        $this->solicitudConToken($tokenB)->postJson('/api/cotizaciones', [
            'empresa_id' => $empresaA->id,
            'numero' => 'COT-B-001',
            'tercero_id' => $clienteA->id,
            'fecha' => now()->toDateString(),
            'vigente_hasta' => now()->addDays(5)->toDateString(),
            'detalles' => [['producto_id' => $productoA->id, 'cantidad' => '1']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id', 'tercero_id', 'detalles.0.producto_id']);

        $this->solicitudConToken($tokenA)->getJson('/api/cotizaciones?empresa_id='.$empresaB->id)
            ->assertUnprocessable()->assertJsonValidationErrors('empresa_id');
        $this->assertDatabaseCount('cotizaciones_venta', 1);
    }

    public function test_no_acepta_cotizacion_vencida_y_protege_rutas_sin_autenticacion_o_sin_empresa(): void
    {
        [$usuario, , $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto(Empresa::query()->firstOrFail(), 'COT-VENCIDA');
        $vencida = $this->solicitudConToken($token)->postJson('/api/cotizaciones', [
            'numero' => 'COT-VENCIDA-001',
            'tercero_id' => $cliente->id,
            'fecha' => now()->subDays(5)->toDateString(),
            'vigente_hasta' => now()->subDay()->toDateString(),
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '1']],
        ])->assertCreated()->json('cotizacion.id');

        $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$vencida.'/aceptar')->assertStatus(409);
        $this->assertDatabaseHas('cotizaciones_venta', ['id' => $vencida, 'estado' => 'borrador']);

        $tokenSinEmpresa = $usuario->createToken('sin-empresa')->plainTextToken;
        $this->solicitudConToken($tokenSinEmpresa)->getJson('/api/cotizaciones')->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken('token-invalido')->getJson('/api/cotizaciones')->assertUnauthorized();
    }

    public function test_no_convierte_sin_aceptacion_ni_deja_parcialmente_convertida_si_falla(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'COT-ROLLBACK');
        $cotizacion = $this->crearCotizacion($token, $cliente->id, $producto->id, 'COT-ROLLBACK-001');

        $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacion->id.'/convertir', [
            'numero_pedido' => 'PV-NO-ACEPTADA',
        ])->assertStatus(409);
        $this->assertDatabaseCount('pedidos_venta', 0);

        $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacion->id.'/aceptar')->assertOk();
        $producto->forceFill(['activo' => false])->save();
        $this->solicitudConToken($token)->postJson('/api/cotizaciones/'.$cotizacion->id.'/convertir', [
            'numero_pedido' => 'PV-PRODUCTO-INACTIVO',
        ])->assertStatus(409);

        $this->assertDatabaseCount('pedidos_venta', 0);
        $this->assertDatabaseHas('cotizaciones_venta', ['id' => $cotizacion->id, 'estado' => 'aceptada']);
    }

    public function test_miembro_sin_permiso_no_puede_crear_cotizaciones(): void
    {
        [, $empresa, $tokenAdmin] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'COT-SIN-PERMISO');
        $miembro = User::factory()->create();
        $empresa->usuarios()->attach($miembro->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenMiembro = $this->crearToken($miembro, $empresa, 'miembro');

        $this->solicitudConToken($tokenMiembro)->postJson('/api/cotizaciones', [
            'numero' => 'COT-SIN-PERMISO-001',
            'tercero_id' => $cliente->id,
            'fecha' => now()->toDateString(),
            'vigente_hasta' => now()->addDays(5)->toDateString(),
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '1']],
        ])->assertForbidden();

        $this->assertDatabaseCount('cotizaciones_venta', 0);
        $this->solicitudConToken($tokenAdmin)->getJson('/api/cotizaciones')->assertOk();
    }

    public function test_roles_iniciales_reciben_permisos_de_cotizaciones_segun_su_responsabilidad(): void
    {
        [, $empresa] = $this->prepararAdministrador();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $vendedor = Role::query()->where('empresa_id', $empresa->id)->where('codigo_sistema', 'vendedor')->firstOrFail();
            $supervisor = Role::query()->where('empresa_id', $empresa->id)->where('codigo_sistema', 'supervisor')->firstOrFail();
            $consulta = Role::query()->where('empresa_id', $empresa->id)->where('codigo_sistema', 'consulta')->firstOrFail();

            $this->assertTrue($vendedor->hasPermissionTo('ventas.cotizaciones.crear'));
            $this->assertTrue($vendedor->hasPermissionTo('ventas.cotizaciones.convertir'));
            $this->assertFalse($vendedor->hasPermissionTo('ventas.cotizaciones.anular'));
            $this->assertTrue($supervisor->hasPermissionTo('ventas.cotizaciones.registrar_respuesta'));
            $this->assertFalse($supervisor->hasPermissionTo('ventas.cotizaciones.crear'));
            $this->assertTrue($consulta->hasPermissionTo('ventas.cotizaciones.ver'));
            $this->assertFalse($consulta->hasPermissionTo('ventas.cotizaciones.convertir'));
        } finally {
            $this->registrar->setPermissionsTeamId(null);
        }
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa Cotizaciones '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin')];
    }

    private function prepararClienteYProducto(Empresa $empresa, string $prefijo): array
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
            'codigo_sunat' => 'NIU',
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

        return [$cliente, $producto];
    }

    private function crearLista(string $token, int $productoId): int
    {
        return $this->solicitudConToken($token)->postJson('/api/listas-precios', [
            'codigo' => 'USD-'.$this->documento,
            'nombre' => 'Lista cotizaciones USD',
            'moneda' => 'USD',
            'vigente_desde' => '2026-01-01',
            'detalles' => [['producto_id' => $productoId, 'precio_unitario' => '8.25']],
        ])->assertCreated()->json('lista_precio.id');
    }

    private function crearCotizacion(string $token, int $clienteId, int $productoId, string $numero, ?int $listaId = null, ?string $tipoCambio = null): CotizacionVenta
    {
        $datos = [
            'numero' => $numero,
            'tercero_id' => $clienteId,
            'fecha' => now()->toDateString(),
            'vigente_hasta' => now()->addDays(10)->toDateString(),
            'detalles' => [['producto_id' => $productoId, 'cantidad' => '2.5']],
        ];

        if ($listaId !== null) {
            $datos['lista_precio_id'] = $listaId;
        }
        if ($tipoCambio !== null) {
            $datos['tipo_cambio'] = $tipoCambio;
        }

        $id = $this->solicitudConToken($token)->postJson('/api/cotizaciones', $datos)
            ->assertCreated()->json('cotizacion.id');

        return CotizacionVenta::query()->findOrFail($id);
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
