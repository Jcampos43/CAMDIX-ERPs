<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\FacturaProveedor;
use App\Models\OrdenCompra;
use App\Models\RecepcionCompra;
use App\Models\Tercero;
use App\Models\User;
use App\Services\CompraService;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FacturasProveedorApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 98000000000;

    private PermissionRegistrar $registrar;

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

    public function test_http_confirma_factura_y_reconoce_cuenta_por_pagar(): void
    {
        [$empresa, $token, $proveedor, $orden, $recepcion, $detalle] = $this->prepararCompra('API');

        $respuesta = $this->solicitudConToken($token)->postJson('/api/facturas-proveedor', $this->datosFactura(
            $proveedor,
            $orden,
            $recepcion,
            $detalle,
            '5.000000',
            '100.00'
        ))->assertCreated()
            ->assertJsonPath('factura.estado', FacturaProveedor::ESTADO_BORRADOR)
            ->assertJsonPath('factura.empresa_id', $empresa->getKey());

        $facturaId = $respuesta->json('factura.id');
        $this->assertDatabaseCount('cuentas_por_pagar', 0);

        $confirmada = $this->solicitudConToken($token)
            ->postJson('/api/facturas-proveedor/'.$facturaId.'/confirmar')
            ->assertCreated()
            ->assertJsonPath('cuenta_por_pagar.total', '100.00');

        $this->assertDatabaseHas('facturas_proveedor', [
            'id' => $facturaId,
            'proveedor_tipo_documento' => $proveedor->tipo_documento,
            'proveedor_numero_documento' => $proveedor->numero_documento,
            'proveedor_razon_social' => $proveedor->razon_social,
        ]);

        $razonSocialProveedor = $proveedor->razon_social;
        $proveedor->forceFill(['razon_social' => 'Proveedor actualizado después'])->save();
        $this->solicitudConToken($token)
            ->getJson('/api/facturas-proveedor/'.$facturaId)
            ->assertOk()
            ->assertJsonPath('factura_proveedor.proveedor_razon_social', $razonSocialProveedor);

        $cuentaId = $confirmada->json('cuenta_por_pagar.id');
        $this->solicitudConToken($token)
            ->getJson('/api/cuentas-por-pagar/'.$cuentaId)
            ->assertOk()
            ->assertJsonPath('cuenta_por_pagar.factura_proveedor.id', $facturaId)
            ->assertJsonPath('cuenta_por_pagar.cuotas.0.importe', '100.00');

        $this->assertDatabaseHas('cuentas_por_pagar', [
            'id' => $cuentaId,
            'empresa_id' => $empresa->getKey(),
            'factura_proveedor_id' => $facturaId,
        ]);
    }

    public function test_anula_borrador_de_factura_de_proveedor_de_forma_idempotente_sin_crear_deuda(): void
    {
        [, $token, $proveedor, $orden, $recepcion, $detalle] = $this->prepararCompra('ANULAR-BORRADOR');
        $factura = $this->solicitudConToken($token)
            ->postJson('/api/facturas-proveedor', $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '2', '40.00'))
            ->assertCreated();
        $facturaId = $factura->json('factura.id');
        $solicitud = [
            'motivo' => 'El proveedor reemplazó el documento antes de confirmarlo.',
            'clave_idempotencia' => '9ec6f040-c035-4d72-a64a-e9963c38e765',
        ];

        $this->solicitudConToken($token)
            ->postJson('/api/facturas-proveedor/'.$facturaId.'/anular', $solicitud)
            ->assertCreated()
            ->assertJsonPath('anulacion.factura.estado', FacturaProveedor::ESTADO_ANULADA)
            ->assertJsonPath('anulacion.motivo', $solicitud['motivo']);

        $this->solicitudConToken($token)
            ->postJson('/api/facturas-proveedor/'.$facturaId.'/anular', $solicitud)
            ->assertOk();

        $this->solicitudConToken($token)
            ->postJson('/api/facturas-proveedor/'.$facturaId.'/confirmar')
            ->assertStatus(409);

        $this->assertDatabaseCount('anulaciones_facturas_proveedor', 1);
        $this->assertDatabaseCount('cuentas_por_pagar', 0);
        $this->assertDatabaseHas('facturas_proveedor', ['id' => $facturaId, 'estado' => FacturaProveedor::ESTADO_ANULADA]);
    }

    public function test_migracion_concede_permisos_nuevos_a_roles_existentes_de_forma_idempotente(): void
    {
        [$empresaA] = $this->prepararAdministrador('PERMISOS-MIG-A');
        [$empresaB] = $this->prepararAdministrador('PERMISOS-MIG-B');
        $rolesAdministrador = Role::query()
            ->whereIn('empresa_id', [$empresaA->getKey(), $empresaB->getKey()])
            ->where('codigo_sistema', 'administrador')
            ->get();
        $rolesContabilidad = Role::query()
            ->whereIn('empresa_id', [$empresaA->getKey(), $empresaB->getKey()])
            ->where('codigo_sistema', 'contabilidad')
            ->get();

        foreach ($rolesAdministrador as $rol) {
            $rol->revokePermissionTo([
                'compras.facturas.anular',
                'contabilidad.comprobantes.borrador.cancelar',
            ]);
        }
        foreach ($rolesContabilidad as $rol) {
            $rol->revokePermissionTo('contabilidad.comprobantes.borrador.cancelar');
        }

        $migracion = require database_path('migrations/2026_12_25_050000_grant_borrador_cancellation_permissions.php');
        $migracion->up();
        $migracion->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($rolesAdministrador as $rol) {
            $rol->unsetRelation('permissions');
            $this->assertTrue($rol->permissions()->where('name', 'compras.facturas.anular')->exists());
            $this->assertTrue($rol->permissions()->where('name', 'contabilidad.comprobantes.borrador.cancelar')->exists());
        }
        foreach ($rolesContabilidad as $rol) {
            $rol->unsetRelation('permissions');
            $this->assertTrue($rol->permissions()->where('name', 'contabilidad.comprobantes.borrador.cancelar')->exists());
            $this->assertFalse($rol->permissions()->where('name', 'compras.facturas.anular')->exists());
        }
    }

    public function test_no_puede_anular_factura_confirmada_ni_consultar_o_anular_documento_de_otra_empresa(): void
    {
        [, $tokenA, $proveedorA, $ordenA, $recepcionA, $detalleA] = $this->prepararCompra('ANULAR-A');
        [, $tokenB, $proveedorB, $ordenB, $recepcionB, $detalleB] = $this->prepararCompra('ANULAR-B');
        $facturaA = $this->solicitudConToken($tokenA)->postJson('/api/facturas-proveedor', $this->datosFactura($proveedorA, $ordenA, $recepcionA, $detalleA, '1', '20.00'))->assertCreated();
        $facturaB = $this->solicitudConToken($tokenB)->postJson('/api/facturas-proveedor', $this->datosFactura($proveedorB, $ordenB, $recepcionB, $detalleB, '1', '20.00'))->assertCreated();
        $idA = $facturaA->json('factura.id');
        $idB = $facturaB->json('factura.id');

        $this->solicitudConToken($tokenA)->postJson('/api/facturas-proveedor/'.$idA.'/confirmar')->assertCreated();
        $this->solicitudConToken($tokenA)->postJson('/api/facturas-proveedor/'.$idA.'/anular', [
            'motivo' => 'No se puede cancelar un documento confirmado.',
            'clave_idempotencia' => 'e9ff11bf-dd22-4979-99e0-c2bef9ab4a96',
        ])->assertStatus(409);
        $this->solicitudConToken($tokenA)->postJson('/api/facturas-proveedor/'.$idB.'/anular', [
            'motivo' => 'Identificador de otra empresa.',
            'clave_idempotencia' => '4805b2ca-9c54-4471-9ba5-8765d5e27f73',
        ])->assertNotFound();

        $this->assertDatabaseCount('anulaciones_facturas_proveedor', 0);
        $this->assertDatabaseCount('cuentas_por_pagar', 1);
    }

    public function test_no_permite_duplicar_comprobante_del_mismo_proveedor(): void
    {
        [, $token, $proveedor, $orden, $recepcion, $detalle] = $this->prepararCompra('DUPLICADO');
        $datos = $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '5.000000', '100.00');

        $primera = $this->solicitudConToken($token)
            ->postJson('/api/facturas-proveedor', $datos)
            ->assertCreated();

        $this->solicitudConToken($token)
            ->postJson('/api/facturas-proveedor', $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['documento_numero']);

        $this->assertDatabaseCount('facturas_proveedor', 1);
        $this->assertDatabaseCount('factura_proveedor_detalles', 1);
        $this->assertDatabaseCount('factura_proveedor_cuotas', 1);
        $this->assertDatabaseCount('cuentas_por_pagar', 0);
        $this->assertDatabaseHas('facturas_proveedor', [
            'id' => $primera->json('factura.id'),
            'proveedor_id' => $proveedor->getKey(),
            'documento_tipo' => $datos['documento_tipo'],
            'documento_serie' => $datos['documento_serie'],
            'documento_numero' => $datos['documento_numero'],
        ]);
    }

    public function test_http_impide_consultar_facturas_y_cuentas_de_otra_empresa(): void
    {
        [, $tokenA] = $this->prepararAdministrador('A');
        [$empresaB, $tokenB, $proveedorB, $ordenB, $recepcionB, $detalleB] = $this->prepararCompra('B');
        $factura = $this->solicitudConToken($tokenB)
            ->postJson('/api/facturas-proveedor', $this->datosFactura($proveedorB, $ordenB, $recepcionB, $detalleB, '1.000000', '20.00'))
            ->assertCreated();
        $facturaId = $factura->json('factura.id');
        $cuenta = $this->solicitudConToken($tokenB)
            ->postJson('/api/facturas-proveedor/'.$facturaId.'/confirmar')
            ->assertCreated();
        $cuentaId = $cuenta->json('cuenta_por_pagar.id');

        $this->solicitudConToken($tokenA)->getJson('/api/facturas-proveedor/'.$facturaId)->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/cuentas-por-pagar/'.$cuentaId)->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/cuentas-por-pagar')->assertOk()->assertJsonCount(0, 'cuentas_por_pagar.data');

        $this->assertSame((int) $empresaB->getKey(), (int) FacturaProveedor::query()->findOrFail($facturaId)->empresa_id);
        $this->assertDatabaseCount('cuentas_por_pagar', 1);
    }

    public function test_factura_consolida_recepciones_de_ordenes_del_mismo_proveedor_y_crea_una_cuenta(): void
    {
        [$empresa, $token, $proveedor, $ordenUno, $recepcionUno, $detalleUno, $usuario] = $this->prepararCompra('CONSOLIDADA');
        $productoId = (int) $detalleUno->detalleCompra->producto_id;
        [$ordenDos, $recepcionDos, $detalleDos] = $this->crearOrdenYRecepcion(
            $empresa,
            $usuario,
            $proveedor,
            $productoId,
            (int) $recepcionUno->almacen_id,
            'OC-CONSOLIDADA-2',
        );

        $datos = $this->datosFactura($proveedor, $ordenUno, $recepcionUno, $detalleUno, '5', '100.00');
        $datos['ordenes_compra_ids'] = [$ordenUno->getKey(), $ordenDos->getKey()];
        $datos['total'] = '200.00';
        $datos['detalles'][] = [
            'recepcion_compra_id' => $recepcionDos->getKey(),
            'compra_detalle_id' => $detalleDos->compra_detalle_id,
            'cantidad' => '5',
            'importe' => '100.00',
        ];

        $creada = $this->solicitudConToken($token)->postJson('/api/facturas-proveedor', $datos)
            ->assertCreated()
            ->assertJsonPath('factura.orden_compra_id', $ordenUno->getKey())
            ->assertJsonCount(2, 'factura.detalles')
            ->assertJsonPath('factura.detalles.1.recepcion.orden_compra_id', $ordenDos->getKey());

        $facturaId = $creada->json('factura.id');
        $detalle = $this->solicitudConToken($token)->getJson('/api/facturas-proveedor/'.$facturaId)
            ->assertOk()
            ->assertJsonPath('factura_proveedor.detalles.1.recepcion.orden_compra.id', $ordenDos->getKey());

        $this->solicitudConToken($token)->postJson('/api/facturas-proveedor/'.$facturaId.'/confirmar')
            ->assertCreated()
            ->assertJsonPath('cuenta_por_pagar.total', '200.00');

        $this->assertDatabaseCount('cuentas_por_pagar', 1);
        $this->assertDatabaseCount('factura_proveedor_detalles', 2);
    }

    public function test_factura_consolida_una_recepcion_parcial_y_otra_completa_de_ordenes_distintas(): void
    {
        [$empresa, $token, $proveedor, $ordenCompleta, $recepcionCompleta, $detalleCompleto, $usuario] = $this->prepararCompra('CONSOLIDADA-MIXTA');
        $compras = app(CompraService::class);
        $ordenParcial = $compras->crear($empresa, $usuario, [
            'tercero_id' => $proveedor->getKey(),
            'numero' => 'OC-CONSOLIDADA-PARCIAL',
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $detalleCompleto->detalleCompra->producto_id, 'cantidad' => '5', 'precio_unitario' => '20.00']],
        ]);
        $compras->aprobar($empresa, $usuario, (int) $ordenParcial->getKey());
        $detalleOrdenParcial = $ordenParcial->detalles()->firstOrFail();
        $recepcionParcial = $compras->registrarRecepcion($empresa, $usuario, (int) $ordenParcial->getKey(), [
            'numero' => 'REC-CONSOLIDADA-PARCIAL',
            'almacen_id' => $recepcionCompleta->almacen_id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'detalle_id' => $detalleOrdenParcial->getKey(),
                'cantidad' => '2',
                'costo_unitario' => '20.00',
            ]],
        ]);

        $datos = $this->datosFactura($proveedor, $ordenCompleta, $recepcionCompleta, $detalleCompleto, '5', '100.00');
        $datos['ordenes_compra_ids'] = [$ordenCompleta->getKey(), $ordenParcial->getKey()];
        $datos['total'] = '140.00';
        $datos['detalles'][] = [
            'recepcion_compra_id' => $recepcionParcial->getKey(),
            'compra_detalle_id' => $detalleOrdenParcial->getKey(),
            'cantidad' => '2',
            'importe' => '40.00',
        ];

        $creada = $this->solicitudConToken($token)->postJson('/api/facturas-proveedor', $datos)
            ->assertCreated()
            ->assertJsonCount(2, 'factura.detalles')
            ->assertJsonPath('factura.detalles.0.recepcion.orden_compra_id', $ordenCompleta->getKey())
            ->assertJsonPath('factura.detalles.1.recepcion.orden_compra_id', $ordenParcial->getKey());
        $facturaId = $creada->json('factura.id');

        $this->solicitudConToken($token)->postJson('/api/facturas-proveedor/'.$facturaId.'/confirmar')
            ->assertCreated()
            ->assertJsonPath('cuenta_por_pagar.total', '140.00');

        $this->assertDatabaseCount('factura_proveedor_detalles', 2);
        $this->assertDatabaseCount('cuentas_por_pagar', 1);
        $this->assertDatabaseHas('facturas_proveedor', [
            'id' => $facturaId,
            'empresa_id' => $empresa->getKey(),
            'orden_compra_id' => $ordenCompleta->getKey(),
            'estado' => FacturaProveedor::ESTADO_CONFIRMADA,
        ]);
    }

    public function test_factura_consolidada_rechaza_orden_de_otro_proveedor(): void
    {
        [$empresa, $token, $proveedor, $orden, $recepcion, $detalle, $usuario] = $this->prepararCompra('CONSOLIDADA-PROV');
        $otroProveedor = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => 'PROV-OTRO-'.$this->documento++,
            'razon_social' => 'Proveedor distinto',
            'es_proveedor' => true,
            'activo' => true,
        ]);
        [$ordenAjena] = $this->crearOrdenYRecepcion(
            $empresa,
            $usuario,
            $otroProveedor,
            (int) $detalle->detalleCompra->producto_id,
            (int) $recepcion->almacen_id,
            'OC-OTRO-PROVEEDOR',
        );

        $datos = $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '1', '20.00');
        $datos['ordenes_compra_ids'] = [$orden->getKey(), $ordenAjena->getKey()];

        $this->solicitudConToken($token)->postJson('/api/facturas-proveedor', $datos)->assertNotFound();
        $this->assertDatabaseCount('facturas_proveedor', 0);
        $this->assertDatabaseCount('factura_proveedor_detalles', 0);
    }

    public function test_http_no_acepta_una_orden_de_compra_de_otra_empresa_en_una_factura(): void
    {
        [, $tokenA, $proveedorA] = $this->prepararCompra('AISLAMIENTO-A');
        [, , , $ordenB, $recepcionB, $detalleB] = $this->prepararCompra('AISLAMIENTO-B');

        $datos = $this->datosFactura($proveedorA, $ordenB, $recepcionB, $detalleB, '1.000000', '20.00');

        $this->solicitudConToken($tokenA)
            ->postJson('/api/facturas-proveedor', $datos)
            ->assertNotFound();

        $this->assertDatabaseCount('facturas_proveedor', 0);
        $this->assertDatabaseCount('factura_proveedor_detalles', 0);
        $this->assertDatabaseCount('cuentas_por_pagar', 0);
    }

    public function test_http_revierte_factura_si_se_envia_una_recepcion_de_otra_empresa(): void
    {
        [, $tokenA, $proveedorA, $ordenA] = $this->prepararCompra('RECEPCION-A');
        [, , , , $recepcionB, $detalleB] = $this->prepararCompra('RECEPCION-B');

        $datos = $this->datosFactura($proveedorA, $ordenA, $recepcionB, $detalleB, '1.000000', '20.00');

        $this->solicitudConToken($tokenA)
            ->postJson('/api/facturas-proveedor', $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['detalles.0.recepcion_compra_id']);

        $this->assertDatabaseCount('facturas_proveedor', 0);
        $this->assertDatabaseCount('factura_proveedor_detalles', 0);
        $this->assertDatabaseCount('factura_proveedor_cuotas', 0);
        $this->assertDatabaseCount('cuentas_por_pagar', 0);
    }

    public function test_http_rechaza_empresa_id_enviada_al_registrar_una_factura(): void
    {
        [$empresa, $token, $proveedor, $orden, $recepcion, $detalle] = $this->prepararCompra('BODY-EMPRESA');
        $datos = $this->datosFactura($proveedor, $orden, $recepcion, $detalle, '1.000000', '20.00');
        $datos['empresa_id'] = $empresa->getKey() + 1000;

        $this->solicitudConToken($token)
            ->postJson('/api/facturas-proveedor', $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);

        $this->assertDatabaseCount('facturas_proveedor', 0);
        $this->assertDatabaseCount('cuentas_por_pagar', 0);
    }

    public function test_rutas_de_facturas_y_cuentas_exigen_autenticacion_y_empresa_activa(): void
    {
        $this->getJson('/api/facturas-proveedor')->assertUnauthorized();
        $this->getJson('/api/cuentas-por-pagar')->assertUnauthorized();

        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa sin selección '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $token = $usuario->createToken('sin-empresa')->plainTextToken;

        $this->solicitudConToken($token)->getJson('/api/facturas-proveedor')->assertStatus(409);
        $this->solicitudConToken($token)->getJson('/api/cuentas-por-pagar')->assertStatus(409);
    }

    /** @return array{Empresa, string, Tercero, OrdenCompra, RecepcionCompra, mixed} */
    private function prepararCompra(string $prefijo): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa API CxP '.$prefijo.' '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        $proveedor = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => 'PROV-'.$prefijo.'-'.$this->documento,
            'razon_social' => 'Proveedor '.$prefijo,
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
            'unidad_medida_id' => $unidad->getKey(),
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

        $compras = app(CompraService::class);
        $orden = $compras->crear($empresa, $usuario, [
            'tercero_id' => $proveedor->getKey(),
            'numero' => 'OC-'.$prefijo,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $producto->getKey(), 'cantidad' => '5', 'precio_unitario' => '20.00']],
        ]);
        $compras->aprobar($empresa, $usuario, (int) $orden->getKey());
        $detalleOrden = $orden->detalles()->firstOrFail();
        $recepcion = $compras->registrarRecepcion($empresa, $usuario, (int) $orden->getKey(), [
            'numero' => 'REC-'.$prefijo,
            'almacen_id' => $almacen->getKey(),
            'fecha' => '2026-12-07',
            'detalles' => [[
                'detalle_id' => $detalleOrden->getKey(),
                'cantidad' => '5',
                'costo_unitario' => '20.00',
            ]],
        ]);

        $token = $usuario->createToken('admin-api-'.$prefijo);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return [$empresa, $token->plainTextToken, $proveedor, $orden, $recepcion, $recepcion->detalles()->firstOrFail(), $usuario];
    }

    private function crearOrdenYRecepcion(Empresa $empresa, User $usuario, Tercero $proveedor, int $productoId, int $almacenId, string $numero): array
    {
        $compras = app(CompraService::class);
        $orden = $compras->crear($empresa, $usuario, [
            'tercero_id' => $proveedor->getKey(),
            'numero' => $numero,
            'fecha' => '2026-12-07',
            'detalles' => [['producto_id' => $productoId, 'cantidad' => '5', 'precio_unitario' => '20.00']],
        ]);
        $compras->aprobar($empresa, $usuario, (int) $orden->getKey());
        $detalleOrden = $orden->detalles()->firstOrFail();
        $recepcion = $compras->registrarRecepcion($empresa, $usuario, (int) $orden->getKey(), [
            'numero' => 'REC-'.$numero,
            'almacen_id' => $almacenId,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'detalle_id' => $detalleOrden->getKey(),
                'cantidad' => '5',
                'costo_unitario' => '20.00',
            ]],
        ]);

        return [$orden, $recepcion, $recepcion->detalles()->firstOrFail()];
    }

    /** @return array{Empresa, string} */
    private function prepararAdministrador(string $prefijo): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa API CxP '.$prefijo.' '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $token = $usuario->createToken('admin-api-'.$prefijo);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return [$empresa, $token->plainTextToken];
    }

    private function datosFactura(Tercero $proveedor, OrdenCompra $orden, RecepcionCompra $recepcion, $detalle, string $cantidad, string $importe): array
    {
        return [
            'proveedor_id' => $proveedor->getKey(),
            'orden_compra_id' => $orden->getKey(),
            'documento_tipo' => '01',
            'documento_serie' => 'F001',
            'documento_numero' => 'API-'.$this->documento++,
            'fecha_documento' => '2026-12-07',
            'moneda' => 'PEN',
            'condicion_pago' => 'contado',
            'total' => $importe,
            'detalles' => [[
                'recepcion_compra_id' => $recepcion->getKey(),
                'compra_detalle_id' => $detalle->compra_detalle_id,
                'cantidad' => $cantidad,
                'importe' => $importe,
            ]],
        ];
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
