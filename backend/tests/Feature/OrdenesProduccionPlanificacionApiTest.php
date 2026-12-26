<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\FormulaProduccion;
use App\Models\FormulaProduccionVersion;
use App\Models\InventarioSerie;
use App\Models\OrdenProduccion;
use App\Models\Producto;
use App\Models\SimulacionCostoProduccionPreliminar;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use App\Services\ResultadoPreliminarProduccionService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class OrdenesProduccionPlanificacionApiTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_planifica_snapshot_y_requerimiento_con_merma_sin_mover_existencias(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador('94811000001');
        [$formula, $version, $productoFinal, $materiaPrima] = $this->crearFormulaPublicada(
            $empresa,
            $token,
            'FORM-PLAN',
            'Producto terminado',
            'Materia prima',
            '2.000000',
            '3.000000',
            '10.0000',
        );
        $movimientosAntes = $empresa->movimientosInventario()->count();

        $respuesta = $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-001',
            'formula_produccion_id' => $formula->id,
            'version_id' => $version->id,
            'cantidad_objetivo' => '5.000000',
            'fecha_programada' => '2026-12-18',
        ])->assertCreated()
            ->assertJsonPath('orden.estado', 'planificada')
            ->assertJsonPath('orden.formula.codigo', 'FORM-PLAN')
            ->assertJsonPath('orden.version.numero_version', 1)
            ->assertJsonPath('orden.version.rendimiento', '2.000000')
            ->assertJsonPath('orden.version.componentes.0.cantidad_requerida', '8.250000')
            ->assertJsonPath('orden.producto.nombre', 'Producto terminado')
            ->assertJsonPath('orden.componentes.0.cantidad_base', '3.000000')
            ->assertJsonPath('orden.componentes.0.merma_porcentaje', '10.0000')
            ->assertJsonPath('orden.componentes.0.cantidad_requerida', '8.250000')
            ->assertJsonMissingPath('orden.empresa_id');

        $orden = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($respuesta->json('orden.id'));
        $this->assertSame($usuario->id, $orden->usuario_id);
        $this->assertDatabaseHas('orden_produccion_componentes', [
            'empresa_id' => $empresa->id,
            'orden_produccion_id' => $orden->id,
            'producto_id' => $materiaPrima->id,
            'cantidad_requerida' => '8.250000',
        ]);

        $productoFinal->update(['nombre' => 'Nombre posterior']);
        $materiaPrima->update(['nombre' => 'Materia renombrada']);
        FormulaProduccion::query()->whereKey($formula->id)->update(['nombre' => 'Formula renombrada']);
        $this->solicitudConToken($token)->getJson("/api/fabricacion/ordenes/{$orden->id}")
            ->assertOk()
            ->assertJsonPath('orden.formula.nombre', 'Formula FORM-PLAN')
            ->assertJsonPath('orden.producto.nombre', 'Producto terminado')
            ->assertJsonPath('orden.componentes.0.producto.nombre', 'Materia prima');
        $this->assertSame($movimientosAntes, $empresa->movimientosInventario()->count());
    }

    public function test_redondea_requerimiento_hacia_arriba_a_seis_decimales(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000002');
        [$formula, $version] = $this->crearFormulaPublicada(
            $empresa,
            $token,
            'FORM-ROUND',
            'Resultado',
            'Insumo',
            '3.000000',
            '1.000000',
            '0.0000',
        );

        $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-ROUND',
            'formula_produccion_id' => $formula->id,
            'version_id' => $version->id,
            'cantidad_objetivo' => '1.000000',
        ])->assertCreated()->assertJsonPath('orden.componentes.0.cantidad_requerida', '0.333334');
    }

    public function test_valida_cantidad_objetivo_positiva_y_precision_admitida(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000006');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $token, 'FORM-QTY');

        foreach (['0', '-1', '1.1234567'] as $indice => $cantidad) {
            $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', [
                'codigo' => 'OP-QTY-'.$indice,
                'formula_produccion_id' => $formula->id,
                'version_id' => $version->id,
                'cantidad_objetivo' => $cantidad,
            ])->assertUnprocessable()->assertJsonValidationErrors(['cantidad_objetivo']);
        }
    }

    public function test_cancela_planificacion_con_motivo_auditable_y_sin_mover_existencias(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador('94811000007');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $token, 'FORM-CANCEL');
        $ordenId = $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-CANCEL',
            'formula_produccion_id' => $formula->id,
            'version_id' => $version->id,
            'cantidad_objetivo' => '2.000000',
        ])->assertCreated()->json('orden.id');
        $movimientosAntes = $empresa->movimientosInventario()->count();

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/cancelar", [
            'empresa_id' => $empresa->id,
            'motivo' => 'Plan de producción reemplazado.',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $respuesta = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/cancelar", [
            'motivo' => 'Plan de producción reemplazado.',
        ])->assertOk()
            ->assertJsonPath('orden.estado', OrdenProduccion::ESTADO_CANCELADA)
            ->assertJsonPath('orden.cancelacion.motivo', 'Plan de producción reemplazado.')
            ->assertJsonPath('orden.cancelacion.usuario_id', $usuario->id);

        $this->assertDatabaseHas('orden_produccion_cancelaciones', [
            'empresa_id' => $empresa->id,
            'orden_produccion_id' => $ordenId,
            'usuario_id' => $usuario->id,
            'motivo' => 'Plan de producción reemplazado.',
        ]);
        $this->assertSame($movimientosAntes, $empresa->movimientosInventario()->count());

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/cancelar", [
            'motivo' => 'Otro motivo no debe reemplazar la auditoría.',
        ])->assertOk()
            ->assertJsonPath('orden.cancelacion.motivo', 'Plan de producción reemplazado.');
        $this->assertDatabaseCount('orden_produccion_cancelaciones', 1);
        $this->solicitudConToken($token)->getJson('/api/fabricacion/ordenes?estado=cancelada')
            ->assertOk()->assertJsonCount(1, 'ordenes.data');
    }

    public function test_no_permite_cancelar_una_orden_de_otra_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('94811000008');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('94811000009');
        [$formulaA, $versionA] = $this->crearFormulaPublicada($empresaA, $tokenA, 'FORM-CROSS-CANCEL');
        $ordenId = $this->solicitudConToken($tokenA)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-CROSS-CANCEL',
            'formula_produccion_id' => $formulaA->id,
            'version_id' => $versionA->id,
            'cantidad_objetivo' => '1',
        ])->assertCreated()->json('orden.id');

        $this->solicitudConToken($tokenB)->postJson("/api/fabricacion/ordenes/{$ordenId}/cancelar", [
            'motivo' => 'No pertenece a esta empresa.',
        ])->assertNotFound();

        $this->assertDatabaseMissing('orden_produccion_cancelaciones', [
            'empresa_id' => $empresaA->id,
            'orden_produccion_id' => $ordenId,
        ]);
        $this->assertSame(OrdenProduccion::ESTADO_PLANIFICADA, OrdenProduccion::query()->findOrFail($ordenId)->estado);
    }

    public function test_consultar_orden_no_concede_permiso_para_cancelarla(): void
    {
        [, $empresa, $tokenAdmin] = $this->prepararAdministrador('94811000010');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $tokenAdmin, 'FORM-NO-CANCEL');
        $ordenId = $this->solicitudConToken($tokenAdmin)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-NO-CANCEL',
            'formula_produccion_id' => $formula->id,
            'version_id' => $version->id,
            'cantidad_objetivo' => '1',
        ])->assertCreated()->json('orden.id');

        $lector = User::factory()->create();
        $empresa->usuarios()->attach($lector->id, ['rol' => 'usuario', 'activo' => true]);
        $this->registrar->setPermissionsTeamId($empresa->id);
        try {
            $lector->givePermissionTo('fabricacion.ordenes.ver');
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $lector->unsetRelation('roles')->unsetRelation('permissions');
        }
        $tokenLector = $this->crearToken($lector, $empresa, 'lector-produccion-cancelacion');

        $this->solicitudConToken($tokenLector)->getJson("/api/fabricacion/ordenes/{$ordenId}")->assertOk();
        $this->solicitudConToken($tokenLector)->postJson("/api/fabricacion/ordenes/{$ordenId}/cancelar", [
            'motivo' => 'Intento sin permiso.',
        ])->assertForbidden();
        $this->assertDatabaseMissing('orden_produccion_cancelaciones', [
            'empresa_id' => $empresa->id,
            'orden_produccion_id' => $ordenId,
        ]);
    }

    public function test_cancela_orden_sin_autenticacion_rechazando_la_solicitud(): void
    {
        $this->postJson('/api/fabricacion/ordenes/1/cancelar', ['motivo' => 'Sin token.'])->assertUnauthorized();
    }

    public function test_no_permite_usar_version_borrador_o_formula_de_otra_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('94811000003');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('94811000004');
        [$formulaA, $versionA, , $componenteA] = $this->crearFormulaPublicada($empresaA, $tokenA, 'FORM-A');
        [$formulaB, $versionB] = $this->crearFormulaPublicada($empresaB, $tokenB, 'FORM-B');
        $versionBorrador = $this->solicitudConToken($tokenA)->postJson("/api/fabricacion/formulas/{$formulaA->id}/versiones", [
            'version' => [
                'rendimiento' => '1.000000',
                'unidad_medida_id' => $versionA->unidad_medida_id,
                'componentes' => [[
                    'producto_id' => $componenteA->id,
                    'cantidad' => '1.000000',
                ]],
            ],
        ])->assertCreated()->json('version.id');

        $this->solicitudConToken($tokenA)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-DRAFT',
            'formula_produccion_id' => $formulaA->id,
            'version_id' => $versionBorrador,
            'cantidad_objetivo' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors(['version_id']);

        $this->solicitudConToken($tokenA)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-CROSS',
            'formula_produccion_id' => $formulaB->id,
            'version_id' => $versionB->id,
            'cantidad_objetivo' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors(['formula_produccion_id', 'version_id']);

        $ordenA = $this->solicitudConToken($tokenA)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-A',
            'formula_produccion_id' => $formulaA->id,
            'version_id' => $versionA->id,
            'cantidad_objetivo' => '1',
        ])->assertCreated()->json('orden.id');
        $this->solicitudConToken($tokenB)->getJson("/api/fabricacion/ordenes/{$ordenA}")->assertNotFound();
        $this->assertSame($empresaA->id, OrdenProduccion::query()->findOrFail($ordenA)->empresa_id);
        $this->assertSame($empresaB->id, $formulaB->empresa_id);
        $this->assertSame($empresaA->id, $componenteA->empresa_id);
    }

    public function test_requiere_permiso_planificacion_rechaza_empresa_id_y_codigo_duplicado(): void
    {
        $this->getJson('/api/fabricacion/ordenes')->assertUnauthorized();
        [, $empresa, $token] = $this->prepararAdministrador('94811000005');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $token, 'FORM-PERM');
        $lector = User::factory()->create();
        $empresa->usuarios()->attach($lector->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenLector = $this->crearToken($lector, $empresa, 'lector-produccion');
        $payload = [
            'codigo' => 'OP-READONLY',
            'formula_produccion_id' => $formula->id,
            'version_id' => $version->id,
            'cantidad_objetivo' => '1.000000',
        ];

        $this->solicitudConToken($tokenLector)->getJson('/api/fabricacion/ordenes')->assertForbidden();
        $this->solicitudConToken($tokenLector)->postJson('/api/fabricacion/ordenes', $payload)->assertForbidden();
        $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', $payload + ['empresa_id' => 999999])
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', $payload)->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['codigo']);
        $this->solicitudConToken($token)->getJson('/api/fabricacion/ordenes')->assertOk()->assertJsonCount(1, 'ordenes.data');
    }

    public function test_reservas_de_material_reducen_disponible_sin_mover_existencias_y_admiten_liberacion_idempotente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000011');
        [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
            $empresa, $token, 'FORM-RES-MAT', 'Producto final', 'Material', '1.000000', '1.000000', '0.0000',
        );
        $almacen = $empresa->almacenes()->create([
            'codigo' => 'ALM-RES-MAT', 'nombre' => 'Almacen de produccion', 'activo' => true,
        ]);
        $this->registrarSaldo($token, $materiaPrima->id, $almacen->id, '12.000000');
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-RES-MAT', '10.000000');
        $orden = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId);
        $componenteId = $orden->componentes()->firstOrFail()->getKey();
        $payload = [
            'componente_id' => $componenteId,
            'almacen_id' => $almacen->id,
            'cantidad' => '6.000000',
            'clave_idempotencia' => 'op-reserva-001',
        ];
        $movimientosAntes = $empresa->movimientosInventario()->count();

        $primera = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", $payload)
            ->assertCreated()->assertJsonPath('repetida', false)->json('reserva.id');
        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", $payload)
            ->assertOk()->assertJsonPath('repetida', true)->assertJsonPath('reserva.id', $primera);
        $this->solicitudConToken($token)->getJson("/api/fabricacion/ordenes/{$ordenId}/reservas")
            ->assertOk()->assertJsonCount(1, 'reservas')->assertJsonPath('reservas.0.cantidad_activa', '6.000000');
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id, 'almacen_id' => $almacen->id,
            'producto_id' => $materiaPrima->id, 'cantidad' => '12.000000',
        ]);
        $this->assertSame($movimientosAntes, $empresa->movimientosInventario()->count());
        $this->assertDatabaseCount('reservas_materiales_produccion_eventos', 1);

        $cliente = $empresa->terceros()->create([
            'tipo_documento' => 'RUC', 'numero_documento' => 'CLI-RES-MAT',
            'razon_social' => 'Cliente prueba', 'es_cliente' => true, 'activo' => true,
        ]);
        $pedido = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'tercero_id' => $cliente->id,
            'fecha' => now()->toDateString(),
            'detalles' => [['producto_id' => $materiaPrima->id, 'cantidad' => '10.000000']],
        ])->assertCreated();
        $pedidoId = $pedido->json('pedido.id');
        $detalleId = $pedido->json('pedido.detalles.0.id');
        $this->solicitudConToken($token)->postJson("/api/ventas/{$pedidoId}/aprobar")->assertOk();
        $this->solicitudConToken($token)->postJson("/api/ventas/{$pedidoId}/detalles/{$detalleId}/reservas", [
            'almacen_id' => $almacen->id, 'cantidad' => '7.000000', 'clave_idempotencia' => 'venta-tras-op-001',
        ])->assertStatus(409);

        $liberar = [
            'cantidad' => '2.000000', 'motivo' => 'Ajuste de planificacion',
            'clave_idempotencia' => 'op-liberacion-001',
        ];
        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$primera}/liberar", $liberar)
            ->assertOk()->assertJsonPath('repetida', false)->assertJsonPath('reserva.cantidad_activa', '4.000000');
        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$primera}/liberar", $liberar)
            ->assertOk()->assertJsonPath('repetida', true)->assertJsonPath('reserva.cantidad_activa', '4.000000');
        $this->assertDatabaseCount('reservas_materiales_produccion_eventos', 2);

        $this->solicitudConToken($token)->postJson("/api/ventas/{$pedidoId}/detalles/{$detalleId}/reservas", [
            'almacen_id' => $almacen->id, 'cantidad' => '9.000000', 'clave_idempotencia' => 'venta-tras-liberacion-001',
        ])->assertStatus(409);
        $this->solicitudConToken($token)->postJson("/api/ventas/{$pedidoId}/detalles/{$detalleId}/reservas", [
            'almacen_id' => $almacen->id, 'cantidad' => '8.000000', 'clave_idempotencia' => 'venta-tras-liberacion-002',
        ])->assertCreated();
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id, 'almacen_id' => $almacen->id,
            'producto_id' => $materiaPrima->id, 'cantidad' => '12.000000',
        ]);
        $this->assertSame($movimientosAntes, $empresa->movimientosInventario()->count());
    }

    public function test_consumo_real_descuenta_reserva_y_existencia_con_kardex_idempotente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000021');
        [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
            $empresa, $token, 'FORM-CONS-MAT', 'Producto final', 'Material', '1.000000', '1.000000', '0.0000',
        );
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-CONS-MAT', 'nombre' => 'Almacen de produccion', 'activo' => true]);
        $this->registrarSaldo($token, $materiaPrima->id, $almacen->id, '12.000000');
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-CONS-MAT', '10.000000');
        $componenteId = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->componentes()->firstOrFail()->getKey();
        $reservaId = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => $componenteId, 'almacen_id' => $almacen->id,
            'cantidad' => '6.000000', 'clave_idempotencia' => 'op-cons-res-001',
        ])->assertCreated()->json('reserva.id');
        $cantidadMovimientos = $empresa->movimientosInventario()->count();
        $payload = ['cantidad' => '3.000000', 'clave_idempotencia' => 'op-cons-001'];

        $primero = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/consumir", $payload)
            ->assertCreated()->assertJsonPath('repetida', false)->assertJsonPath('consumo.cantidad', '3.000000')
            ->assertJsonPath('consumo.tipo_movimiento', 'consumo_produccion')->json('consumo.id');
        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/consumir", $payload)
            ->assertOk()->assertJsonPath('repetida', true)->assertJsonPath('consumo.id', $primero);

        $this->assertSame($cantidadMovimientos + 1, $empresa->movimientosInventario()->count());
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id, 'almacen_id' => $almacen->id,
            'producto_id' => $materiaPrima->id, 'cantidad' => '9.000000',
        ]);
        $this->assertDatabaseHas('reservas_materiales_produccion', [
            'empresa_id' => $empresa->id, 'id' => $reservaId,
            'cantidad_consumida' => '3.000000', 'estado' => 'parcial',
        ]);
        $this->assertDatabaseHas('ordenes_produccion', ['empresa_id' => $empresa->id, 'id' => $ordenId, 'estado' => 'en_proceso']);
        $this->assertDatabaseCount('consumos_materiales_produccion', 1);
        $this->assertDatabaseCount('reservas_materiales_produccion_eventos', 2);
        $this->assertDatabaseHas('movimientos_inventario', [
            'empresa_id' => $empresa->id, 'producto_id' => $materiaPrima->id,
            'tipo' => 'consumo_produccion', 'cantidad' => '3.000000',
        ]);
    }

    public function test_consumo_manual_de_lote_y_series_conserva_auditoria_y_es_idempotente(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador('94811000025');
        [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
            $empresa, $token, 'FORM-CONS-TRAZA-MANUAL', 'Producto final', 'Material serializado',
        );
        $materiaPrima->forceFill(['controla_lotes' => true, 'controla_series' => true])->save();
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-CONS-TRAZA', 'nombre' => 'Almacén trazable', 'activo' => true]);
        $this->registrarSaldoConLotes($token, $materiaPrima->id, $almacen->id, '2', [[
            'codigo_lote' => 'LOTE-CONS-MANUAL',
            'cantidad' => '2',
            'series' => ['SERIE-CONS-MANUAL-A', 'SERIE-CONS-MANUAL-B'],
        ]]);
        $lote = $empresa->lotesInventario()->where('codigo_lote', 'LOTE-CONS-MANUAL')->firstOrFail();
        $serie = $empresa->seriesInventario()->where('numero_serie', 'SERIE-CONS-MANUAL-A')->firstOrFail();
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-CONS-TRAZA-MANUAL', '2.000000');
        $componenteId = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->componentes()->firstOrFail()->getKey();
        $reservaId = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => $componenteId, 'almacen_id' => $almacen->id,
            'cantidad' => '1.000000', 'clave_idempotencia' => 'op-cons-traza-res-001',
        ])->assertCreated()->json('reserva.id');
        $datos = [
            'cantidad' => '1.000000',
            'clave_idempotencia' => 'op-cons-traza-manual-001',
            'lotes' => [[
                'lote_id' => $lote->getKey(),
                'cantidad' => '1.000000',
                'series' => [['serie_id' => $serie->getKey()]],
            ]],
            'motivo_seleccion_lote' => 'Prioridad de uso por orden de producción.',
        ];

        $consumoId = $this->solicitudConToken($token)
            ->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/consumir", $datos)
            ->assertCreated()->assertJsonPath('repetida', false)->json('consumo.id');
        $this->solicitudConToken($token)
            ->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/consumir", $datos)
            ->assertOk()->assertJsonPath('repetida', true)->assertJsonPath('consumo.id', $consumoId);

        $movimientoId = (int) DB::table('consumos_materiales_produccion')->where('id', $consumoId)->value('movimiento_id');
        $this->assertDatabaseHas('movimiento_inventario_lotes', [
            'empresa_id' => $empresa->id, 'movimiento_id' => $movimientoId, 'lote_id' => $lote->getKey(),
            'seleccion_manual' => true, 'seleccionado_por' => $usuario->id,
            'motivo_seleccion' => 'Prioridad de uso por orden de producción.',
        ]);
        $this->assertDatabaseHas('movimiento_inventario_series', [
            'empresa_id' => $empresa->id, 'movimiento_id' => $movimientoId, 'serie_id' => $serie->getKey(),
            'seleccion_manual' => true, 'seleccionado_por' => $usuario->id,
            'motivo_seleccion' => 'Prioridad de uso por orden de producción.',
        ]);
        $datos['lotes'][0]['series'] = [['serie_id' => $empresa->seriesInventario()->where('numero_serie', 'SERIE-CONS-MANUAL-B')->value('id')]];
        $this->solicitudConToken($token)
            ->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/consumir", $datos)
            ->assertStatus(409);
        $this->assertDatabaseCount('consumos_materiales_produccion', 1);
        $this->assertDatabaseCount('movimientos_inventario', 2);
    }

    public function test_consumo_manual_de_series_sin_lotes_audita_usuario_y_motivo(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador('94811000026');
        [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
            $empresa, $token, 'FORM-CONS-SERIE-MANUAL', 'Producto final', 'Material serializado',
        );
        $materiaPrima->forceFill(['controla_series' => true])->save();
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-SERIE-MANUAL', 'nombre' => 'Almacén serializado', 'activo' => true]);
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id, 'producto_id' => $materiaPrima->id, 'cantidad' => '2',
            'costo_unitario' => '1.000000', 'series' => ['SERIE-SIN-LOTE-A', 'SERIE-SIN-LOTE-B'],
        ])->assertCreated();
        $serie = $empresa->seriesInventario()->where('numero_serie', 'SERIE-SIN-LOTE-B')->firstOrFail();
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-CONS-SERIE-MANUAL', '2.000000');
        $componenteId = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->componentes()->firstOrFail()->getKey();
        $reservaId = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => $componenteId, 'almacen_id' => $almacen->id,
            'cantidad' => '2.000000', 'clave_idempotencia' => 'op-cons-serie-manual-res-01',
        ])->assertCreated()->json('reserva.id');

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/consumir", [
            'cantidad' => '1.000000', 'clave_idempotencia' => 'op-cons-serie-manual-01',
            'series' => [['serie_id' => $serie->getKey()]],
            'motivo_seleccion_lote' => 'Se selecciona la unidad identificada para esta orden.',
        ])->assertCreated();

        $movimientoId = (int) DB::table('consumos_materiales_produccion')->where('empresa_id', $empresa->id)->value('movimiento_id');
        $this->assertDatabaseHas('movimiento_inventario_series', [
            'empresa_id' => $empresa->id, 'movimiento_id' => $movimientoId, 'serie_id' => $serie->getKey(),
            'sentido' => 'salida', 'seleccion_manual' => true, 'seleccionado_por' => $usuario->id,
            'motivo_seleccion' => 'Se selecciona la unidad identificada para esta orden.',
        ]);
    }

    public function test_consumo_manual_requiere_permiso_y_motivo_y_rechaza_identidades_ajenas(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador('94811000027');
        [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
            $empresa, $token, 'FORM-CONS-MANUAL-ACL', 'Producto final', 'Material',
        );
        $materiaPrima->forceFill(['controla_lotes' => true])->save();
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-MANUAL-ACL', 'nombre' => 'Almacén manual', 'activo' => true]);
        $this->registrarSaldoConLotes($token, $materiaPrima->id, $almacen->id, '2', [
            ['codigo_lote' => 'LOTE-MANUAL-ACL', 'cantidad' => '2'],
        ]);
        $lote = $empresa->lotesInventario()->where('codigo_lote', 'LOTE-MANUAL-ACL')->firstOrFail();
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-CONS-MANUAL-ACL', '2.000000');
        $componenteId = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->componentes()->firstOrFail()->getKey();
        $reservaId = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => $componenteId, 'almacen_id' => $almacen->id,
            'cantidad' => '1.000000', 'clave_idempotencia' => 'op-cons-manual-acl-res-01',
        ])->assertCreated()->json('reserva.id');
        $ruta = "/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/consumir";
        $base = ['cantidad' => '1.000000', 'lotes' => [['lote_id' => $lote->getKey(), 'cantidad' => '1.000000']]];

        $this->solicitudConToken($token)->postJson($ruta, [
            ...$base, 'clave_idempotencia' => 'op-cons-manual-sin-motivo',
        ])->assertUnprocessable()->assertJsonValidationErrors(['motivo_seleccion_lote']);

        $serieDeProductoNoSerializado = $empresa->seriesInventario()->create([
            'producto_id' => $materiaPrima->getKey(), 'lote_id' => $lote->getKey(),
            'almacen_id' => $almacen->getKey(), 'numero_serie' => 'SERIE-NO-CONTROLADA',
            'estado' => InventarioSerie::ESTADO_DISPONIBLE,
        ]);
        $this->solicitudConToken($token)->postJson($ruta, [
            ...$base, 'clave_idempotencia' => 'op-cons-manual-serie-no-controlada',
            'motivo_seleccion_lote' => 'No aplica serie a este producto.',
            'lotes' => [[
                'lote_id' => $lote->getKey(), 'cantidad' => '1.000000',
                'series' => [['serie_id' => $serieDeProductoNoSerializado->getKey()]],
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['lotes']);

        $this->registrar->setPermissionsTeamId($empresa->getKey());
        try {
            $rol = Role::query()->where('empresa_id', $empresa->getKey())->where('codigo_sistema', 'administrador')->firstOrFail();
            $rol->revokePermissionTo('inventario.lotes.seleccion_manual');
            $this->registrar->forgetCachedPermissions();
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }
        $this->solicitudConToken($token)->postJson($ruta, [
            ...$base, 'clave_idempotencia' => 'op-cons-manual-sin-permiso',
            'motivo_seleccion_lote' => 'Motivo legítimo.',
        ])->assertForbidden();

        [, $empresaAjena, $tokenAjeno] = $this->prepararAdministrador('94811000028');
        [$formulaAjena, $versionAjena, , $productoAjeno] = $this->crearFormulaPublicada(
            $empresaAjena, $tokenAjeno, 'FORM-CONS-MANUAL-AJENO', 'Producto final', 'Material',
        );
        $productoAjeno->forceFill(['controla_lotes' => true])->save();
        $almacenAjeno = $empresaAjena->almacenes()->create(['codigo' => 'ALM-MANUAL-AJENO', 'nombre' => 'Almacén ajeno', 'activo' => true]);
        $this->registrarSaldoConLotes($tokenAjeno, $productoAjeno->id, $almacenAjeno->id, '2', [
            ['codigo_lote' => 'LOTE-MANUAL-AJENO', 'cantidad' => '2'],
        ]);
        $loteAjeno = $empresaAjena->lotesInventario()->where('codigo_lote', 'LOTE-MANUAL-AJENO')->firstOrFail();
        $this->solicitudConToken($token)->postJson($ruta, [
            ...$base, 'clave_idempotencia' => 'op-cons-manual-lote-ajeno',
            'motivo_seleccion_lote' => 'Prueba de aislamiento.',
            'lotes' => [['lote_id' => $loteAjeno->getKey(), 'cantidad' => '1.000000']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['lotes.0.lote_id']);

        $this->assertDatabaseHas('reservas_materiales_produccion', [
            'empresa_id' => $empresa->id, 'id' => $reservaId,
            'cantidad_consumida' => '0.000000', 'estado' => 'activa',
        ]);
        $this->assertDatabaseCount('consumos_materiales_produccion', 0);
    }

    public function test_fallo_al_registrar_kardex_revierte_consumo_y_conserva_la_reserva(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000022');
        [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
            $empresa, $token, 'FORM-CONS-ROLLBACK', 'Producto final', 'Material', '1.000000', '1.000000', '0.0000',
        );
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-CONS-ROLLBACK', 'nombre' => 'Almacen de produccion', 'activo' => true]);
        $this->registrarSaldo($token, $materiaPrima->id, $almacen->id, '5.000000');
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-CONS-ROLLBACK', '4.000000');
        $componenteId = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->componentes()->firstOrFail()->getKey();
        $reservaId = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => $componenteId, 'almacen_id' => $almacen->id,
            'cantidad' => '3.000000', 'clave_idempotencia' => 'op-cons-res-rollback',
        ])->assertCreated()->json('reserva.id');
        DB::statement("CREATE TRIGGER forzar_fallo_movimiento_cons_prod BEFORE INSERT ON movimientos_inventario BEGIN SELECT RAISE(ABORT, 'fallo de prueba'); END");

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/consumir", [
            'cantidad' => '2.000000', 'clave_idempotencia' => 'op-cons-fallo-001',
        ])->assertServerError();

        $this->assertDatabaseHas('reservas_materiales_produccion', [
            'empresa_id' => $empresa->id, 'id' => $reservaId,
            'cantidad_consumida' => '0.000000', 'estado' => 'activa',
        ]);
        $this->assertDatabaseHas('ordenes_produccion', ['empresa_id' => $empresa->id, 'id' => $ordenId, 'estado' => 'planificada']);
        $this->assertDatabaseCount('consumos_materiales_produccion', 0);
        $this->assertDatabaseCount('reservas_materiales_produccion_eventos', 1);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id, 'almacen_id' => $almacen->id,
            'producto_id' => $materiaPrima->id, 'cantidad' => '5.000000',
        ]);
    }

    public function test_merma_autorizada_reduce_reserva_existencia_y_kardex_de_forma_idempotente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000024');
        [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
            $empresa, $token, 'FORM-MERMA', 'Producto final', 'Material', '1.000000', '1.000000', '0.0000',
        );
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-MERMA', 'nombre' => 'Almacen de produccion', 'activo' => true]);
        $this->registrarSaldo($token, $materiaPrima->id, $almacen->id, '12.000000');
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-MERMA', '10.000000');
        $componenteId = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->componentes()->firstOrFail()->getKey();
        $reservaId = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => $componenteId, 'almacen_id' => $almacen->id,
            'cantidad' => '6.000000', 'clave_idempotencia' => 'op-merma-res-001',
        ])->assertCreated()->json('reserva.id');
        $datos = ['cantidad' => '2.000000', 'motivo' => 'Material danado durante preparacion', 'clave_idempotencia' => 'op-merma-001'];

        $id = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/mermas", $datos)
            ->assertCreated()->assertJsonPath('repetida', false)->assertJsonPath('merma.tipo_movimiento', 'merma_produccion')
            ->assertJsonPath('merma.cantidad', '2.000000')->json('merma.id');
        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/mermas", $datos)
            ->assertOk()->assertJsonPath('repetida', true)->assertJsonPath('merma.id', $id);

        $this->assertDatabaseCount('mermas_materiales_produccion', 1);
        $this->assertDatabaseCount('reservas_materiales_produccion_eventos', 2);
        $this->assertDatabaseHas('reservas_materiales_produccion', [
            'empresa_id' => $empresa->id, 'id' => $reservaId,
            'cantidad_consumida' => '0.000000', 'cantidad_mermada' => '2.000000',
            'cantidad_liberada' => '0.000000', 'estado' => 'parcial',
        ]);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id, 'almacen_id' => $almacen->id,
            'producto_id' => $materiaPrima->id, 'cantidad' => '10.000000',
        ]);
        $this->assertDatabaseHas('movimientos_inventario', [
            'empresa_id' => $empresa->id, 'producto_id' => $materiaPrima->id,
            'tipo' => 'merma_produccion', 'cantidad' => '2.000000',
        ]);
        $this->assertDatabaseHas('reservas_materiales_produccion_eventos', [
            'empresa_id' => $empresa->id, 'reserva_material_id' => $reservaId,
            'tipo' => 'mermada', 'cantidad' => '2.000000', 'motivo' => $datos['motivo'],
        ]);
    }

    public function test_historial_de_mermas_se_pagina_filtra_por_empresa_y_no_expone_costos(): void
    {
        $crearMermas = function (string $documento, string $sufijo, array $motivos): array {
            [, $empresa, $token] = $this->prepararAdministrador($documento);
            [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
                $empresa, $token, 'FORM-REPORTE-MERMA-'.$sufijo, 'Producto final '.$sufijo, 'Material '.$sufijo,
                '1.000000', '1.000000', '0.0000',
            );
            $almacen = $empresa->almacenes()->create([
                'codigo' => 'ALM-REPORTE-MERMA-'.$sufijo,
                'nombre' => 'Almacen reporte '.$sufijo,
                'activo' => true,
            ]);
            $this->registrarSaldo($token, $materiaPrima->id, $almacen->id, '5.000000');
            $ordenId = $this->crearOrden($token, $formula, $version, 'OP-REPORTE-MERMA-'.$sufijo, '4.000000');
            $componenteId = OrdenProduccion::query()->where('empresa_id', $empresa->id)
                ->findOrFail($ordenId)->componentes()->firstOrFail()->getKey();
            $reservaId = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
                'componente_id' => $componenteId,
                'almacen_id' => $almacen->id,
                'cantidad' => '3.000000',
                'clave_idempotencia' => 'reporte-merma-reserva-'.$sufijo,
            ])->assertCreated()->json('reserva.id');

            foreach ($motivos as $indice => $motivo) {
                $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/mermas", [
                    'cantidad' => '0.500000',
                    'motivo' => $motivo,
                    'clave_idempotencia' => 'reporte-merma-'.$sufijo.'-'.$indice,
                ])->assertCreated();
            }

            return [$empresa, $token];
        };

        [$empresaA, $tokenA] = $crearMermas('94811000027', 'A', ['Dano A primero', 'Dano A segundo']);
        [, $tokenB] = $crearMermas('94811000028', 'B', ['Dato privado empresa B']);
        $registradaUtc = DB::table('mermas_materiales_produccion')
            ->where('empresa_id', $empresaA->getKey())
            ->min('created_at');
        $registro = CarbonImmutable::parse($registradaUtc, 'UTC');
        $desde = $registro->subDay()->toDateString();
        $hasta = $registro->addDay()->toDateString();
        $this->assertSame(2, DB::table('mermas_materiales_produccion')->where('empresa_id', $empresaA->getKey())->count());

        $paginaUno = $this->solicitudConToken($tokenA)
            ->getJson("/api/fabricacion/mermas?desde={$desde}&hasta={$hasta}&pagina=1&por_pagina=1")
            ->assertOk()
            ->assertJsonPath('reporte.paginacion.total', 2)
            ->assertJsonPath('reporte.paginacion.pagina', 1)
            ->assertJsonPath('reporte.datos.0.tipo_movimiento', 'merma_produccion')
            ->assertJsonPath('reporte.datos.0.cantidad', '0.500000')
            ->assertJsonMissingPath('reporte.datos.0.costo_total_snapshot');
        $this->assertStringNotContainsString('Dato privado empresa B', $paginaUno->getContent());
        $this->assertStringNotContainsString('Material B', $paginaUno->getContent());

        $this->solicitudConToken($tokenA)
            ->getJson("/api/fabricacion/mermas?desde={$desde}&hasta={$hasta}&pagina=2&por_pagina=1")
            ->assertOk()
            ->assertJsonPath('reporte.paginacion.pagina', 2)
            ->assertJsonPath('reporte.datos.0.orden_codigo', 'OP-REPORTE-MERMA-A');

        DB::table('mermas_materiales_produccion')
            ->where('empresa_id', $empresaA->getKey())
            ->where('motivo', 'Dano A primero')
            ->update(['motivo' => '=HYPERLINK("https://example.test","x")']);
        $respuestaCsv = $this->solicitudConToken($tokenA)
            ->get("/api/fabricacion/mermas/exportar?desde={$desde}&hasta={$hasta}")
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $csv = $respuestaCsv->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('Dano A segundo', $csv);
        $this->assertStringNotContainsString('Dato privado empresa B', $csv);
        $this->assertStringContainsString('mermas_produccion_'.$desde.'_'.$hasta.'.csv', (string) $respuestaCsv->headers->get('content-disposition'));

        $lector = User::factory()->create();
        $empresaA->usuarios()->attach($lector->getKey(), ['rol' => 'consulta', 'activo' => true]);
        $this->registrar->setPermissionsTeamId($empresaA->getKey());
        try {
            $rolLector = Role::query()->create([
                'name' => 'consulta-mermas-'.$empresaA->getKey(),
                'guard_name' => 'web',
                'empresa_id' => $empresaA->getKey(),
            ]);
            $rolLector->syncPermissions([Permission::findOrCreate('fabricacion.ordenes.ver', 'web')]);
            $lector->assignRole($rolLector);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
        }
        $this->solicitudConToken($this->crearToken($lector, $empresaA, 'lector-mermas'))
            ->get("/api/fabricacion/mermas/exportar?desde={$desde}&hasta={$hasta}")
            ->assertForbidden();

        $this->solicitudConToken($tokenA)
            ->getJson("/api/fabricacion/mermas?desde={$desde}&hasta={$hasta}&empresa_id=2")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($tokenA)
            ->get("/api/fabricacion/mermas/exportar?desde={$desde}&hasta={$hasta}&empresa_id=2")
            ->assertUnprocessable();
        Auth::forgetGuards();
        $this->withToken('')->getJson("/api/fabricacion/mermas?desde={$desde}&hasta={$hasta}")->assertUnauthorized();
        $this->withToken('')->withHeader('Accept', 'application/json, text/csv')
            ->get("/api/fabricacion/mermas/exportar?desde={$desde}&hasta={$hasta}")
            ->assertUnauthorized();
    }

    public function test_merma_mayor_al_saldo_activo_se_rechaza_y_falla_el_kardex_sin_perder_la_reserva(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000025');
        [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
            $empresa, $token, 'FORM-MERMA-ROLLBACK', 'Producto final', 'Material', '1.000000', '1.000000', '0.0000',
        );
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-MERMA-ROLLBACK', 'nombre' => 'Almacen', 'activo' => true]);
        $this->registrarSaldo($token, $materiaPrima->id, $almacen->id, '5.000000');
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-MERMA-ROLLBACK', '4.000000');
        $componenteId = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->componentes()->firstOrFail()->getKey();
        $reservaId = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => $componenteId, 'almacen_id' => $almacen->id,
            'cantidad' => '3.000000', 'clave_idempotencia' => 'op-merma-res-rollback',
        ])->assertCreated()->json('reserva.id');
        $url = "/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/mermas";

        $this->solicitudConToken($token)->postJson($url, [
            'cantidad' => '4.000000', 'motivo' => 'Exceso', 'clave_idempotencia' => 'op-merma-exceso',
        ])->assertStatus(409);
        $this->assertDatabaseCount('mermas_materiales_produccion', 0);

        DB::statement("CREATE TRIGGER forzar_fallo_movimiento_merma BEFORE INSERT ON movimientos_inventario BEGIN SELECT RAISE(ABORT, 'fallo de prueba'); END");
        $this->solicitudConToken($token)->postJson($url, [
            'cantidad' => '2.000000', 'motivo' => 'Daño en la preparacion', 'clave_idempotencia' => 'op-merma-fallo',
        ])->assertServerError();

        $this->assertDatabaseCount('mermas_materiales_produccion', 0);
        $this->assertDatabaseCount('reservas_materiales_produccion_eventos', 1);
        $this->assertDatabaseHas('reservas_materiales_produccion', [
            'empresa_id' => $empresa->id, 'id' => $reservaId,
            'cantidad_mermada' => '0.000000', 'estado' => 'activa',
        ]);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id, 'almacen_id' => $almacen->id,
            'producto_id' => $materiaPrima->id, 'cantidad' => '5.000000',
        ]);
    }

    public function test_usuario_sin_permiso_no_puede_registrar_merma_y_empresa_id_es_rechazado(): void
    {
        [, $empresa, $tokenAdmin] = $this->prepararAdministrador('94811000026');
        [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
            $empresa, $tokenAdmin, 'FORM-MERMA-PERMISO', 'Producto final', 'Material', '1.000000', '1.000000', '0.0000',
        );
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-MERMA-PERMISO', 'nombre' => 'Almacen', 'activo' => true]);
        $this->registrarSaldo($tokenAdmin, $materiaPrima->id, $almacen->id, '5.000000');
        $ordenId = $this->crearOrden($tokenAdmin, $formula, $version, 'OP-MERMA-PERMISO', '4.000000');
        $componenteId = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->componentes()->firstOrFail()->getKey();
        $reservaId = $this->solicitudConToken($tokenAdmin)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => $componenteId, 'almacen_id' => $almacen->id,
            'cantidad' => '3.000000', 'clave_idempotencia' => 'op-merma-res-permiso',
        ])->assertCreated()->json('reserva.id');

        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'consulta', 'activo' => true]);
        $token = $this->crearToken($usuario, $empresa, 'sin-permiso-merma');
        $url = "/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/mermas";

        $this->solicitudConToken($token)->postJson($url, [
            'cantidad' => '1.000000', 'motivo' => 'No autorizado', 'clave_idempotencia' => 'op-merma-no-autorizada',
        ])->assertForbidden();
        $this->solicitudConToken($tokenAdmin)->postJson($url, [
            'empresa_id' => $empresa->id, 'cantidad' => '1.000000', 'motivo' => 'Campo no permitido',
            'clave_idempotencia' => 'op-merma-empresa-id',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('mermas_materiales_produccion', 0);
    }

    public function test_reporte_de_costos_operativos_suma_snapshots_sin_modificar_inventario(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000991');
        [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
            $empresa, $token, 'FORM-COSTOS-OPERATIVOS', 'Producto final', 'Material', '1.000000', '1.000000', '0.0000',
        );
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-COSTOS-OPERATIVOS', 'nombre' => 'Almacen', 'activo' => true]);
        $this->registrarSaldo($token, $materiaPrima->id, $almacen->id, '12.000000');
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-COSTOS-OPERATIVOS', '4.000000');
        $componenteId = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->componentes()->firstOrFail()->getKey();
        $reservaId = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => $componenteId,
            'almacen_id' => $almacen->id,
            'cantidad' => '3.000000',
            'clave_idempotencia' => 'op-costos-reserva',
        ])->assertCreated()->json('reserva.id');
        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/consumir", [
            'cantidad' => '1.000000', 'clave_idempotencia' => 'op-costos-consumo',
        ])->assertCreated();
        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/mermas", [
            'cantidad' => '2.000000',
            'motivo' => 'Prueba de suma de snapshots',
            'clave_idempotencia' => 'op-costos-merma',
        ])->assertCreated();

        $movimientosAntes = DB::table('movimientos_inventario')->where('empresa_id', $empresa->id)->count();
        $existenciaAntes = DB::table('existencias_almacen')->where('empresa_id', $empresa->id)
            ->where('almacen_id', $almacen->id)->where('producto_id', $materiaPrima->id)->value('cantidad');

        $respuesta = $this->solicitudConToken($token)->getJson("/api/fabricacion/ordenes/{$ordenId}/costos-operativos")
            ->assertOk()
            ->assertJsonPath('reporte.orden.codigo', 'OP-COSTOS-OPERATIVOS')
            ->assertJsonPath('reporte.moneda', 'PEN')
            ->assertJsonPath('reporte.costo_snapshot_consumido', '1.0000000000')
            ->assertJsonPath('reporte.costo_snapshot_merma', '2.0000000000')
            ->assertJsonMissingPath('reporte.cantidad_consumida')
            ->assertJsonMissingPath('reporte.cantidad_mermada')
            ->assertJsonPath('reporte.componentes.0.componente_id', $componenteId)
            ->assertJsonPath('reporte.componentes.0.codigo_producto', $materiaPrima->codigo)
            ->assertJsonPath('reporte.componentes.0.cantidad_requerida', '4.000000')
            ->assertJsonPath('reporte.componentes.0.diferencia_vs_requerido', '-1.000000');

        $this->assertStringContainsString('No son costo de producto terminado', $respuesta->json('reporte.alcance'));
        $this->assertSame($movimientosAntes, DB::table('movimientos_inventario')->where('empresa_id', $empresa->id)->count());
        $this->assertSame($existenciaAntes, DB::table('existencias_almacen')->where('empresa_id', $empresa->id)
            ->where('almacen_id', $almacen->id)->where('producto_id', $materiaPrima->id)->value('cantidad'));
    }

    public function test_reporte_de_costos_operativos_exige_permiso_especifico_y_oculta_ordenes_ajenas(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('94811000992');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('94811000993');
        [$formulaB, $versionB] = $this->crearFormulaPublicada($empresaB, $tokenB, 'FORM-COSTO-AJENO');
        $ordenB = $this->crearOrden($tokenB, $formulaB, $versionB, 'OP-COSTO-AJENO', '1.000000');

        $lector = User::factory()->create();
        $empresaA->usuarios()->attach($lector->id, ['rol' => 'consulta', 'activo' => true]);
        Permission::findOrCreate('fabricacion.ordenes.ver', 'web');
        $rolLector = Role::query()->create([
            'empresa_id' => $empresaA->id,
            'name' => 'lector-costos-operativos',
            'guard_name' => 'web',
        ]);
        $rolLector->givePermissionTo('fabricacion.ordenes.ver');
        $this->registrar->setPermissionsTeamId($empresaA->id);
        try {
            $lector->assignRole($rolLector);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $lector->unsetRelation('roles')->unsetRelation('permissions');
        }
        $tokenLector = $this->crearToken($lector, $empresaA, 'lector-sin-permiso-costos');

        $this->solicitudConToken($tokenLector)->getJson("/api/fabricacion/ordenes/{$ordenB}/costos-operativos")->assertForbidden();
        $this->solicitudConToken($tokenA)->getJson("/api/fabricacion/ordenes/{$ordenB}/costos-operativos")->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson("/api/fabricacion/ordenes/{$ordenB}/costos-operativos?empresa_id={$empresaB->id}")->assertUnprocessable();
        Auth::forgetGuards();
        $this->withHeaders(['Authorization' => ''])->getJson("/api/fabricacion/ordenes/{$ordenB}/costos-operativos")->assertUnauthorized();
    }

    public function test_reserva_insuficiente_no_crea_registros_y_fallo_del_evento_revierte_la_liberacion(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000012');
        [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
            $empresa, $token, 'FORM-RES-ROLLBACK', 'Producto final', 'Material', '1.000000', '1.000000', '0.0000',
        );
        $almacen = $empresa->almacenes()->create([
            'codigo' => 'ALM-RES-ROLLBACK', 'nombre' => 'Almacen de produccion', 'activo' => true,
        ]);
        $this->registrarSaldo($token, $materiaPrima->id, $almacen->id, '5.000000');
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-RES-ROLLBACK', '4.000000');
        $componenteId = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->componentes()->firstOrFail()->getKey();

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => $componenteId, 'almacen_id' => $almacen->id,
            'cantidad' => '6.000000', 'clave_idempotencia' => 'op-insuficiente-001',
        ])->assertStatus(409);
        $this->assertDatabaseCount('reservas_materiales_produccion', 0);
        $this->assertDatabaseCount('reservas_materiales_produccion_eventos', 0);

        $reservaId = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => $componenteId, 'almacen_id' => $almacen->id,
            'cantidad' => '3.000000', 'clave_idempotencia' => 'op-reserva-rollback-001',
        ])->assertCreated()->json('reserva.id');
        DB::statement("CREATE TRIGGER forzar_fallo_evento_reserva BEFORE INSERT ON reservas_materiales_produccion_eventos BEGIN SELECT RAISE(ABORT, 'fallo de prueba'); END");

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/liberar", [
            'cantidad' => '1.000000', 'motivo' => 'Prueba de rollback',
            'clave_idempotencia' => 'op-liberacion-rollback-001',
        ])->assertServerError();

        $this->assertDatabaseHas('reservas_materiales_produccion', [
            'empresa_id' => $empresa->id, 'id' => $reservaId,
            'cantidad_reservada' => '3.000000', 'cantidad_liberada' => '0.000000', 'estado' => 'activa',
        ]);
        $this->assertDatabaseCount('reservas_materiales_produccion_eventos', 1);
    }

    public function test_reserva_virtual_de_produccion_respeta_fefo_ante_reservas_de_venta(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000016');
        [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
            $empresa, $token, 'FORM-RES-FEFO', 'Producto final', 'Material con vencimiento', '1.000000', '1.000000', '0.0000',
        );
        $materiaPrima->forceFill(['controla_lotes' => true, 'controla_vencimientos' => true])->save();
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-RES-FEFO', 'nombre' => 'FEFO', 'activo' => true]);
        $this->registrarSaldoConLotes($token, $materiaPrima->id, $almacen->id, '10.000000', [
            ['codigo_lote' => 'LOTE-TARDIO', 'cantidad' => '6.000000', 'fecha_vencimiento' => '2099-02-01'],
            ['codigo_lote' => 'LOTE-TEMPRANO', 'cantidad' => '4.000000', 'fecha_vencimiento' => '2099-01-01'],
        ]);
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-RES-FEFO', '3.000000');
        $componenteId = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->componentes()->firstOrFail()->getKey();
        $reservaProduccion = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => $componenteId, 'almacen_id' => $almacen->id,
            'cantidad' => '3.000000', 'clave_idempotencia' => 'op-reserva-fefo-001',
        ])->assertCreated()->json('reserva');

        $consumo = $this->solicitudConToken($token)->postJson(
            "/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaProduccion['id']}/consumir",
            ['cantidad' => '2.000000', 'clave_idempotencia' => 'op-consumo-fefo-001'],
        )->assertCreated()->assertJsonPath('consumo.tipo_movimiento', 'consumo_produccion')->json('consumo');
        $lotesConsumidos = DB::table('movimiento_inventario_lotes as ml')
            ->join('inventario_lotes as l', function ($join): void {
                $join->on('l.empresa_id', '=', 'ml.empresa_id')->on('l.id', '=', 'ml.lote_id');
            })
            ->where('ml.empresa_id', $empresa->id)
            ->where('ml.movimiento_id', $consumo['movimiento_id'])
            ->orderBy('ml.id')
            ->get(['l.codigo_lote', 'ml.cantidad'])
            ->map(fn (object $fila): array => [
                'codigo_lote' => $fila->codigo_lote,
                'cantidad' => (string) BigDecimal::of((string) $fila->cantidad)->toScale(6, RoundingMode::Unnecessary),
            ])->all();
        $this->assertSame([['codigo_lote' => 'LOTE-TEMPRANO', 'cantidad' => '2.000000']], $lotesConsumidos);

        $cliente = $empresa->terceros()->create([
            'tipo_documento' => 'RUC', 'numero_documento' => 'CLI-RES-FEFO',
            'razon_social' => 'Cliente FEFO', 'es_cliente' => true, 'activo' => true,
        ]);
        $pedido = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'tercero_id' => $cliente->id,
            'fecha' => now()->toDateString(),
            'detalles' => [['producto_id' => $materiaPrima->id, 'cantidad' => '5.000000']],
        ])->assertCreated();
        $pedidoId = $pedido->json('pedido.id');
        $detalleId = $pedido->json('pedido.detalles.0.id');
        $this->solicitudConToken($token)->postJson("/api/ventas/{$pedidoId}/aprobar")->assertOk();
        $ventaReservaId = $this->solicitudConToken($token)->postJson("/api/ventas/{$pedidoId}/detalles/{$detalleId}/reservas", [
            'almacen_id' => $almacen->id, 'cantidad' => '5.000000', 'clave_idempotencia' => 'venta-reserva-fefo-001',
        ])->assertCreated()->json('reserva.id');

        $asignaciones = DB::table('inventario_reserva_asignaciones as a')
            ->join('inventario_lotes as l', function ($join): void {
                $join->on('l.empresa_id', '=', 'a.empresa_id')->on('l.id', '=', 'a.lote_id');
            })
            ->where('a.empresa_id', $empresa->id)
            ->where('a.reserva_id', $ventaReservaId)
            ->orderBy('l.codigo_lote')
            ->get(['l.codigo_lote', 'a.cantidad_reservada']);
        $this->assertSame([
            'LOTE-TARDIO' => '4.000000',
            'LOTE-TEMPRANO' => '1.000000',
        ], $asignaciones->mapWithKeys(fn (object $fila): array => [
            $fila->codigo_lote => (string) BigDecimal::of((string) $fila->cantidad_reservada)->toScale(6, RoundingMode::Unnecessary),
        ])->all());
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id, 'almacen_id' => $almacen->id,
            'producto_id' => $materiaPrima->id, 'cantidad' => '8.000000',
        ]);
    }

    public function test_consumo_real_rechaza_lote_que_vencio_despues_de_reservarse(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000023');
        [$formula, $version, , $materiaPrima] = $this->crearFormulaPublicada(
            $empresa, $token, 'FORM-RES-VENCIDO', 'Producto final', 'Material con vencimiento', '1.000000', '1.000000', '0.0000',
        );
        $materiaPrima->forceFill(['controla_lotes' => true, 'controla_vencimientos' => true])->save();
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-RES-VENCIDO', 'nombre' => 'Vencimientos', 'activo' => true]);
        $this->registrarSaldoConLotes($token, $materiaPrima->id, $almacen->id, '5.000000', [
            ['codigo_lote' => 'LOTE-RESERVA-VENCE', 'cantidad' => '5.000000', 'fecha_vencimiento' => '2099-01-01'],
        ]);
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-RES-VENCIDO', '2.000000');
        $componenteId = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->componentes()->firstOrFail()->getKey();
        $reservaId = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => $componenteId, 'almacen_id' => $almacen->id,
            'cantidad' => '2.000000', 'clave_idempotencia' => 'op-reserva-vence-001',
        ])->assertCreated()->json('reserva.id');
        $movimientosIniciales = $empresa->movimientosInventario()->count();

        $empresa->lotesInventario()->where('codigo_lote', 'LOTE-RESERVA-VENCE')->update([
            'fecha_vencimiento' => now($empresa->zona_horaria ?: 'UTC')->subDays(5)->toDateString(),
        ]);

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas/{$reservaId}/consumir", [
            'cantidad' => '1.000000', 'clave_idempotencia' => 'op-consumo-vencido-001',
        ])->assertStatus(409);

        $this->assertSame($movimientosIniciales, $empresa->movimientosInventario()->count());
        $this->assertDatabaseHas('reservas_materiales_produccion', [
            'empresa_id' => $empresa->id, 'id' => $reservaId,
            'cantidad_consumida' => '0.000000', 'estado' => 'activa',
        ]);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id, 'almacen_id' => $almacen->id,
            'producto_id' => $materiaPrima->id, 'cantidad' => '5.000000',
        ]);
        $this->assertDatabaseCount('consumos_materiales_produccion', 0);
    }

    public function test_clave_foranea_compuesta_impide_vincular_componente_de_otra_orden_de_la_misma_empresa(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador('94811000017');
        [$formulaA, $versionA] = $this->crearFormulaPublicada($empresa, $token, 'FORM-FK-A');
        [$formulaB, $versionB, , $productoB] = $this->crearFormulaPublicada($empresa, $token, 'FORM-FK-B');
        $ordenA = $this->crearOrden($token, $formulaA, $versionA, 'OP-FK-A', '2.000000');
        $ordenB = $this->crearOrden($token, $formulaB, $versionB, 'OP-FK-B', '2.000000');
        $componenteB = OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenB)->componentes()->firstOrFail();
        $almacen = $empresa->almacenes()->create(['codigo' => 'ALM-FK', 'nombre' => 'Almacen FK', 'activo' => true]);

        try {
            DB::table('reservas_materiales_produccion')->insert([
                'empresa_id' => $empresa->id,
                'orden_produccion_id' => $ordenA,
                'componente_id' => $componenteB->id,
                'producto_id' => $productoB->id,
                'almacen_id' => $almacen->id,
                'usuario_id' => $usuario->id,
                'cantidad_reservada' => '1.000000',
                'cantidad_liberada' => '0.000000',
                'estado' => 'activa',
                'clave_idempotencia' => 'fk-orden-componente-invalida',
                'hash_solicitud' => str_repeat('a', 64),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            // La FK compuesta debe rechazar la combinación de la orden A con el componente B.
        }

        $this->assertDatabaseCount('reservas_materiales_produccion', 0);
    }

    public function test_reservas_de_produccion_estan_aisladas_por_empresa_y_bloquean_cancelacion_hasta_liberarse(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('94811000013');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('94811000014');
        [$formulaA, $versionA, , $materiaPrimaA] = $this->crearFormulaPublicada(
            $empresaA, $tokenA, 'FORM-RES-A', 'Producto final A', 'Material A', '1.000000', '1.000000', '0.0000',
        );
        [$formulaB, $versionB] = $this->crearFormulaPublicada(
            $empresaB, $tokenB, 'FORM-RES-B', 'Producto final B', 'Material B', '1.000000', '1.000000', '0.0000',
        );
        $almacenA = $empresaA->almacenes()->create(['codigo' => 'ALM-RES-A', 'nombre' => 'A', 'activo' => true]);
        $this->registrarSaldo($tokenA, $materiaPrimaA->id, $almacenA->id, '10.000000');
        $ordenA = $this->crearOrden($tokenA, $formulaA, $versionA, 'OP-RES-A', '5.000000');
        $ordenB = $this->crearOrden($tokenB, $formulaB, $versionB, 'OP-RES-B', '5.000000');
        $componenteA = OrdenProduccion::query()->where('empresa_id', $empresaA->id)->findOrFail($ordenA)->componentes()->firstOrFail();
        $reservaId = $this->solicitudConToken($tokenA)->postJson("/api/fabricacion/ordenes/{$ordenA}/reservas", [
            'componente_id' => $componenteA->id, 'almacen_id' => $almacenA->id,
            'cantidad' => '2.000000', 'clave_idempotencia' => 'op-aislamiento-001',
        ])->assertCreated()->json('reserva.id');

        $this->solicitudConToken($tokenB)->getJson("/api/fabricacion/ordenes/{$ordenA}/reservas")->assertNotFound();
        $this->solicitudConToken($tokenB)->postJson("/api/fabricacion/ordenes/{$ordenA}/reservas", [
            'componente_id' => $componenteA->id, 'almacen_id' => $almacenA->id,
            'cantidad' => '1.000000', 'clave_idempotencia' => 'op-cruzada-001',
        ])->assertNotFound();
        $this->solicitudConToken($tokenA)->postJson("/api/fabricacion/ordenes/{$ordenB}/reservas", [
            'componente_id' => $componenteA->id, 'almacen_id' => $almacenA->id,
            'cantidad' => '1.000000', 'clave_idempotencia' => 'op-orden-ajena-001',
        ])->assertNotFound();
        $this->solicitudConToken($tokenA)->postJson("/api/fabricacion/ordenes/{$ordenA}/reservas", [
            'componente_id' => $componenteA->id, 'almacen_id' => $almacenA->id,
            'cantidad' => '1.000000', 'clave_idempotencia' => 'op-empresa-body-001', 'empresa_id' => $empresaB->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->solicitudConToken($tokenA)->postJson("/api/fabricacion/ordenes/{$ordenA}/cancelar", [
            'motivo' => 'Reserva aun activa',
        ])->assertStatus(409);
        $this->assertSame(OrdenProduccion::ESTADO_PLANIFICADA, OrdenProduccion::query()->where('empresa_id', $empresaA->id)->findOrFail($ordenA)->estado);
        $this->assertDatabaseHas('reservas_materiales_produccion', [
            'empresa_id' => $empresaA->id, 'id' => $reservaId, 'cantidad_liberada' => '0.000000', 'estado' => 'activa',
        ]);

        $this->solicitudConToken($tokenA)->postJson("/api/fabricacion/ordenes/{$ordenA}/reservas/{$reservaId}/liberar", [
            'cantidad' => '2.000000', 'motivo' => 'Cancelar la planificacion', 'clave_idempotencia' => 'op-aislamiento-lib-001',
        ])->assertOk()->assertJsonPath('reserva.estado', 'liberada');
        $this->solicitudConToken($tokenA)->postJson("/api/fabricacion/ordenes/{$ordenA}/cancelar", [
            'motivo' => 'Plan cancelado tras liberar materiales',
        ])->assertOk()->assertJsonPath('orden.estado', OrdenProduccion::ESTADO_CANCELADA);
    }

    public function test_consultar_reservas_y_reservar_materiales_exigen_permisos_explicitos(): void
    {
        [, $empresa, $tokenAdmin] = $this->prepararAdministrador('94811000015');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $tokenAdmin, 'FORM-RES-PERM');
        $ordenId = $this->crearOrden($tokenAdmin, $formula, $version, 'OP-RES-PERM', '1.000000');
        $lector = User::factory()->create();
        $empresa->usuarios()->attach($lector->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenLector = $this->crearToken($lector, $empresa, 'lector-reservas-produccion');

        $this->solicitudConToken($tokenLector)->getJson("/api/fabricacion/ordenes/{$ordenId}/reservas")->assertForbidden();
        $this->solicitudConToken($tokenLector)->postJson("/api/fabricacion/ordenes/{$ordenId}/reservas", [
            'componente_id' => 1, 'almacen_id' => 1, 'cantidad' => '1', 'clave_idempotencia' => 'sin-permiso-001',
        ])->assertForbidden();
    }

    public function test_previsualiza_costos_parciales_de_produccion_sin_mover_inventario_ni_contabilizar(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000994');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $token, 'FORM-COSTO-PREVIO');
        $ordenId = $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', [
            'codigo' => 'OP-COSTO-PREVIO',
            'formula_produccion_id' => $formula->id,
            'version_id' => $version->id,
            'cantidad_objetivo' => '10.000000',
        ])->assertCreated()->json('orden.id');
        $movimientosAntes = $empresa->movimientosInventario()->count();

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/costos-preliminares", [
            'unidades_procesadas' => '10.000000',
            'unidades_buenas' => '8.000000',
            'capacidad_normal_unidades' => '20.000000',
            'mano_obra_directa_importe' => '100.0000000000',
            'indirectos_variables_importe' => '20.0000000000',
            'indirectos_fijos_incurridos_importe' => '50.0000000000',
            'wip_final_importe' => '20.0000000000',
        ])->assertOk()
            ->assertJsonPath('previsualizacion.costos.indirectos_fijos_asignados_por_capacidad_normal', '25.0000000000')
            ->assertJsonPath('previsualizacion.costos.indirectos_fijos_no_asignados', '25.0000000000')
            ->assertJsonPath('previsualizacion.costos.costo_acumulado_preliminar', '170.0000000000')
            ->assertJsonPath('previsualizacion.costos.costo_elegible_preliminar', '145.0000000000')
            ->assertJsonPath('previsualizacion.costos.costo_produccion_terminada_preliminar', '125.0000000000')
            ->assertJsonPath('previsualizacion.costos.costo_unitario_terminado_preliminar', '15.6250000000')
            ->assertJsonPath('previsualizacion.estado', 'preliminar_no_contabilizado')
            ->assertJsonPath('previsualizacion.asiento_generado', false)
            ->assertJsonPath('previsualizacion.inventario_actualizado', false);

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/costos-preliminares", [
            'empresa_id' => $empresa->id,
            'unidades_procesadas' => '10.000000',
            'unidades_buenas' => '8.000000',
            'capacidad_normal_unidades' => '20.000000',
            'merma_anormal_importe' => '2.0000000000',
        ])->assertUnprocessable()->assertJsonValidationErrors('empresa_id');

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/costos-preliminares", [
            'unidades_procesadas' => '10.000000',
            'unidades_buenas' => '8.000000',
            'capacidad_normal_unidades' => '20.000000',
            'merma_anormal_importe' => '2.0000000000',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Clasifica el importe completo de las mermas operativas como normal o anormal antes de calcular la vista previa.');

        $this->assertSame($movimientosAntes, $empresa->movimientosInventario()->count());
        $this->assertSame('planificada', OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->estado);
    }

    public function test_simulacion_de_costo_exige_autenticacion(): void
    {
        $this->getJson('/api/fabricacion/ordenes/1/costos-preliminares/simulaciones')->assertUnauthorized();
        $this->postJson('/api/fabricacion/ordenes/1/costos-preliminares/simulaciones', [])->assertUnauthorized();
    }

    public function test_versiona_simulaciones_de_costo_con_idempotencia_y_aislamiento(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('94811000981');
        [$formulaA, $versionA] = $this->crearFormulaPublicada($empresaA, $tokenA, 'FORM-SIM-VERSION-A');
        $ordenA = $this->crearOrden($tokenA, $formulaA, $versionA, 'OP-SIM-VERSION-A', '10.000000');

        [, $empresaB, $tokenB] = $this->prepararAdministrador('94811000982');
        [$formulaB, $versionB] = $this->crearFormulaPublicada($empresaB, $tokenB, 'FORM-SIM-VERSION-B');
        $ordenB = $this->crearOrden($tokenB, $formulaB, $versionB, 'OP-SIM-VERSION-B', '10.000000');

        $rutaA = "/api/fabricacion/ordenes/{$ordenA}/costos-preliminares/simulaciones";
        $rutaB = "/api/fabricacion/ordenes/{$ordenB}/costos-preliminares/simulaciones";
        $clave = '2c0bc8f1-639f-4053-b9b7-ec90f0a88b70';
        $datos = [
            'unidades_procesadas' => '10.000000',
            'unidades_buenas' => '8.000000',
            'capacidad_normal_unidades' => '20.000000',
            'mano_obra_directa_importe' => '100.0000000000',
            'indirectos_variables_importe' => '20.0000000000',
            'indirectos_fijos_incurridos_importe' => '50.0000000000',
            'wip_final_importe' => '20.0000000000',
            'clave_idempotencia' => $clave,
        ];

        $sinSeleccion = User::factory()->create();
        $tokenSinSeleccion = $sinSeleccion->createToken('sin-empresa-activa')->plainTextToken;
        $this->solicitudConToken($tokenSinSeleccion)->getJson($rutaA)->assertStatus(409);

        $primera = $this->solicitudConToken($tokenA)->postJson($rutaA, $datos)
            ->assertCreated()
            ->assertJsonPath('repetida', false)
            ->assertJsonPath('simulacion.version', 1)
            ->assertJsonPath('simulacion.estado', 'preliminar_no_contabilizado')
            ->assertJsonPath('simulacion.snapshot.supuestos.asiento_generado', false)
            ->assertJsonPath('simulacion.snapshot.supuestos.inventario_actualizado', false)
            ->assertJsonMissingPath('simulacion.empresa_id');

        $this->solicitudConToken($tokenA)->postJson($rutaA, $datos)
            ->assertOk()
            ->assertJsonPath('repetida', true)
            ->assertJsonPath('simulacion.id', $primera->json('simulacion.id'));
        $this->solicitudConToken($tokenA)->postJson($rutaA, [...$datos, 'unidades_buenas' => '7.000000'])->assertStatus(409);
        $this->solicitudConToken($tokenA)->getJson($rutaA)->assertOk()->assertJsonPath('simulaciones.total', 1);
        $this->solicitudConToken($tokenA)->getJson($rutaB)->assertNotFound();
        $this->solicitudConToken($tokenB)->getJson($rutaA)->assertNotFound();
        $this->solicitudConToken($tokenB)->postJson($rutaA, $datos)->assertNotFound();
        $this->solicitudConToken($tokenA)->postJson($rutaA, [...$datos, 'empresa_id' => $empresaB->id])
            ->assertUnprocessable()->assertJsonValidationErrors('empresa_id');

        $lector = User::factory()->create();
        $empresaA->usuarios()->attach($lector->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenLector = $this->crearToken($lector, $empresaA, 'lector-simulaciones-costos');
        $this->solicitudConToken($tokenLector)->getJson($rutaA)->assertForbidden();
        $this->solicitudConToken($tokenLector)->postJson($rutaA, $datos)->assertForbidden();

        $this->assertSame(1, SimulacionCostoProduccionPreliminar::query()->where('empresa_id', $empresaA->id)->where('orden_produccion_id', $ordenA)->count());
        $this->assertSame(0, SimulacionCostoProduccionPreliminar::query()->where('empresa_id', $empresaB->id)->count());
        $this->assertSame(OrdenProduccion::ESTADO_PLANIFICADA, OrdenProduccion::query()->where('empresa_id', $empresaA->id)->findOrFail($ordenA)->estado);
    }

    public function test_registra_resultados_parciales_idempotentes_sin_ingresar_producto_ni_costo(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000993');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $token, 'FORM-RESULT-PARCIAL');
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-RESULT-PARCIAL', '5.000000');
        $movimientosAntes = $empresa->movimientosInventario()->count();
        $datos = [
            'cantidad' => '2.500000',
            'fecha_produccion' => '2026-12-21',
            'observacion' => 'Primer lote de unidades buenas',
            'clave_idempotencia' => 'resultado-parcial-001',
        ];

        $primera = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/resultados-preliminares", $datos)
            ->assertCreated()
            ->assertJsonPath('resultado.cantidad', '2.500000')
            ->assertJsonPath('resultado.estado', 'vigente')
            ->assertJsonPath('resumen.objetivo', '5.000000')
            ->assertJsonPath('resumen.reportada', '2.500000')
            ->assertJsonPath('resumen.pendiente', '2.500000')
            ->assertJsonMissingPath('resultado.empresa_id');

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/resultados-preliminares", $datos)
            ->assertOk()->assertJsonPath('repetida', true);
        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/resultados-preliminares", [
            ...$datos,
            'cantidad' => '2.000000',
        ])->assertStatus(409);
        $this->assertDatabaseCount('resultados_preliminares_produccion', 1);
        $this->assertSame(OrdenProduccion::ESTADO_EN_PROCESO, OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->estado);

        $segunda = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/resultados-preliminares", [
            ...$datos,
            'cantidad' => '2.500000',
            'observacion' => 'Segundo lote de unidades buenas',
            'clave_idempotencia' => 'resultado-parcial-002',
        ])->assertCreated()->assertJsonPath('resumen.reportada', '5.000000')->assertJsonPath('resumen.pendiente', '0.000000');

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/resultados-preliminares", [
            ...$datos,
            'cantidad' => '0.000001',
            'observacion' => 'Supera el objetivo',
            'clave_idempotencia' => 'resultado-parcial-003',
        ])->assertStatus(409);
        $this->assertSame(2, DB::table('resultados_preliminares_produccion')->where('empresa_id', $empresa->id)->count());
        $this->assertSame($movimientosAntes, $empresa->movimientosInventario()->count());
        $this->assertSame('0', (string) DB::table('existencias_almacen')->where('empresa_id', $empresa->id)->where('producto_id', $formula->producto_id)->sum('cantidad'));
        $this->assertDatabaseHas('resultados_preliminares_produccion', ['id' => $primera->json('resultado.id'), 'empresa_id' => $empresa->id]);
        $this->assertNotSame($segunda->json('resultado.id'), $primera->json('resultado.id'));
    }

    public function test_exporta_historial_preliminar_completo_por_orden_con_reversiones_y_aislamiento(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('94811000987');
        [$formulaA, $versionA] = $this->crearFormulaPublicada($empresaA, $tokenA, 'FORM-RESULT-CSV-A');
        $ordenA = $this->crearOrden($tokenA, $formulaA, $versionA, 'OP-RESULT-CSV-A', '3.000000');
        $idRevertido = $this->solicitudConToken($tokenA)->postJson("/api/fabricacion/ordenes/{$ordenA}/resultados-preliminares", [
            'cantidad' => '1.250000',
            'fecha_produccion' => '2026-12-18',
            'observacion' => '=HYPERLINK("https://example.test","resultado")',
            'clave_idempotencia' => 'resultado-csv-a-001',
        ])->assertCreated()->json('resultado.id');
        $this->solicitudConToken($tokenA)->postJson("/api/fabricacion/ordenes/{$ordenA}/resultados-preliminares", [
            'cantidad' => '0.750000',
            'fecha_produccion' => '2026-12-19',
            'observacion' => 'Avance del turno tarde',
            'clave_idempotencia' => 'resultado-csv-a-002',
        ])->assertCreated();
        $this->solicitudConToken($tokenA)->postJson("/api/fabricacion/ordenes/{$ordenA}/resultados-preliminares/{$idRevertido}/revertir", [
            'motivo' => '=WEBSERVICE("https://example.test")',
            'clave_idempotencia' => 'reversion-csv-a-001',
        ])->assertOk();

        [, $empresaB, $tokenB] = $this->prepararAdministrador('94811000986');
        [$formulaB, $versionB] = $this->crearFormulaPublicada($empresaB, $tokenB, 'FORM-RESULT-CSV-B');
        $ordenB = $this->crearOrden($tokenB, $formulaB, $versionB, 'OP-RESULT-CSV-B', '1.000000');
        $this->solicitudConToken($tokenB)->postJson("/api/fabricacion/ordenes/{$ordenB}/resultados-preliminares", [
            'cantidad' => '1.000000',
            'fecha_produccion' => '2026-12-20',
            'observacion' => 'Avance privado de otra empresa',
            'clave_idempotencia' => 'resultado-csv-b-001',
        ])->assertCreated();

        $respuesta = $this->solicitudConToken($tokenA)
            ->get("/api/fabricacion/ordenes/{$ordenA}/resultados-preliminares/exportar")
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $csv = $respuesta->streamedContent();

        $this->assertStringContainsString('OP-RESULT-CSV-A', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'=WEBSERVICE", $csv);
        $this->assertStringContainsString('Avance del turno tarde', $csv);
        $this->assertStringContainsString('revertido', $csv);
        $this->assertStringNotContainsString('OP-RESULT-CSV-B', $csv);
        $this->assertStringNotContainsString('Avance privado de otra empresa', $csv);
        $this->assertStringNotContainsString('costo_total_snapshot', $csv);
        $this->assertStringContainsString("resultados_preliminares_orden_{$ordenA}.csv", (string) $respuesta->headers->get('content-disposition'));

        $this->solicitudConToken($tokenA)
            ->get("/api/fabricacion/ordenes/{$ordenB}/resultados-preliminares/exportar")
            ->assertNotFound();
        $this->solicitudConToken($tokenA)
            ->get("/api/fabricacion/ordenes/{$ordenA}/resultados-preliminares/exportar?empresa_id={$empresaB->getKey()}")
            ->assertUnprocessable();

        $lector = User::factory()->create();
        $empresaA->usuarios()->attach($lector->getKey(), ['rol' => 'consulta', 'activo' => true]);
        $this->registrar->setPermissionsTeamId($empresaA->getKey());
        try {
            $rolLector = Role::query()->create([
                'name' => 'lector-resultados-csv-'.$empresaA->getKey(),
                'guard_name' => 'web',
                'empresa_id' => $empresaA->getKey(),
            ]);
            $rolLector->syncPermissions([Permission::findOrCreate('fabricacion.ordenes.ver', 'web')]);
            $lector->assignRole($rolLector);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
        }
        $this->solicitudConToken($this->crearToken($lector, $empresaA, 'lector-resultados-csv'))
            ->get("/api/fabricacion/ordenes/{$ordenA}/resultados-preliminares/exportar")
            ->assertForbidden();
    }

    public function test_resultados_preliminares_estan_aislados_y_empresa_id_no_se_acepta(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador('94811000992');
        [, $empresaB, $tokenB] = $this->prepararAdministrador('94811000991');
        [$formulaA, $versionA] = $this->crearFormulaPublicada($empresaA, $tokenA, 'FORM-RESULT-A');
        [$formulaB, $versionB] = $this->crearFormulaPublicada($empresaB, $tokenB, 'FORM-RESULT-B');
        $ordenA = $this->crearOrden($tokenA, $formulaA, $versionA, 'OP-RESULT-A', '2.000000');
        $ordenB = $this->crearOrden($tokenB, $formulaB, $versionB, 'OP-RESULT-B', '2.000000');

        $this->solicitudConToken($tokenB)->postJson("/api/fabricacion/ordenes/{$ordenB}/resultados-preliminares", [
            'empresa_id' => $empresaA->id,
            'cantidad' => '1.000000',
            'fecha_produccion' => '2026-12-21',
            'clave_idempotencia' => 'resultado-tenant-001',
        ])->assertUnprocessable()->assertJsonValidationErrors('empresa_id');
        $this->solicitudConToken($tokenA)->getJson("/api/fabricacion/ordenes/{$ordenB}/resultados-preliminares")->assertNotFound();
        $this->solicitudConToken($tokenA)->postJson("/api/fabricacion/ordenes/{$ordenB}/resultados-preliminares", [
            'cantidad' => '1.000000',
            'fecha_produccion' => '2026-12-21',
            'clave_idempotencia' => 'resultado-ajeno-001',
        ])->assertNotFound();
        $this->assertDatabaseCount('resultados_preliminares_produccion', 0);
    }

    public function test_reversion_de_resultado_es_idempotente_y_conserva_historial(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000990');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $token, 'FORM-RESULT-REVERSION');
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-RESULT-REVERSION', '5.000000');
        $id = $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/resultados-preliminares", [
            'cantidad' => '3.000000',
            'fecha_produccion' => '2026-12-21',
            'clave_idempotencia' => 'resultado-revertir-001',
        ])->assertCreated()->json('resultado.id');
        $datos = ['motivo' => 'Se corrigio el conteo del turno.', 'clave_idempotencia' => 'reversion-resultado-001'];

        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/resultados-preliminares/{$id}/revertir", $datos)
            ->assertOk()->assertJsonPath('resultado.estado', 'revertido')->assertJsonPath('resumen.reportada', '0.000000');
        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/resultados-preliminares/{$id}/revertir", $datos)
            ->assertOk()->assertJsonPath('repetida', true);
        $this->assertDatabaseCount('resultados_preliminares_produccion', 1);
        $this->assertDatabaseCount('reversiones_resultados_preliminares_produccion', 1);
        $this->solicitudConToken($token)->getJson("/api/fabricacion/ordenes/{$ordenId}/resultados-preliminares")
            ->assertOk()->assertJsonPath('resultados.0.estado', 'revertido')->assertJsonPath('resultados.0.reversion.motivo', $datos['motivo']);
    }

    public function test_resultado_preliminar_impide_cancelar_orden_y_se_exige_permiso_especifico(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador('94811000989');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $token, 'FORM-RESULT-PERM');
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-RESULT-PERM', '1.000000');
        $lector = User::factory()->create();
        $empresa->usuarios()->attach($lector->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenLector = $this->crearToken($lector, $empresa, 'lector-resultados-produccion');
        $datos = ['cantidad' => '1.000000', 'fecha_produccion' => '2026-12-21', 'clave_idempotencia' => 'resultado-sin-permiso-001'];

        $this->solicitudConToken($tokenLector)->postJson("/api/fabricacion/ordenes/{$ordenId}/resultados-preliminares", $datos)->assertForbidden();
        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/resultados-preliminares", $datos)->assertCreated();
        $id = DB::table('resultados_preliminares_produccion')->where('empresa_id', $empresa->id)->value('id');
        $this->solicitudConToken($tokenLector)->postJson("/api/fabricacion/ordenes/{$ordenId}/resultados-preliminares/{$id}/revertir", [
            'motivo' => 'Intento sin permiso',
            'clave_idempotencia' => 'reversion-sin-permiso-001',
        ])->assertForbidden();
        $this->solicitudConToken($token)->postJson("/api/fabricacion/ordenes/{$ordenId}/cancelar", ['motivo' => 'No procede despues del registro'])->assertStatus(409);
        $this->assertSame(OrdenProduccion::ESTADO_EN_PROCESO, OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->estado);
    }

    public function test_fallo_despues_de_insertar_resultado_revierte_resultado_y_estado_de_orden(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador('94811000988');
        [$formula, $version] = $this->crearFormulaPublicada($empresa, $token, 'FORM-RESULT-ROLLBACK');
        $ordenId = $this->crearOrden($token, $formula, $version, 'OP-RESULT-ROLLBACK', '2.000000');
        $fallarAlActualizarOrden = true;
        DB::listen(function (QueryExecuted $consulta) use (&$fallarAlActualizarOrden): void {
            $sql = strtolower(ltrim($consulta->sql));
            if ($fallarAlActualizarOrden && str_starts_with($sql, 'update') && str_contains($sql, 'ordenes_produccion')) {
                $fallarAlActualizarOrden = false;
                throw new \RuntimeException('Fallo de prueba despues de insertar el resultado.');
            }
        });

        try {
            app(ResultadoPreliminarProduccionService::class)->registrar($empresa, $usuario, $ordenId, [
                'cantidad' => '1.000000',
                'fecha_produccion' => '2026-12-21',
                'observacion' => null,
                'clave_idempotencia' => 'resultado-rollback-001',
            ]);
            $this->fail('Se esperaba un fallo despues de insertar el resultado preliminar.');
        } catch (\RuntimeException $excepcion) {
            $this->assertSame('Fallo de prueba despues de insertar el resultado.', $excepcion->getMessage());
        }

        $this->assertDatabaseCount('resultados_preliminares_produccion', 0);
        $this->assertSame(OrdenProduccion::ESTADO_PLANIFICADA, OrdenProduccion::query()->where('empresa_id', $empresa->id)->findOrFail($ordenId)->estado);
    }

    /** @return array{FormulaProduccion, FormulaProduccionVersion, Producto, Producto} */
    private function crearFormulaPublicada(
        Empresa $empresa,
        string $token,
        string $codigo,
        string $nombreFinal = 'Resultado',
        string $nombreComponente = 'Componente',
        string $rendimiento = '1.000000',
        string $cantidadComponente = '1.000000',
        string $merma = '0.0000',
    ): array {
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-'.$codigo,
            'descripcion' => 'Unidad '.$codigo,
            'simbolo' => 'und',
            'activo' => true,
        ]);
        $salida = $this->crearProducto($empresa, $unidad, 'OUT-'.$codigo, $nombreFinal);
        $componente = $this->crearProducto($empresa, $unidad, 'IN-'.$codigo, $nombreComponente);
        $respuesta = $this->solicitudConToken($token)->postJson('/api/fabricacion/formulas', [
            'codigo' => $codigo,
            'nombre' => 'Formula '.$codigo,
            'producto_id' => $salida->id,
            'version' => [
                'rendimiento' => $rendimiento,
                'unidad_medida_id' => $unidad->id,
                'componentes' => [[
                    'producto_id' => $componente->id,
                    'cantidad' => $cantidadComponente,
                    'merma_porcentaje' => $merma,
                ]],
            ],
        ])->assertCreated();
        $formula = FormulaProduccion::query()->where('empresa_id', $empresa->id)->where('codigo', $codigo)->firstOrFail();
        $version = $formula->versiones()->firstOrFail();
        $this->solicitudConToken($token)->postJson("/api/fabricacion/formulas/{$formula->id}/versiones/{$version->id}/publicar")
            ->assertOk();

        return [$formula, $version->fresh(), $salida, $componente];
    }

    private function prepararAdministrador(string $documento): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa '.$documento,
            'numero_documento' => $documento,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        $rol = app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $this->registrar->setPermissionsTeamId($empresa->id);
        try {
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin-'.$documento)];
    }

    private function crearProducto(Empresa $empresa, UnidadMedida $unidad, string $codigo, string $nombre): Producto
    {
        return $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => $codigo,
            'nombre' => $nombre,
            'tipo' => 'producto',
            'precio_venta' => 1,
            'controla_existencias' => true,
            'activo' => true,
        ]);
    }

    private function crearOrden(string $token, FormulaProduccion $formula, FormulaProduccionVersion $version, string $codigo, string $cantidad): int
    {
        return (int) $this->solicitudConToken($token)->postJson('/api/fabricacion/ordenes', [
            'codigo' => $codigo,
            'formula_produccion_id' => $formula->getKey(),
            'version_id' => $version->getKey(),
            'cantidad_objetivo' => $cantidad,
        ])->assertCreated()->json('orden.id');
    }

    private function registrarSaldo(string $token, int $productoId, int $almacenId, string $cantidad): void
    {
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacenId,
            'producto_id' => $productoId,
            'cantidad' => $cantidad,
            'costo_unitario' => '1.000000',
        ])->assertCreated();
    }

    private function registrarSaldoConLotes(string $token, int $productoId, int $almacenId, string $cantidad, array $lotes): void
    {
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacenId,
            'producto_id' => $productoId,
            'cantidad' => $cantidad,
            'costo_unitario' => '1.000000',
            'lotes' => $lotes,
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
