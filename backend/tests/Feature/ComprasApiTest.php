<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\OrdenCompra;
use App\Models\Producto;
use App\Models\RecepcionCompra;
use App\Models\RecepcionCompraDetalle;
use App\Models\User;
use App\Services\CompraService;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use LogicException;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ComprasApiTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    private int $documento = 93200000000;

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

    public function test_crea_lista_y_actualiza_una_orden_en_borrador(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$proveedor, $producto] = $this->prepararProveedorYProducto($empresa, 'ORDEN');

        $respuesta = $this->solicitudConToken($token)->postJson('/api/compras', [
            'numero' => 'OC-001',
            'tercero_id' => $proveedor->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $producto->id,
                'cantidad' => '5.0000',
                'precio_unitario' => '2.5000000000',
            ]],
            'empresa_id' => $empresa->id + 100,
        ]);

        $respuesta->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->assertDatabaseCount('ordenes_compra', 0);

        $this->solicitudConToken($token)->postJson('/api/compras', [
            'numero' => 'OC-001',
            'tercero_id' => $proveedor->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $producto->id,
                'cantidad' => '5.0000',
                'precio_unitario' => '2.5000000000',
            ]],
        ])->assertCreated()
            ->assertJsonPath('compra.empresa_id', $empresa->id)
            ->assertJsonPath('compra.moneda', 'PEN')
            ->assertJsonPath('compra.estado', 'borrador')
            ->assertJsonPath('compra.subtotal', '12.5000000000');

        $this->assertDatabaseCount('operaciones_inventario', 0);
        $this->solicitudConToken($token)->postJson('/api/compras', [
            'numero' => 'OC-001',
            'tercero_id' => $proveedor->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $producto->id,
                'cantidad' => '1',
                'precio_unitario' => '2.50',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['numero']);

        $orden = OrdenCompra::query()->firstOrFail();

        $this->solicitudConToken($token)->getJson('/api/compras?estado=borrador')
            ->assertOk()
            ->assertJsonPath('compras.total', 1);

        $this->solicitudConToken($token)->patchJson('/api/compras/'.$orden->id, [
            'observacion' => 'Entrega coordinada',
            'detalles' => [[
                'producto_id' => $producto->id,
                'cantidad' => '4',
                'precio_unitario' => '3.25',
            ]],
        ])->assertOk()
            ->assertJsonPath('compra.observacion', 'Entrega coordinada')
            ->assertJsonPath('compra.subtotal', '13.0000000000');

        $this->assertDatabaseCount('compra_detalles', 1);
        $this->assertDatabaseHas('compra_detalles', [
            'empresa_id' => $empresa->id,
            'orden_compra_id' => $orden->id,
            'cantidad' => '4.0000',
            'cantidad_recibida' => '0.0000',
        ]);
    }

    public function test_redondea_cada_subtotal_comercial_a_centavos_sin_perder_precision_del_costo_unitario(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$proveedor, $productoUno] = $this->prepararProveedorYProducto($empresa, 'REDONDEO-1');
        [, $productoDos] = $this->prepararProveedorYProducto($empresa, 'REDONDEO-2');

        $this->solicitudConToken($token)->postJson('/api/compras', [
            'numero' => 'OC-REDONDEO',
            'tercero_id' => $proveedor->id,
            'fecha' => '2026-12-07',
            'detalles' => [
                ['producto_id' => $productoUno->id, 'cantidad' => '1', 'precio_unitario' => '1.005'],
                ['producto_id' => $productoDos->id, 'cantidad' => '1', 'precio_unitario' => '1.015'],
            ],
        ])->assertCreated()
            ->assertJsonPath('compra.subtotal', '2.0300000000');

        $detalles = OrdenCompra::query()->where('numero', 'OC-REDONDEO')->firstOrFail()
            ->detalles()->orderBy('producto_id')->get();

        $this->assertSame(['1.0050000000', '1.0150000000'], $detalles->pluck('precio_unitario')->all());
        $this->assertSame(['1.0100000000', '1.0200000000'], $detalles->pluck('subtotal')->all());
    }

    public function test_aprueba_y_registra_recepciones_parciales_en_inventario(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$proveedor, $producto, $almacen] = $this->prepararProveedorProductoYAlmacen($empresa, 'PARCIAL');
        $orden = $this->crearOrden($token, $proveedor, $producto, 'OC-PARCIAL', '10', '2');

        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/aprobar')
            ->assertOk()
            ->assertJsonPath('compra.estado', 'aprobada');

        $detalle = $orden->detalles()->firstOrFail();

        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/recepciones', [
            'numero' => 'REC-001',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'detalle_id' => $detalle->id,
                'cantidad' => '4',
                'costo_unitario' => '3',
            ]],
        ])->assertCreated()
            ->assertJsonPath('recepcion.detalles.0.cantidad', '4.000000')
            ->assertJsonPath('recepcion.detalles.0.operacion_inventario.movimientos.0.tipo', 'entrada');

        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/recepciones', [
            'numero' => 'REC-001',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'detalle_id' => $detalle->id,
                'cantidad' => '1',
                'costo_unitario' => '3',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['numero']);

        $this->assertDatabaseHas('ordenes_compra', ['id' => $orden->id, 'estado' => 'recepcion_parcial']);
        $this->assertDatabaseHas('compra_detalles', ['id' => $detalle->id, 'cantidad_recibida' => '4.0000']);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '4.0000',
            'costo_promedio' => '3.0000000000',
        ]);

        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/recepciones', [
            'numero' => 'REC-002',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'detalle_id' => $detalle->id,
                'cantidad' => '6',
                'costo_unitario' => '5',
            ]],
        ])->assertCreated();

        $this->assertDatabaseHas('ordenes_compra', ['id' => $orden->id, 'estado' => 'recibida']);
        $this->assertDatabaseHas('compra_detalles', ['id' => $detalle->id, 'cantidad_recibida' => '10.0000']);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10.0000',
            'costo_promedio' => '4.2000000000',
        ]);
        $this->assertDatabaseCount('recepciones_compra', 2);
        $this->assertDatabaseCount('recepcion_compra_detalles', 2);
        $this->assertDatabaseCount('operaciones_inventario', 2);
        $this->assertDatabaseCount('movimientos_inventario', 2);

        $recepcion = RecepcionCompra::query()->firstOrFail();
        try {
            $recepcion->forceFill(['observacion' => 'No modificar'])->save();
            $this->fail('La recepción publicada debe ser inmutable.');
        } catch (LogicException $exception) {
            $this->assertSame('Las recepciones de compra son inmutables.', $exception->getMessage());
        }
        try {
            RecepcionCompraDetalle::query()->firstOrFail()->delete();
            $this->fail('El detalle de recepción publicado debe ser inmutable.');
        } catch (LogicException $exception) {
            $this->assertSame('Los detalles de recepción de compra son inmutables.', $exception->getMessage());
        }

        $this->solicitudConToken($token)->getJson('/api/compras/'.$orden->id.'/recepciones')
            ->assertOk()
            ->assertJsonPath('recepciones.total', 2);
    }

    public function test_recepcion_mayor_a_lo_pendiente_revierte_toda_la_operacion(): void
    {
        [, , $token] = $this->prepararAdministrador();
        [$proveedor, $producto, $almacen] = $this->prepararProveedorProductoYAlmacen(Empresa::query()->firstOrFail(), 'ROLLBACK');
        $orden = $this->crearOrden($token, $proveedor, $producto, 'OC-ROLLBACK', '2', '4');
        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/aprobar')->assertOk();
        $detalle = $orden->detalles()->firstOrFail();

        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/recepciones', [
            'numero' => 'REC-ROLLBACK',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'detalle_id' => $detalle->id,
                'cantidad' => '3',
                'costo_unitario' => '4',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['detalles.0.cantidad']);

        $this->assertDatabaseHas('ordenes_compra', ['id' => $orden->id, 'estado' => 'aprobada']);
        $this->assertDatabaseHas('compra_detalles', ['id' => $detalle->id, 'cantidad_recibida' => '0.0000']);
        $this->assertDatabaseCount('recepciones_compra', 0);
        $this->assertDatabaseCount('recepcion_compra_detalles', 0);
        $this->assertDatabaseCount('operaciones_inventario', 0);
        $this->assertDatabaseCount('movimientos_inventario', 0);
        $this->assertDatabaseCount('existencias_almacen', 0);
    }

    public function test_cantidades_de_compra_admiten_seis_decimales_y_rechazan_siete(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$proveedor, $producto, $almacen] = $this->prepararProveedorProductoYAlmacen($empresa, 'PRECISION');

        $this->solicitudConToken($token)->postJson('/api/compras', [
            'numero' => 'OC-PRECISION-INVALIDA',
            'tercero_id' => $proveedor->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $producto->id,
                'cantidad' => '1.0000001',
                'precio_unitario' => '2.00',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['detalles.0.cantidad']);
        $this->assertDatabaseCount('ordenes_compra', 0);

        $orden = $this->crearOrden($token, $proveedor, $producto, 'OC-PRECISION', '1.000006', '2');
        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/aprobar')->assertOk();
        $detalle = $orden->detalles()->firstOrFail();

        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/recepciones', [
            'numero' => 'REC-PRECISION-INVALIDA',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->id, 'cantidad' => '0.0000001', 'costo_unitario' => '2']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['detalles.0.cantidad']);

        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/recepciones', [
            'numero' => 'REC-PRECISION-001',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->id, 'cantidad' => '1.000005', 'costo_unitario' => '2']],
        ])->assertCreated()
            ->assertJsonPath('recepcion.detalles.0.cantidad', '1.000005');

        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/recepciones', [
            'numero' => 'REC-PRECISION-002',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->id, 'cantidad' => '0.000001', 'costo_unitario' => '2']],
        ])->assertCreated()
            ->assertJsonPath('recepcion.detalles.0.cantidad', '0.000001');

        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1.000006',
        ]);
    }

    public function test_subtotal_fuera_de_rango_rechaza_la_orden_y_revierte_sus_detalles(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$proveedor, $productoUno] = $this->prepararProveedorYProducto($empresa, 'RANGO-1');
        $unidadDos = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-RANGO-2',
            'descripcion' => 'Unidad',
            'simbolo' => 'und',
            'activo' => true,
        ]);
        $productoDos = $empresa->productos()->create([
            'unidad_medida_id' => $unidadDos->id,
            'codigo' => 'PROD-RANGO-2',
            'nombre' => 'Producto rango 2',
            'tipo' => 'producto',
            'controla_existencias' => true,
            'activo' => true,
        ]);

        $this->solicitudConToken($token)->postJson('/api/compras', [
            'numero' => 'OC-FUERA-RANGO',
            'tercero_id' => $proveedor->id,
            'fecha' => '2026-12-07',
            'detalles' => [
                [
                    'producto_id' => $productoUno->id,
                    'cantidad' => '9999999999999999.9999',
                    'precio_unitario' => '99999999999999.9999999999',
                ],
                [
                    'producto_id' => $productoDos->id,
                    'cantidad' => '9999999999999999.9999',
                    'precio_unitario' => '99999999999999.9999999999',
                ],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['detalles']);

        $this->assertDatabaseCount('ordenes_compra', 0);
        $this->assertDatabaseCount('compra_detalles', 0);
    }

    public function test_migracion_concede_permisos_de_compras_a_roles_sistema_de_forma_idempotente(): void
    {
        [, $empresa] = $this->prepararAdministrador();
        $permisosGerente = [
            'compras.ver', 'compras.crear', 'compras.editar', 'compras.recibir', 'compras.aprobar', 'compras.anular',
        ];
        $gerente = Role::query()
            ->where('empresa_id', $empresa->id)
            ->where('codigo_sistema', 'gerente')
            ->firstOrFail();
        $gerente->revokePermissionTo($permisosGerente);

        $migracion = require database_path('migrations/2026_12_04_221000_grant_compras_permissions_to_system_roles.php');
        $migracion->up();
        $migracion->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $gerente->unsetRelation('permissions');
        $this->assertSame(6, $gerente->permissions()->whereIn('name', $permisosGerente)->count());

        $this->assertSame(
            ['compras.anular', 'compras.aprobar', 'compras.ver'],
            Role::query()->where('empresa_id', $empresa->id)->where('codigo_sistema', 'supervisor')->firstOrFail()
                ->permissions()->whereIn('name', ['compras.ver', 'compras.crear', 'compras.editar', 'compras.recibir', 'compras.aprobar', 'compras.anular'])
                ->orderBy('name')->pluck('name')->all(),
        );

        $rolCompras = Role::query()->where('empresa_id', $empresa->id)->where('codigo_sistema', 'compras')->firstOrFail();
        $this->assertTrue($rolCompras->permissions()->where('name', 'compras.recibir')->exists());
        $this->assertFalse($rolCompras->permissions()->where('name', 'compras.aprobar')->exists());
    }

    public function test_rechaza_proveedor_producto_almacen_y_orden_de_otra_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [$proveedorA, $productoA, $almacenA] = $this->prepararProveedorProductoYAlmacen($empresaA, 'EMPRESA-A');
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [$proveedorB, $productoB, $almacenB] = $this->prepararProveedorProductoYAlmacen($empresaB, 'EMPRESA-B');
        $ordenB = $this->crearOrden($tokenB, $proveedorB, $productoB, 'OC-EMPRESA-B', '1', '2');

        $this->solicitudConToken($tokenA)->getJson('/api/compras/'.$ordenB->id)->assertNotFound();

        $this->solicitudConToken($tokenA)->postJson('/api/compras', [
            'numero' => 'OC-CRUZADA-1',
            'tercero_id' => $proveedorB->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $productoA->id,
                'cantidad' => '1',
                'precio_unitario' => '2',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['tercero_id']);

        $this->solicitudConToken($tokenA)->postJson('/api/compras', [
            'numero' => 'OC-CRUZADA-2',
            'tercero_id' => $proveedorA->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $productoB->id,
                'cantidad' => '1',
                'precio_unitario' => '2',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['detalles.0.producto_id']);

        $ordenA = $this->crearOrden($tokenA, $proveedorA, $productoA, 'OC-EMPRESA-A', '1', '2');
        $this->solicitudConToken($tokenA)->postJson('/api/compras/'.$ordenA->id.'/aprobar')->assertOk();
        $detalleA = $ordenA->detalles()->firstOrFail();
        $this->solicitudConToken($tokenA)->postJson('/api/compras/'.$ordenA->id.'/recepciones', [
            'numero' => 'REC-CRUZADA',
            'almacen_id' => $almacenB->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'detalle_id' => $detalleA->id,
                'cantidad' => '1',
                'costo_unitario' => '2',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['almacen_id']);

        $this->assertDatabaseCount('recepciones_compra', 0);
        $this->assertDatabaseCount('existencias_almacen', 0);
        $this->assertSame(0, $empresaA->recepcionesCompra()->count());
    }

    public function test_aplica_permisos_y_rechaza_solicitudes_sin_autenticacion_o_empresa_activa(): void
    {
        [$admin, $empresa, $token] = $this->prepararAdministrador();
        [$proveedor, $producto] = $this->prepararProveedorYProducto($empresa, 'PERMISOS');
        $supervisor = User::factory()->create();
        $empresa->usuarios()->attach($supervisor->id, ['rol' => 'usuario', 'activo' => true]);
        $rol = Role::query()->where('empresa_id', $empresa->id)->where('codigo_sistema', 'supervisor')->firstOrFail();
        $this->registrar->setPermissionsTeamId($empresa->id);
        try {
            $supervisor->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $supervisor->unsetRelation('roles')->unsetRelation('permissions');
        }
        $tokenSupervisor = $this->crearToken($supervisor, $empresa, 'supervisor');

        $payload = [
            'numero' => 'OC-SIN-PERMISO',
            'tercero_id' => $proveedor->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $producto->id,
                'cantidad' => '1',
                'precio_unitario' => '1',
            ]],
        ];

        $this->solicitudConToken($tokenSupervisor)->postJson('/api/compras', $payload)->assertForbidden();
        $this->assertDatabaseCount('ordenes_compra', 0);

        $tokenSinEmpresa = $admin->createToken('sin-empresa')->plainTextToken;
        $this->solicitudConToken($tokenSinEmpresa)->getJson('/api/compras')->assertStatus(409);
        Auth::forgetGuards();
        $this->withToken('token-invalido')->getJson('/api/compras')->assertUnauthorized();
    }

    public function test_motivo_y_actor_quedan_auditados_al_anular_una_orden_sin_recepcion(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador();
        [$proveedor, $producto, $almacen] = $this->prepararProveedorProductoYAlmacen($empresa, 'ANULAR');
        $borrador = $this->crearOrden($token, $proveedor, $producto, 'OC-ANULAR', '1', '2');

        $this->solicitudConToken($token)->postJson('/api/compras/'.$borrador->id.'/anular')
            ->assertUnprocessable()->assertJsonValidationErrors(['motivo']);
        $this->solicitudConToken($token)->postJson('/api/compras/'.$borrador->id.'/anular', [
            'motivo' => '   ',
        ])->assertUnprocessable()->assertJsonValidationErrors(['motivo']);
        $this->solicitudConToken($token)->postJson('/api/compras/'.$borrador->id.'/anular', [
            'motivo' => 'ab',
        ])->assertUnprocessable()->assertJsonValidationErrors(['motivo']);
        $this->assertDatabaseHas('ordenes_compra', [
            'id' => $borrador->id,
            'estado' => OrdenCompra::ESTADO_BORRADOR,
            'usuario_anula_id' => null,
            'motivo_anulacion' => null,
        ]);

        $this->solicitudConToken($token)->postJson('/api/compras/'.$borrador->id.'/anular', [
            'empresa_id' => $empresa->id + 100,
            'usuario_anula_id' => $usuario->id + 100,
            'motivo' => '  Orden duplicada por error de digitación.  ',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id', 'usuario_anula_id']);
        $this->assertDatabaseHas('ordenes_compra', [
            'id' => $borrador->id,
            'estado' => OrdenCompra::ESTADO_BORRADOR,
            'usuario_anula_id' => null,
        ]);

        $this->solicitudConToken($token)->postJson('/api/compras/'.$borrador->id.'/anular', [
            'motivo' => '  Orden duplicada por error de digitación.  ',
        ])->assertOk()
            ->assertJsonPath('compra.estado', OrdenCompra::ESTADO_ANULADA)
            ->assertJsonPath('compra.usuario_anula_id', $usuario->id)
            ->assertJsonPath('compra.motivo_anulacion', 'Orden duplicada por error de digitación.')
            ->assertJsonPath('compra.anulador.id', $usuario->id);
        $this->solicitudConToken($token)->getJson('/api/compras/'.$borrador->id)
            ->assertOk()
            ->assertJsonPath('compra.usuario_anula_id', $usuario->id)
            ->assertJsonPath('compra.motivo_anulacion', 'Orden duplicada por error de digitación.')
            ->assertJsonPath('compra.anulador.id', $usuario->id);
        $this->assertDatabaseHas('ordenes_compra', [
            'id' => $borrador->id,
            'empresa_id' => $empresa->id,
            'usuario_anula_id' => $usuario->id,
            'motivo_anulacion' => 'Orden duplicada por error de digitación.',
        ]);

        $orden = $this->crearOrden($token, $proveedor, $producto, 'OC-RECIBIDA', '1', '2');
        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/aprobar')->assertOk();
        $detalle = $orden->detalles()->firstOrFail();
        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/recepciones', [
            'numero' => 'REC-ANULAR',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'detalle_id' => $detalle->id,
                'cantidad' => '1',
                'costo_unitario' => '2',
            ]],
        ])->assertCreated();

        $this->solicitudConToken($token)->postJson('/api/compras/'.$orden->id.'/anular', [
            'motivo' => 'Intento inválido después de recibir.',
        ])->assertStatus(409);
        $this->assertDatabaseHas('ordenes_compra', [
            'id' => $orden->id,
            'estado' => OrdenCompra::ESTADO_RECIBIDA,
            'usuario_anula_id' => null,
            'motivo_anulacion' => null,
            'anulado_at' => null,
        ]);
    }

    public function test_anular_orden_de_otra_empresa_devuelve_404_y_no_escribe_auditoria(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [$proveedorB, $productoB] = $this->prepararProveedorYProducto($empresaB, 'AJENA');
        $ordenB = $this->crearOrden($tokenB, $proveedorB, $productoB, 'OC-AJENA', '1', '2');

        $this->solicitudConToken($tokenA)->postJson('/api/compras/'.$ordenB->id.'/anular', [
            'motivo' => 'Intento de anulación cruzada.',
        ])->assertNotFound();

        $this->assertDatabaseHas('ordenes_compra', [
            'id' => $ordenB->id,
            'empresa_id' => $empresaB->id,
            'estado' => OrdenCompra::ESTADO_BORRADOR,
            'usuario_anula_id' => null,
            'motivo_anulacion' => null,
            'anulado_at' => null,
        ]);
        $this->assertDatabaseMissing('ordenes_compra', [
            'id' => $ordenB->id,
            'empresa_id' => $empresaA->id,
        ]);
    }

    public function test_anulacion_revierte_el_estado_y_la_auditoria_si_falla_despues_del_update(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador();
        [$proveedor, $producto] = $this->prepararProveedorYProducto($empresa, 'ROLLBACK-ANULAR');
        $orden = $this->crearOrden($token, $proveedor, $producto, 'OC-ROLLBACK-ANULAR', '1', '2');

        OrdenCompra::updated(static function (OrdenCompra $orden): void {
            if ($orden->estado === OrdenCompra::ESTADO_ANULADA) {
                throw new RuntimeException('Fallo simulado al finalizar la anulacion.');
            }
        });

        try {
            app(CompraService::class)->anular($empresa, $usuario, (int) $orden->getKey(), 'Fallo de prueba.');
            $this->fail('La falla simulada debe propagarse al invocador.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Fallo simulado al finalizar la anulacion.', $exception->getMessage());
        }

        $this->assertDatabaseHas('ordenes_compra', [
            'id' => $orden->id,
            'estado' => OrdenCompra::ESTADO_BORRADOR,
            'usuario_anula_id' => null,
            'motivo_anulacion' => null,
            'anulado_at' => null,
        ]);
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa Compras '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin')];
    }

    private function prepararProveedorYProducto(Empresa $empresa, string $prefijo): array
    {
        $proveedor = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => $prefijo.'-'.$this->documento,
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
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'PROD-'.$prefijo,
            'nombre' => 'Producto '.$prefijo,
            'tipo' => 'producto',
            'precio_venta' => '10.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);

        return [$proveedor, $producto];
    }

    private function prepararProveedorProductoYAlmacen(Empresa $empresa, string $prefijo): array
    {
        [$proveedor, $producto] = $this->prepararProveedorYProducto($empresa, $prefijo);
        $almacen = $empresa->almacenes()->create([
            'codigo' => 'ALM-'.$prefijo,
            'nombre' => 'Almacen '.$prefijo,
            'activo' => true,
        ]);

        return [$proveedor, $producto, $almacen];
    }

    private function crearOrden(string $token, $proveedor, Producto $producto, string $numero, string $cantidad, string $precio): OrdenCompra
    {
        $this->solicitudConToken($token)->postJson('/api/compras', [
            'numero' => $numero,
            'tercero_id' => $proveedor->id,
            'fecha' => '2026-12-07',
            'detalles' => [[
                'producto_id' => $producto->id,
                'cantidad' => $cantidad,
                'precio_unitario' => $precio,
            ]],
        ])->assertCreated();

        return OrdenCompra::query()->where('numero', $numero)->firstOrFail();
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
