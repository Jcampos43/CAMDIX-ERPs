<?php

namespace Tests\Feature;

use App\Models\DespachoVenta;
use App\Models\DespachoVentaDetalle;
use App\Models\Empresa;
use App\Models\EntregaServicioVenta;
use App\Models\EntregaServicioVentaDetalle;
use App\Models\PedidoVenta;
use App\Models\Producto;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use LogicException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class VentasApiTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    private int $documento = 93300000000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registrar = app(PermissionRegistrar::class);
        $this->registrar->setPermissionsTeamId(null);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->registrar->setPermissionsTeamId(null);

        parent::tearDown();
    }

    public function test_consulta_tipo_de_cambio_sunat_usa_la_publicacion_mas_reciente_aplicable_y_devuelve_compra_y_venta(): void
    {
        Carbon::setTestNow('2026-12-28 12:00:00');
        [, , $token] = $this->prepararAdministrador();
        Http::fake([
            'https://estadisticas.bcrp.gob.pe/estadisticas/series/api/PD04639PD-PD04640PD/json/*' => Http::response([
                'config' => ['series' => [
                    ['name' => 'Tipo de cambio - TC Sistema bancario SBS (S/ por US$) - Compra'],
                    ['name' => 'Tipo de cambio - TC Sistema bancario SBS (S/ por US$) - Venta'],
                ]],
                'periods' => [
                    ['name' => '24.Dic.26', 'values' => ['3.410', '3.420']],
                    ['name' => '25.Dic.26', 'values' => ['n.d.', 'n.d.']],
                    ['name' => '26.Dic.26', 'values' => ['3.415', '3.425']],
                ],
            ]),
        ]);

        $this->solicitudConToken($token)->getJson('/api/ventas/tipo-cambio/sunat?fecha=2026-12-27&moneda=USD')
            ->assertOk()
            ->assertJsonPath('tipo_cambio.moneda_origen', 'USD')
            ->assertJsonPath('tipo_cambio.moneda_destino', 'PEN')
            ->assertJsonPath('tipo_cambio.fecha_solicitada', '2026-12-27')
            ->assertJsonPath('tipo_cambio.fecha_publicada', '2026-12-26')
            ->assertJsonPath('tipo_cambio.compra', '3.4150000000')
            ->assertJsonPath('tipo_cambio.venta', '3.4250000000')
            ->assertJsonPath('tipo_cambio.fuente', 'BCRPData-SBS')
            ->assertJsonPath('tipo_cambio.estado', 'sin_publicacion')
            ->assertJsonPath('tipo_cambio.resolucion', 'ultima_publicacion_anterior_explicita');

        $this->solicitudConToken($token)->getJson('/api/ventas/tipo-cambio/sunat?fecha=2026-12-25&moneda=USD')
            ->assertOk()
            ->assertJsonPath('tipo_cambio.fecha_publicada', '2026-12-24')
            ->assertJsonPath('tipo_cambio.compra', '3.4100000000');

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'GET'
            && str_contains($request->url(), 'estadisticas/series/api/PD04639PD-PD04640PD/json/2026-12-01/2026-12-28'));
    }

    public function test_consulta_tipo_de_cambio_sunat_requiere_autenticacion_y_responde_controladamente_si_no_hay_publicacion_parseable(): void
    {
        $this->getJson('/api/ventas/tipo-cambio/sunat?fecha=2026-12-27&moneda=USD')->assertUnauthorized();

        [, , $token] = $this->prepararAdministrador();
        Http::fake([
            'https://estadisticas.bcrp.gob.pe/estadisticas/series/api/PD04639PD-PD04640PD/json/*' => Http::response('', 503),
        ]);

        $this->solicitudConToken($token)->getJson('/api/ventas/tipo-cambio/sunat?fecha=2026-12-27&moneda=USD')
            ->assertStatus(503)
            ->assertJsonPath('code', 'tipo_cambio_sunat_no_disponible');

        $this->solicitudConToken($token)->getJson('/api/ventas/tipo-cambio/sunat?fecha=2026-12-27&moneda=EUR')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('moneda');
        $this->solicitudConToken($token)->getJson('/api/ventas/tipo-cambio/sunat?fecha=2026-12-27&moneda=USD&empresa_id=999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('empresa_id');

        [, $empresa] = $this->prepararAdministrador();
        $consulta = $this->agregarMiembroConRol($empresa, 'consulta');
        $tokenConsulta = $this->crearToken($consulta, $empresa, 'consulta');
        $this->solicitudConToken($tokenConsulta)
            ->getJson('/api/ventas/tipo-cambio/sunat?fecha=2026-12-27&moneda=USD')
            ->assertForbidden();
    }

    public function test_crea_y_edita_borrador_con_precio_del_catalogo_sin_aceptar_precio_cliente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'PRECIO');

        $payload = [
            'numero' => 'PV-001',
            'tercero_id' => $cliente->id,
            'empresa_id' => $empresa->id + 100,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $producto->id,
                'cantidad' => '3',
                'precio_unitario' => '0.01',
            ]],
        ];
        $this->solicitudConToken($token)->postJson('/api/ventas', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id', 'detalles.0.precio_unitario']);
        $this->assertDatabaseCount('pedidos_venta', 0);

        unset($payload['empresa_id']);
        unset($payload['detalles'][0]['precio_unitario']);
        $this->solicitudConToken($token)->postJson('/api/ventas', $payload)
            ->assertCreated()
            ->assertJsonPath('pedido.empresa_id', $empresa->id)
            ->assertJsonPath('pedido.numero', 'PV-000001')
            ->assertJsonPath('pedido.moneda', 'PEN')
            ->assertJsonPath('pedido.estado', 'borrador')
            ->assertJsonPath('pedido.subtotal', '30.0000000000')
            ->assertJsonPath('pedido.detalles.0.precio_unitario', '10.0000000000');

        $this->solicitudConToken($token)->postJson('/api/ventas', [
            'numero' => 'PV-001',
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '1']],
        ])->assertCreated()->assertJsonPath('pedido.numero', 'PV-000002');

        $this->assertDatabaseCount('pedidos_venta', 2);
        $pedido = PedidoVenta::query()->where('numero', 'PV-000001')->firstOrFail();
        $this->assertDatabaseCount('operaciones_inventario', 0);

        $producto->forceFill(['precio_venta' => '12.50'])->save();
        $this->solicitudConToken($token)->patchJson('/api/ventas/'.$pedido->id, [
            'observacion' => 'Revisar disponibilidad',
            'detalles' => [[
                'producto_id' => $producto->id,
                'cantidad' => '2',
            ]],
        ])->assertOk()
            ->assertJsonPath('pedido.observacion', 'Revisar disponibilidad')
            ->assertJsonPath('pedido.subtotal', '25.0000000000')
            ->assertJsonPath('pedido.detalles.0.precio_unitario', '12.5000000000');

        $this->solicitudConToken($token)->getJson('/api/ventas?estado=borrador')
            ->assertOk()->assertJsonPath('pedidos.total', 2);
    }

    public function test_cantidades_de_venta_admiten_seis_decimales_y_rechazan_siete(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'PRECISION');

        $this->solicitudConToken($token)->postJson('/api/ventas', [
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '1.0000001']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['detalles.0.cantidad']);
        $this->assertDatabaseCount('pedidos_venta', 0);

        $respuesta = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '1.123456']],
        ])->assertCreated()
            ->assertJsonPath('pedido.detalles.0.cantidad', '1.123456');

        $this->assertDatabaseHas('pedido_venta_detalles', [
            'id' => $respuesta->json('pedido.detalles.0.id'),
            'cantidad' => '1.123456',
        ]);
    }

    public function test_numeracion_separa_tipos_y_revierte_reservas_de_documentos_fallidos(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'SERIES');
        $fecha = '2026-12-07';
        $detalle = [['producto_id' => $producto->id, 'cantidad' => '1']];

        $this->solicitudConToken($token)->postJson('/api/ventas', [
            'numero' => 'CLIENTE-NO-ELIGE-PV',
            'tercero_id' => $cliente->id,
            'fecha' => $fecha,
            'condicion_pago' => 'credito',
            'detalles' => $detalle,
        ])->assertUnprocessable()->assertJsonValidationErrors(['cuotas']);
        $this->assertDatabaseCount('series_documentos', 0);

        $primerPedido = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'numero' => 'CLIENTE-NO-ELIGE-PV',
            'tercero_id' => $cliente->id,
            'fecha' => $fecha,
            'detalles' => $detalle,
        ])->assertCreated()
            ->assertJsonPath('pedido.numero', 'PV-000001')
            ->assertJsonPath('pedido.correlativo', 1);

        $this->solicitudConToken($token)->postJson('/api/ventas', [
            'tercero_id' => $cliente->id,
            'fecha' => $fecha,
            'detalles' => $detalle,
        ])->assertCreated()
            ->assertJsonPath('pedido.numero', 'PV-000002')
            ->assertJsonPath('pedido.correlativo', 2);

        $this->solicitudConToken($token)->postJson('/api/cotizaciones', [
            'numero' => 'CLIENTE-NO-ELIGE-COT',
            'tercero_id' => $cliente->id,
            'fecha' => $fecha,
            'vigente_hasta' => '2026-12-31',
            'detalles' => $detalle,
        ])->assertCreated()
            ->assertJsonPath('cotizacion.numero', 'COT-000001')
            ->assertJsonPath('cotizacion.correlativo', 1);

        $this->assertDatabaseHas('series_documentos', [
            'empresa_id' => $empresa->id,
            'tipo_documento' => 'pedido_venta',
            'codigo_serie' => 'PV',
            'ultimo_correlativo' => 2,
            'predeterminada' => true,
        ]);
        $this->assertDatabaseHas('series_documentos', [
            'empresa_id' => $empresa->id,
            'tipo_documento' => 'cotizacion_venta',
            'codigo_serie' => 'COT',
            'ultimo_correlativo' => 1,
            'predeterminada' => true,
        ]);
        $this->assertDatabaseHas('pedidos_venta', [
            'id' => $primerPedido->json('pedido.id'),
            'serie_documento_id' => $primerPedido->json('pedido.serie_documento_id'),
            'correlativo' => 1,
        ]);
    }

    public function test_series_solo_se_administran_dentro_de_la_empresa_activa(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        $usuarioB = User::factory()->create();
        $empresaB = Empresa::create([
            'razon_social' => 'Empresa Series B '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresaB->usuarios()->attach($usuarioB->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresaB, $usuarioB);
        $tokenB = $this->crearToken($usuarioB, $empresaB, 'admin-b');

        $serieAjena = $this->solicitudConToken($tokenB)->postJson('/api/ventas/series', [
            'tipo_documento' => 'pedido_venta',
            'codigo_serie' => 'B001',
        ])->assertCreated()->json('serie.id');

        $this->solicitudConToken($token)->getJson('/api/ventas/series')
            ->assertOk()->assertJsonCount(0, 'series');
        $this->solicitudConToken($token)->patchJson('/api/ventas/series/'.$serieAjena, [
            'activo' => false,
        ])->assertNotFound();

        $vendedor = $this->agregarMiembroConRol($empresa, 'vendedor');
        $tokenVendedor = $this->crearToken($vendedor, $empresa, 'vendedor');
        $this->solicitudConToken($tokenVendedor)->getJson('/api/ventas/series')->assertForbidden();

        $seriePropia = $this->solicitudConToken($token)->postJson('/api/ventas/series', [
            'tipo_documento' => 'pedido_venta',
            'codigo_serie' => 'A001',
            'predeterminada' => true,
            'longitud_correlativo' => 4,
        ])->assertCreated()->assertJsonPath('serie.predeterminada', true)
            ->assertJsonPath('serie.empresa_id', $empresa->id)
            ->json('serie.id');

        $this->solicitudConToken($token)->patchJson('/api/ventas/series/'.$seriePropia, [
            'activo' => false,
            'predeterminada' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors(['predeterminada']);

        $this->assertDatabaseHas('series_documentos', [
            'id' => $seriePropia,
            'empresa_id' => $empresa->id,
            'codigo_serie' => 'A001',
            'predeterminada' => true,
            'activo' => true,
        ]);
    }

    public function test_pedido_usa_precio_historico_de_lista_y_guarda_moneda_y_tipo_de_cambio(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'LISTA-VENTA');
        $lista = $this->solicitudConToken($token)->postJson('/api/listas-precios', [
            'codigo' => 'USD-2026',
            'nombre' => 'Lista en dólares',
            'moneda' => 'USD',
            'vigente_desde' => '2026-12-01',
            'detalles' => [['producto_id' => $producto->id, 'precio_unitario' => '8.25']],
        ])->assertCreated()->json('lista_precio.id');

        $base = [
            'numero' => 'PV-USD-001',
            'tercero_id' => $cliente->id,
            'lista_precio_id' => $lista,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '2']],
        ];

        $this->solicitudConToken($token)->postJson('/api/ventas', $base)
            ->assertUnprocessable()->assertJsonValidationErrors('tipo_cambio');
        $this->assertDatabaseCount('pedidos_venta', 0);

        $creacion = $this->solicitudConToken($token)->postJson('/api/ventas', $base + ['tipo_cambio' => '3.750000']);
        $creacion->assertCreated()
            ->assertJsonPath('pedido.lista_precio_id', $lista)
            ->assertJsonPath('pedido.moneda', 'USD')
            ->assertJsonPath('pedido.tipo_cambio', '3.750000')
            ->assertJsonPath('pedido.subtotal', '16.5000000000')
            ->assertJsonPath('pedido.detalles.0.precio_unitario', '8.2500000000');

        $producto->forceFill(['precio_venta' => '20.00'])->save();
        $this->solicitudConToken($token)->patchJson('/api/ventas/'.$creacion->json('pedido.id'), [
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '3']],
        ])->assertOk()
            ->assertJsonPath('pedido.subtotal', '24.7500000000')
            ->assertJsonPath('pedido.detalles.0.precio_unitario', '8.2500000000');
    }

    public function test_descuentos_por_linea_documento_e_impuestos_generan_totales_y_snapshots(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $productoGravado] = $this->prepararClienteYProducto($empresa, 'IMPUESTO-GRAVADO');
        [, $productoExonerado] = $this->prepararClienteYProducto($empresa, 'IMPUESTO-EXONERADO');
        $productoGravado->forceFill(['tipo_afectacion_tributaria' => 'gravado'])->save();
        $productoExonerado->forceFill([
            'precio_venta' => '5.00',
            'tipo_afectacion_tributaria' => 'exonerado',
        ])->save();

        $respuesta = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'numero' => 'PV-IMPUESTOS-001',
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'descuento_documento_porcentaje' => '10.0000',
            'detalles' => [
                ['producto_id' => $productoGravado->id, 'cantidad' => '2', 'porcentaje_descuento' => '10.0000'],
                ['producto_id' => $productoExonerado->id, 'cantidad' => '2'],
            ],
        ]);
        $respuesta->assertCreated()
            ->assertJsonPath('pedido.subtotal', '30.0000000000')
            ->assertJsonPath('pedido.total_descuento', '4.8000000000')
            ->assertJsonPath('pedido.base_imponible', '25.2000000000')
            ->assertJsonPath('pedido.detalles.0.descuento_documento', '1.8000000000')
            ->assertJsonPath('pedido.detalles.1.descuento_documento', '1.0000000000')
            ->assertJsonPath('pedido.total_impuesto', '2.9200000000')
            ->assertJsonPath('pedido.total', '28.1200000000')
            ->assertJsonPath('pedido.detalles.0.tipo_afectacion_tributaria', 'gravado')
            ->assertJsonPath('pedido.detalles.0.porcentaje_impuesto', '18.0000')
            ->assertJsonPath('pedido.detalles.0.descuento', '2.0000000000')
            ->assertJsonPath('pedido.detalles.0.descuento_documento', '1.8000000000')
            ->assertJsonPath('pedido.detalles.0.base_imponible', '16.2000000000')
            ->assertJsonPath('pedido.detalles.0.impuesto', '2.9200000000')
            ->assertJsonPath('pedido.detalles.1.nombre_afectacion_tributaria', 'Exonerado')
            ->assertJsonPath('pedido.detalles.1.impuesto', '0.0000000000');

        $this->assertDatabaseHas('pedidos_venta', [
            'id' => $respuesta->json('pedido.id'),
            'total' => '28.1200000000',
        ]);
    }

    public function test_usuario_sin_permiso_no_puede_aplicar_descuentos(): void
    {
        [, $empresa] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'SIN-DESCUENTO');
        $vendedor = $this->agregarMiembroConRol($empresa, 'vendedor');
        $tokenVendedor = $this->crearToken($vendedor, $empresa, 'vendedor-sin-descuento');

        $this->solicitudConToken($tokenVendedor)->postJson('/api/ventas', [
            'numero' => 'PV-DESCUENTO-NO-AUTORIZADO',
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '1', 'porcentaje_descuento' => '5.0000']],
        ])->assertForbidden();

        $this->assertDatabaseCount('pedidos_venta', 0);
    }

    public function test_usuario_sin_permiso_no_puede_crear_ni_eliminar_bonificaciones_al_editar(): void
    {
        [, $empresa, $tokenAdmin] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'SIN-BONIFICACION');
        $pedido = $this->solicitudConToken($tokenAdmin)->postJson('/api/ventas', [
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '2', 'cantidad_bonificada' => '1']],
        ])->assertCreated()->json('pedido');
        $vendedor = $this->agregarMiembroConRol($empresa, 'vendedor');
        $tokenVendedor = $this->crearToken($vendedor, $empresa, 'vendedor-sin-bonificacion');

        $this->solicitudConToken($tokenVendedor)->postJson('/api/ventas', [
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $producto->id,
                'cantidad' => '2',
                'cantidad_bonificada' => '1',
            ]],
        ])->assertForbidden();

        $this->solicitudConToken($tokenVendedor)->patchJson('/api/ventas/'.$pedido['id'], [
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '2']],
        ])->assertForbidden();

        $this->assertDatabaseCount('pedidos_venta', 1);
        $this->assertDatabaseHas('pedido_venta_detalles', [
            'id' => $pedido['detalles'][0]['id'],
            'cantidad_bonificada' => '1.000000',
        ]);
    }

    public function test_credito_distribuye_cuotas_a_dos_decimales_y_rechaza_importes_del_cliente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, 'CUOTAS');
        $comun = [
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'condicion_pago' => 'credito',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '1']],
        ];

        $this->solicitudConToken($token)->postJson('/api/ventas', [
            ...$comun,
            'numero' => 'PV-CUOTAS-INVALIDAS',
            'cuotas' => [
                ['fecha_vencimiento' => '2026-12-20', 'porcentaje' => '33.0000'],
                ['fecha_vencimiento' => '2027-01-20', 'porcentaje' => '33.0000'],
                ['fecha_vencimiento' => '2027-02-20', 'porcentaje' => '33.0000'],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['cuotas']);

        $respuesta = $this->solicitudConToken($token)->postJson('/api/ventas', [
            ...$comun,
            'numero' => 'PV-CUOTAS-VALIDAS',
            'cuotas' => [
                ['fecha_vencimiento' => '2026-12-20', 'porcentaje' => '33.3333'],
                ['fecha_vencimiento' => '2027-01-20', 'porcentaje' => '33.3333'],
                ['fecha_vencimiento' => '2027-02-20', 'porcentaje' => '33.3334'],
            ],
        ])->assertCreated()
            ->assertJsonPath('pedido.condicion_pago', 'credito')
            ->assertJsonPath('pedido.cuotas.0.importe', '3.3300000000')
            ->assertJsonPath('pedido.cuotas.1.importe', '3.3300000000')
            ->assertJsonPath('pedido.cuotas.2.importe', '3.3400000000');

        $this->assertDatabaseCount('pedidos_venta', 1);
        $this->assertDatabaseHas('pedido_venta_cuotas', [
            'empresa_id' => $empresa->id,
            'pedido_venta_id' => $respuesta->json('pedido.id'),
            'numero' => 3,
            'fecha_vencimiento' => '2027-02-20',
            'importe' => '3.3400000000',
        ]);

        $this->solicitudConToken($token)->getJson('/api/ventas/'.$respuesta->json('pedido.id'))
            ->assertOk()
            ->assertJsonPath('pedido.cuotas.2.fecha_vencimiento', '2027-02-20')
            ->assertJsonPath('pedido.cuotas.2.importe', '3.3400000000');

        $this->solicitudConToken($token)->postJson('/api/ventas', [
            ...$comun,
            'numero' => 'PV-CUOTAS-IMPORTE-CLIENTE',
            'cuotas' => [
                ['fecha_vencimiento' => '2026-12-20', 'porcentaje' => '100.0000', 'importe' => '0.01'],
            ],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('pedidos_venta', 1);
    }

    public function test_aprueba_y_registra_despachos_parciales_en_kardex_al_costo_promedio(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararClienteProductoYAlmacen($empresa, 'DESPACHO');
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10',
            'costo_unitario' => '2.50',
        ])->assertCreated();

        $pedido = $this->crearPedido($token, $cliente, $producto, 'PV-PARCIAL', '6');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/aprobar')
            ->assertOk()->assertJsonPath('pedido.estado', 'aprobado');
        $detalle = $pedido->detalles()->firstOrFail();

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/despachos', [
            'numero' => 'DESP-001',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->id, 'cantidad' => '2']],
        ])->assertCreated()
            ->assertJsonPath('despacho.detalles.0.operacion_inventario.movimientos.0.tipo', 'salida')
            ->assertJsonPath('despacho.detalles.0.operacion_inventario.movimientos.0.costo_unitario', '2.5000000000');

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/despachos', [
            'numero' => 'DESP-001',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->id, 'cantidad' => '1']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['numero']);

        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedido->id, 'estado' => 'despacho_parcial']);
        $this->assertDatabaseHas('pedido_venta_detalles', ['id' => $detalle->id, 'cantidad_despachada' => '2.0000']);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '8.0000',
            'costo_promedio' => '2.5000000000',
        ]);

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/despachos', [
            'numero' => 'DESP-002',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->id, 'cantidad' => '4']],
        ])->assertCreated();

        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedido->id, 'estado' => 'despachado']);
        $this->assertDatabaseHas('pedido_venta_detalles', ['id' => $detalle->id, 'cantidad_despachada' => '6.0000']);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '4.0000',
            'costo_promedio' => '2.5000000000',
        ]);
        $this->assertDatabaseCount('despachos_venta', 2);
        $this->assertDatabaseCount('despacho_venta_detalles', 2);
        $this->assertDatabaseCount('movimientos_inventario', 3);

        $despacho = DespachoVenta::query()->firstOrFail();
        try {
            $despacho->forceFill(['observacion' => 'No modificar'])->save();
            $this->fail('El despacho publicado debe ser inmutable.');
        } catch (LogicException $exception) {
            $this->assertSame('Los despachos de venta son inmutables.', $exception->getMessage());
        }
        try {
            DespachoVentaDetalle::query()->firstOrFail()->delete();
            $this->fail('El detalle de despacho publicado debe ser inmutable.');
        } catch (LogicException $exception) {
            $this->assertSame('Los detalles de despacho son inmutables.', $exception->getMessage());
        }

        $this->solicitudConToken($token)->getJson('/api/ventas/'.$pedido->id.'/despachos')
            ->assertOk()->assertJsonPath('despachos.total', 2);
    }

    public function test_saldo_insuficiente_y_cantidad_mayor_al_pendiente_revierten_el_despacho(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararClienteProductoYAlmacen($empresa, 'SIN-STOCK');
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '2',
            'costo_unitario' => '1',
        ])->assertCreated();
        $pedido = $this->crearPedido($token, $cliente, $producto, 'PV-STOCK', '3');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/aprobar')->assertOk();
        $detalle = $pedido->detalles()->firstOrFail();

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/despachos', [
            'numero' => 'DESP-SIN-STOCK',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->id, 'cantidad' => '3']],
        ])->assertStatus(409);

        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedido->id, 'estado' => 'aprobado']);
        $this->assertDatabaseHas('pedido_venta_detalles', ['id' => $detalle->id, 'cantidad_despachada' => '0.0000']);
        $this->assertDatabaseCount('despachos_venta', 0);
        $this->assertDatabaseCount('despacho_venta_detalles', 0);
        $this->assertDatabaseCount('movimientos_inventario', 1);
        $this->assertDatabaseHas('existencias_almacen', ['empresa_id' => $empresa->id, 'cantidad' => '2.0000']);

        $pedidoConSaldo = $this->crearPedido($token, $cliente, $producto, 'PV-SALDO', '2');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoConSaldo->id.'/aprobar')->assertOk();
        $detalleSaldo = $pedidoConSaldo->detalles()->firstOrFail();
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoConSaldo->id.'/despachos', [
            'numero' => 'DESP-SALDO-1',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalleSaldo->id, 'cantidad' => '1']],
        ])->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoConSaldo->id.'/despachos', [
            'numero' => 'DESP-SALDO-2',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalleSaldo->id, 'cantidad' => '2']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['detalles.0.cantidad']);
        $this->assertDatabaseCount('despachos_venta', 1);
        $this->assertDatabaseHas('pedido_venta_detalles', ['id' => $detalleSaldo->id, 'cantidad_despachada' => '1.0000']);
    }

    public function test_cumple_servicios_parcialmente_sin_generar_movimientos_de_inventario(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $servicio] = $this->prepararClienteYProducto($empresa, 'SERVICIO');
        $servicio->forceFill(['tipo' => 'servicio', 'controla_existencias' => false])->save();
        $almacen = $empresa->almacenes()->create([
            'codigo' => 'ALM-SERVICIO',
            'nombre' => 'Almacén de servicios',
            'activo' => true,
        ]);

        $creacion = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'numero' => 'PV-SERVICIO-001',
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $servicio->id, 'cantidad' => '3']],
        ])->assertCreated()
            ->assertJsonPath('pedido.detalles.0.tipo_producto', 'servicio');

        $pedidoId = $creacion->json('pedido.id');
        $detalleId = $creacion->json('pedido.detalles.0.id');
        $this->assertDatabaseCount('operaciones_inventario', 0);

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/aprobar')->assertOk();
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/despachos', [
            'numero' => 'DESP-SERVICIO-INVALIDO',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalleId, 'cantidad' => '1']],
        ])->assertUnprocessable()->assertJsonValidationErrors('detalles.0.detalle_id');

        $primera = $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/servicios', [
            'numero' => 'ENT-SERVICIO-001',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalleId, 'cantidad' => '1']],
        ])->assertCreated()
            ->assertJsonPath('entrega_servicio.detalles.0.cantidad', '1.000000');

        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedidoId, 'estado' => 'despacho_parcial']);
        $this->assertDatabaseHas('pedido_venta_detalles', ['id' => $detalleId, 'cantidad_atendida' => '1.0000']);
        $this->assertDatabaseCount('operaciones_inventario', 0);

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/servicios', [
            'numero' => 'ENT-SERVICIO-EXCESO',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalleId, 'cantidad' => '3']],
        ])->assertUnprocessable()->assertJsonValidationErrors('detalles.0.cantidad');

        $segunda = $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/servicios', [
            'numero' => 'ENT-SERVICIO-002',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalleId, 'cantidad' => '2']],
        ])->assertCreated();

        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedidoId, 'estado' => 'despachado']);
        $this->assertDatabaseHas('pedido_venta_detalles', ['id' => $detalleId, 'cantidad_atendida' => '3.0000']);
        $this->assertDatabaseCount('operaciones_inventario', 0);
        $this->solicitudConToken($token)->getJson('/api/ventas/'.$pedidoId.'/servicios')
            ->assertOk()->assertJsonPath('entregas_servicio.total', 2);

        $entrega = EntregaServicioVenta::query()->findOrFail($primera->json('entrega_servicio.id'));
        $detalleEntrega = EntregaServicioVentaDetalle::query()->where('entrega_servicio_venta_id', $entrega->id)->firstOrFail();
        try {
            $entrega->forceFill(['observacion' => 'Alteración'])->save();
            $this->fail('La entrega de servicios publicada debe ser inmutable.');
        } catch (LogicException $exception) {
            $this->assertSame('Las entregas de servicios de venta son inmutables.', $exception->getMessage());
        }
        try {
            $detalleEntrega->delete();
            $this->fail('El detalle de la entrega publicada debe ser inmutable.');
        } catch (LogicException $exception) {
            $this->assertSame('Los detalles de entrega de servicios son inmutables.', $exception->getMessage());
        }

        $this->assertSame('ENT-SERVICIO-002', $segunda->json('entrega_servicio.numero'));
    }

    public function test_cumplimiento_parcial_de_servicio_guarda_separadas_las_cantidades_cobrable_y_bonificada(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $servicio] = $this->prepararClienteYProducto($empresa, 'SERVICIO-BONIF');
        $servicio->forceFill(['tipo' => 'servicio', 'controla_existencias' => false])->save();
        $pedido = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'tercero_id' => $cliente->getKey(),
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $servicio->getKey(),
                'cantidad' => '3',
                'cantidad_bonificada' => '1',
            ]],
        ])->assertCreated()->json('pedido');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/aprobar')->assertOk();

        $primera = $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/servicios', [
            'numero' => 'ENT-SERVICIO-BONIF-001',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $pedido['detalles'][0]['id'], 'cantidad' => '2']],
        ])->assertCreated();
        $this->assertSame('2.000000', $primera->json('entrega_servicio.detalles.0.cantidad_cobrable'));
        $this->assertSame('0.000000', $primera->json('entrega_servicio.detalles.0.cantidad_bonificada'));

        $segunda = $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido['id'].'/servicios', [
            'numero' => 'ENT-SERVICIO-BONIF-002',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $pedido['detalles'][0]['id'], 'cantidad' => '1']],
        ])->assertCreated();
        $this->assertSame('0.000000', $segunda->json('entrega_servicio.detalles.0.cantidad_cobrable'));
        $this->assertSame('1.000000', $segunda->json('entrega_servicio.detalles.0.cantidad_bonificada'));
        $this->assertDatabaseHas('pedido_venta_detalles', [
            'id' => $pedido['detalles'][0]['id'],
            'cantidad_atendida' => '3.000000',
            'cantidad_cobrable_atendida' => '2.000000',
            'cantidad_bonificada_atendida' => '1.000000',
        ]);
        $this->assertDatabaseCount('operaciones_inventario', 0);
    }

    public function test_pedido_mixto_despacha_productos_y_registra_servicios_por_flujos_separados(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararClienteProductoYAlmacen($empresa, 'MIXTO');
        [, $servicio] = $this->prepararClienteYProducto($empresa, 'MIXTO-SERV');
        $servicio->forceFill(['tipo' => 'servicio', 'controla_existencias' => false])->save();

        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '5',
            'costo_unitario' => '2.00',
        ])->assertCreated();

        $creacion = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'numero' => 'PV-MIXTO-001',
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'detalles' => [
                ['producto_id' => $producto->id, 'cantidad' => '2'],
                ['producto_id' => $servicio->id, 'cantidad' => '3'],
            ],
        ])->assertCreated()
            ->assertJsonPath('pedido.detalles.0.tipo_producto', 'producto')
            ->assertJsonPath('pedido.detalles.1.tipo_producto', 'servicio');
        $pedidoId = $creacion->json('pedido.id');
        $lineas = collect($creacion->json('pedido.detalles'))->keyBy('tipo_producto');

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/aprobar')->assertOk();
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/despachos', [
            'numero' => 'DESP-MIXTO-001',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $lineas['producto']['id'], 'cantidad' => '2']],
        ])->assertCreated();

        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedidoId, 'estado' => 'despacho_parcial']);
        $this->assertDatabaseCount('operaciones_inventario', 2);

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/servicios', [
            'numero' => 'ENT-MIXTO-001',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $lineas['servicio']['id'], 'cantidad' => '1.5']],
        ])->assertCreated();
        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedidoId, 'estado' => 'despacho_parcial']);
        $this->assertDatabaseCount('operaciones_inventario', 2);

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedidoId.'/servicios', [
            'numero' => 'ENT-MIXTO-002',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $lineas['servicio']['id'], 'cantidad' => '1.5']],
        ])->assertCreated();

        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedidoId, 'estado' => 'despachado']);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '3.0000',
        ]);
        $this->assertDatabaseCount('operaciones_inventario', 2);
    }

    public function test_aisla_pedidos_clientes_productos_y_almacenes_entre_empresas(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [$clienteA, $productoA, $almacenA] = $this->prepararClienteProductoYAlmacen($empresaA, 'EMPRESA-A');
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [$clienteB, $productoB, $almacenB] = $this->prepararClienteProductoYAlmacen($empresaB, 'EMPRESA-B');
        $pedidoB = $this->crearPedido($tokenB, $clienteB, $productoB, 'PV-EMPRESA-B', '1');

        $this->solicitudConToken($tokenA)->getJson('/api/ventas/'.$pedidoB->id)->assertNotFound();
        $this->solicitudConToken($tokenA)->postJson('/api/ventas', [
            'numero' => 'PV-CLIENTE-AJENO',
            'tercero_id' => $clienteB->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $productoA->id, 'cantidad' => '1']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['tercero_id']);
        $this->solicitudConToken($tokenA)->postJson('/api/ventas', [
            'numero' => 'PV-PRODUCTO-AJENO',
            'tercero_id' => $clienteA->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $productoB->id, 'cantidad' => '1']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['detalles.0.producto_id']);

        $this->solicitudConToken($tokenA)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacenA->id,
            'producto_id' => $productoA->id,
            'cantidad' => '2',
            'costo_unitario' => '1',
        ])->assertCreated();
        $pedidoA = $this->crearPedido($tokenA, $clienteA, $productoA, 'PV-EMPRESA-A', '1');
        $this->solicitudConToken($tokenA)->postJson('/api/ventas/'.$pedidoA->id.'/aprobar')->assertOk();
        $detalle = $pedidoA->detalles()->firstOrFail();
        $this->solicitudConToken($tokenA)->postJson('/api/ventas/'.$pedidoA->id.'/despachos', [
            'numero' => 'DESP-ALMACEN-AJENO',
            'almacen_id' => $almacenB->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->id, 'cantidad' => '1']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['almacen_id']);

        $this->assertDatabaseCount('despachos_venta', 0);
        $this->assertSame(0, $empresaB->despachosVenta()->count());
    }

    public function test_vendedor_no_aprueba_ni_despacha_y_almacenero_no_crea_pedidos(): void
    {
        [, $empresa, $tokenAdmin] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararClienteProductoYAlmacen($empresa, 'ROLES');
        $this->solicitudConToken($tokenAdmin)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '5',
            'costo_unitario' => '1',
        ])->assertCreated();

        $vendedor = $this->agregarMiembroConRol($empresa, 'vendedor');
        $tokenVendedor = $this->crearToken($vendedor, $empresa, 'vendedor');
        $pedido = $this->crearPedido($tokenVendedor, $cliente, $producto, 'PV-VENDEDOR', '1');
        $this->solicitudConToken($tokenVendedor)->postJson('/api/ventas/'.$pedido->id.'/aprobar')->assertForbidden();
        $this->solicitudConToken($tokenVendedor)->postJson('/api/ventas/'.$pedido->id.'/despachos', [
            'numero' => 'DESP-VENDEDOR',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $pedido->detalles()->firstOrFail()->id, 'cantidad' => '1']],
        ])->assertForbidden();

        $almacenero = $this->agregarMiembroConRol($empresa, 'almacenero');
        $tokenAlmacenero = $this->crearToken($almacenero, $empresa, 'almacenero');
        $this->solicitudConToken($tokenAlmacenero)->postJson('/api/ventas', [
            'numero' => 'PV-ALMACENERO',
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '1']],
        ])->assertForbidden();

        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedido->id, 'estado' => 'borrador']);
        $this->assertDatabaseCount('despachos_venta', 0);
    }

    public function test_migracion_concede_permiso_de_despacho_solo_a_roles_sistema_autorizados(): void
    {
        [, $empresa] = $this->prepararAdministrador();
        $gerente = Role::query()->where('empresa_id', $empresa->id)->where('codigo_sistema', 'gerente')->firstOrFail();
        $almacenero = Role::query()->where('empresa_id', $empresa->id)->where('codigo_sistema', 'almacenero')->firstOrFail();
        $vendedor = Role::query()->where('empresa_id', $empresa->id)->where('codigo_sistema', 'vendedor')->firstOrFail();
        $gerente->revokePermissionTo('ventas.despachar');
        $almacenero->revokePermissionTo('ventas.despachar');

        $migracion = require database_path('migrations/2026_12_04_232000_grant_ventas_permissions_to_system_roles.php');
        $migracion->up();
        $migracion->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertTrue($gerente->permissions()->where('name', 'ventas.despachar')->exists());
        $this->assertTrue($almacenero->permissions()->where('name', 'ventas.despachar')->exists());
        $this->assertFalse($vendedor->permissions()->where('name', 'ventas.despachar')->exists());
        $this->assertSame(1, $almacenero->permissions()->where('name', 'ventas.despachar')->count());
    }

    public function test_permiso_de_cumplimiento_de_servicios_se_concede_a_roles_operativos_autorizados(): void
    {
        [, $empresa] = $this->prepararAdministrador();
        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $roles = Role::query()->where('empresa_id', $empresa->id)->get()->keyBy('codigo_sistema');
            foreach (['administrador', 'gerente', 'supervisor', 'vendedor'] as $codigo) {
                $this->assertTrue($roles[$codigo]->hasPermissionTo('ventas.servicios.registrar'));
            }
            foreach (['almacenero', 'compras', 'contabilidad', 'consulta'] as $codigo) {
                $this->assertFalse($roles[$codigo]->hasPermissionTo('ventas.servicios.registrar'));
            }

            $permisoId = DB::table('permissions')->where('name', 'ventas.servicios.registrar')->where('guard_name', 'web')->value('id');
            $this->assertSame(4, DB::table('role_has_permissions')->where('permission_id', $permisoId)->whereIn('role_id', $roles->pluck('id'))->count());
        } finally {
            $this->registrar->setPermissionsTeamId(null);
        }
    }

    public function test_servicios_respetan_permisos_y_aislamiento_por_empresa(): void
    {
        [, $empresaA, $tokenAdminA] = $this->prepararAdministrador();
        [$clienteA, $servicioA] = $this->prepararClienteYProducto($empresaA, 'SERV-AUTH-A');
        $servicioA->forceFill(['tipo' => 'servicio', 'controla_existencias' => false])->save();
        $pedidoA = $this->solicitudConToken($tokenAdminA)->postJson('/api/ventas', [
            'numero' => 'PV-SERV-AUTH-A',
            'tercero_id' => $clienteA->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $servicioA->id, 'cantidad' => '1']],
        ])->assertCreated()->json('pedido.id');
        $this->solicitudConToken($tokenAdminA)->postJson('/api/ventas/'.$pedidoA.'/aprobar')->assertOk();

        $consulta = $this->agregarMiembroConRol($empresaA, 'consulta');
        $tokenConsulta = $this->crearToken($consulta, $empresaA, 'consulta-servicios');
        $this->solicitudConToken($tokenConsulta)->getJson('/api/ventas/'.$pedidoA.'/servicios')->assertOk();
        $this->solicitudConToken($tokenConsulta)->postJson('/api/ventas/'.$pedidoA.'/servicios', [
            'numero' => 'ENT-SIN-PERMISO',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => PedidoVenta::query()->findOrFail($pedidoA)->detalles()->value('id'), 'cantidad' => '1']],
        ])->assertForbidden();
        $this->assertDatabaseCount('entregas_servicio_venta', 0);

        [, $empresaB, $tokenAdminB] = $this->prepararAdministrador();
        [$clienteB, $servicioB] = $this->prepararClienteYProducto($empresaB, 'SERV-AUTH-B');
        $servicioB->forceFill(['tipo' => 'servicio', 'controla_existencias' => false])->save();
        $pedidoB = $this->solicitudConToken($tokenAdminB)->postJson('/api/ventas', [
            'numero' => 'PV-SERV-AUTH-B',
            'tercero_id' => $clienteB->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $servicioB->id, 'cantidad' => '1']],
        ])->assertCreated()->json('pedido.id');

        $this->solicitudConToken($tokenAdminA)->getJson('/api/ventas/'.$pedidoB.'/servicios')->assertNotFound();
        $this->solicitudConToken($tokenAdminA)->postJson('/api/ventas/'.$pedidoB.'/servicios', [
            'numero' => 'ENT-OTRA-EMPRESA',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => 999999, 'cantidad' => '1']],
        ])->assertNotFound();
        $this->assertDatabaseCount('entregas_servicio_venta', 0);
    }

    public function test_no_anula_pedido_despachado_y_rechaza_sin_autenticacion_o_contexto(): void
    {
        [$admin, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararClienteProductoYAlmacen($empresa, 'ANULAR');
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '2',
            'costo_unitario' => '1',
        ])->assertCreated();
        $borrador = $this->crearPedido($token, $cliente, $producto, 'PV-ANULAR-BORRADOR', '1');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$borrador->id.'/anular')
            ->assertOk()->assertJsonPath('pedido.estado', 'anulado');

        $pedido = $this->crearPedido($token, $cliente, $producto, 'PV-ANULAR-DESPACHO', '1');
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/aprobar')->assertOk();
        $detalle = $pedido->detalles()->firstOrFail();
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/despachos', [
            'numero' => 'DESP-NO-ANULAR',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->id, 'cantidad' => '1']],
        ])->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/anular')->assertStatus(409);

        $tokenSinEmpresa = $admin->createToken('sin-empresa')->plainTextToken;
        $this->solicitudConToken($tokenSinEmpresa)->getJson('/api/ventas')->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken('token-invalido')->getJson('/api/ventas')->assertUnauthorized();
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa Ventas '.$this->documento,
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

    private function prepararClienteProductoYAlmacen(Empresa $empresa, string $prefijo): array
    {
        [$cliente, $producto] = $this->prepararClienteYProducto($empresa, $prefijo);
        $almacen = $empresa->almacenes()->create([
            'codigo' => 'ALM-'.$prefijo,
            'nombre' => 'Almacen '.$prefijo,
            'activo' => true,
        ]);

        return [$cliente, $producto, $almacen];
    }

    private function crearPedido(string $token, $cliente, Producto $producto, string $numero, string $cantidad): PedidoVenta
    {
        $respuesta = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'numero' => $numero,
            'tercero_id' => $cliente->id,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => $cantidad]],
        ])->assertCreated();

        return PedidoVenta::query()->findOrFail($respuesta->json('pedido.id'));
    }

    private function agregarMiembroConRol(Empresa $empresa, string $codigoRol): User
    {
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $rol = Role::query()
            ->where('empresa_id', $empresa->id)
            ->where('codigo_sistema', $codigoRol)
            ->firstOrFail();

        $this->registrar->setPermissionsTeamId($empresa->id);

        try {
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }

        return $usuario;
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
