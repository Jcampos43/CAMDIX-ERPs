<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\Empresa;
use App\Models\InventarioLote;
use App\Models\InventarioSerie;
use App\Models\Producto;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TrasladosEnTransitoTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 97200000000;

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

    public function test_traslado_en_transito_recibe_parcialmente_y_reintenta_sin_duplicar(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$origen, $destino, $producto] = $this->prepararArticulo($empresa, 'TRANSITO-PARCIAL');
        $this->registrarSaldo($token, $origen, $producto, '10.000000', '4.5000000000');

        $envio = [
            'almacen_origen_id' => $origen->id,
            'almacen_destino_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '6.000000',
            'referencia' => 'TR-EN-TRANSITO-01',
            'clave_idempotencia' => '6cb3061f-149a-4adf-9dc4-a914ef81fd0a',
        ];
        $respuestaEnvio = $this->solicitudConToken($token)->postJson('/api/inventario/transferencias-en-transito', $envio)
            ->assertCreated()
            ->assertJsonPath('traslado.estado', 'en_transito')
            ->assertJsonPath('traslado.cantidad_enviada', '6.000000')
            ->assertJsonPath('traslado.cantidad_recibida', '0.000000');
        $trasladoId = $respuestaEnvio->json('traslado.id');

        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $origen->id,
            'producto_id' => $producto->id,
            'cantidad' => '4.000000',
        ]);
        $this->assertDatabaseMissing('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $destino->id,
            'producto_id' => $producto->id,
        ]);

        $recepcion = [
            'cantidad' => '2.250000',
            'clave_idempotencia' => 'bc063969-33ad-40fb-a68f-9c0b35080980',
        ];
        $respuestaRecepcion = $this->solicitudConToken($token)->postJson(
            '/api/inventario/transferencias-en-transito/'.$trasladoId.'/recepciones',
            $recepcion,
        )->assertCreated()
            ->assertJsonPath('traslado.estado', 'recibido_parcial')
            ->assertJsonPath('traslado.cantidad_recibida', '2.250000');
        $operacionRecepcionId = $respuestaRecepcion->json('recepcion.operacion_id');

        $this->solicitudConToken($token)->postJson(
            '/api/inventario/transferencias-en-transito/'.$trasladoId.'/recepciones',
            $recepcion,
        )->assertOk()->assertJsonPath('repetida', true)
            ->assertJsonPath('recepcion.operacion_id', $operacionRecepcionId);

        $this->solicitudConToken($token)->postJson(
            '/api/inventario/transferencias-en-transito/'.$trasladoId.'/recepciones',
            ['cantidad' => '2.000000', 'clave_idempotencia' => $recepcion['clave_idempotencia']],
        )->assertStatus(409);

        $this->solicitudConToken($token)->postJson(
            '/api/inventario/transferencias-en-transito/'.$trasladoId.'/recepciones',
            ['cantidad' => '4.000001', 'clave_idempotencia' => '2ad9783b-8843-4d7a-9255-fd0499161151'],
        )->assertStatus(409);

        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '2.250000',
            'costo_promedio' => '4.5000000000',
        ]);
        $this->assertDatabaseCount('traslados_inventario_recepciones', 1);
        $this->assertDatabaseCount('operaciones_inventario_idempotencias', 2);
        $this->assertDatabaseCount('movimientos_inventario', 3);

        $this->solicitudConToken($token)->postJson(
            '/api/inventario/transferencias-en-transito/'.$trasladoId.'/recepciones',
            ['cantidad' => '3.750000', 'clave_idempotencia' => '31c3dcd4-2f1f-46e4-a679-9055b4662d19'],
        )->assertCreated()->assertJsonPath('traslado.estado', 'recibido')
            ->assertJsonPath('traslado.cantidad_recibida', '6.000000');

        $this->assertDatabaseCount('traslados_inventario_recepciones', 2);
        $this->assertDatabaseCount('movimientos_inventario', 4);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '6.000000',
            'costo_promedio' => '4.5000000000',
        ]);
    }

    public function test_trazabilidad_de_lote_y_series_permanece_vinculada_al_envio_en_recepciones_parciales(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$origen, $destino, $producto] = $this->prepararArticulo($empresa, 'TRANSITO-TRAZA');
        $producto->forceFill([
            'controla_lotes' => true,
            'controla_vencimientos' => true,
            'controla_series' => true,
        ])->save();

        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $origen->id,
            'producto_id' => $producto->id,
            'cantidad' => '3.000000',
            'costo_unitario' => '8.25',
            'lotes' => [[
                'codigo_lote' => 'LOTE-TRANSITO-01',
                'cantidad' => '3.000000',
                'fecha_vencimiento' => now()->addMonths(8)->toDateString(),
                'series' => ['SERIE-T-001', 'SERIE-T-002', 'SERIE-T-003'],
            ]],
        ])->assertCreated();

        $serieIds = InventarioSerie::query()->where('empresa_id', $empresa->id)->orderBy('id')->pluck('id')->all();
        $envio = $this->solicitudConToken($token)->postJson('/api/inventario/transferencias-en-transito', [
            'almacen_origen_id' => $origen->id,
            'almacen_destino_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '3.000000',
            'clave_idempotencia' => '69913155-2cb6-428e-996d-6dcc51bde0f2',
        ])->assertCreated();
        $trasladoId = $envio->json('traslado.id');
        $movimientoSalidaId = $envio->json('traslado.movimiento_salida_id');

        $this->assertSame(3, InventarioSerie::query()
            ->where('empresa_id', $empresa->id)
            ->where('estado', InventarioSerie::ESTADO_EN_TRANSITO)
            ->whereNull('almacen_id')
            ->count());

        $this->solicitudConToken($token)->postJson(
            '/api/inventario/transferencias-en-transito/'.$trasladoId.'/recepciones',
            ['cantidad' => '1', 'clave_idempotencia' => '895ad1db-91ed-4fd3-9594-62119da35486'],
        )->assertCreated();

        $serieRecibida = InventarioSerie::query()
            ->where('empresa_id', $empresa->id)
            ->where('almacen_id', $destino->id)
            ->firstOrFail();
        $this->assertContains($serieRecibida->getKey(), $serieIds);
        $this->assertSame(InventarioSerie::ESTADO_DISPONIBLE, $serieRecibida->estado);
        $this->assertSame(2, InventarioSerie::query()
            ->where('empresa_id', $empresa->id)
            ->where('estado', InventarioSerie::ESTADO_EN_TRANSITO)
            ->count());

        $this->solicitudConToken($token)->postJson(
            '/api/inventario/transferencias-en-transito/'.$trasladoId.'/recepciones',
            ['cantidad' => '2', 'clave_idempotencia' => '2ca4e27b-8455-4fb1-922f-1ba5e7c1e753'],
        )->assertCreated()->assertJsonPath('traslado.estado', 'recibido');

        $asignacionesSalida = DB::table('movimiento_inventario_series')
            ->where('empresa_id', $empresa->id)
            ->where('movimiento_id', $movimientoSalidaId)
            ->where('sentido', 'salida')
            ->pluck('serie_id')
            ->map(fn ($id): int => (int) $id)
            ->sort()
            ->values()
            ->all();
        $asignacionesEntrada = DB::table('movimiento_inventario_series')
            ->where('empresa_id', $empresa->id)
            ->where('movimiento_origen_id', $movimientoSalidaId)
            ->where('sentido', 'entrada')
            ->pluck('serie_id')
            ->map(fn ($id): int => (int) $id)
            ->sort()
            ->values()
            ->all();

        $this->assertSame($serieIds, $asignacionesSalida);
        $this->assertSame($serieIds, $asignacionesEntrada);
        $this->assertSame(3, InventarioSerie::query()->where('empresa_id', $empresa->id)->where('almacen_id', $destino->id)->count());
        $this->assertTrue(BigDecimal::of((string) DB::table('movimiento_inventario_lotes')
            ->where('empresa_id', $empresa->id)
            ->where('movimiento_origen_id', $movimientoSalidaId)
            ->where('almacen_id', $destino->id)
            ->where('sentido', 'entrada')
            ->sum('cantidad'))->isEqualTo('3'));
    }

    public function test_traslados_en_transito_se_aislan_por_empresa_y_no_aceptan_contexto_del_cliente(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [$origenA, $destinoA, $productoA] = $this->prepararArticulo($empresaA, 'TRANSITO-A');
        [$origenB, $destinoB, $productoB] = $this->prepararArticulo($empresaB, 'TRANSITO-B');
        $this->registrarSaldo($tokenA, $origenA, $productoA, '4', '2');

        $envio = $this->solicitudConToken($tokenA)->postJson('/api/inventario/transferencias-en-transito', [
            'almacen_origen_id' => $origenA->id,
            'almacen_destino_id' => $destinoA->id,
            'producto_id' => $productoA->id,
            'cantidad' => '3',
            'clave_idempotencia' => 'e7f434e8-a565-4e4e-9b8d-205bc1046f52',
        ])->assertCreated();
        $trasladoId = $envio->json('traslado.id');

        $this->solicitudConToken($tokenB)->getJson('/api/inventario/transferencias-en-transito/'.$trasladoId)->assertNotFound();
        $this->solicitudConToken($tokenB)->postJson('/api/inventario/transferencias-en-transito/'.$trasladoId.'/recepciones', [
            'cantidad' => '1',
            'clave_idempotencia' => 'b39d9e6e-0eb3-4196-9bad-63efea8ca532',
        ])->assertNotFound();
        $this->solicitudConToken($tokenA)->postJson('/api/inventario/transferencias-en-transito', [
            'empresa_id' => $empresaB->id,
            'almacen_origen_id' => $origenB->id,
            'almacen_destino_id' => $destinoB->id,
            'producto_id' => $productoB->id,
            'cantidad' => '1',
            'clave_idempotencia' => 'c72b20ef-4e18-4919-bf45-d91cff0e7d63',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->solicitudConToken($tokenA)->getJson('/api/inventario/transferencias-en-transito?empresa_id='.$empresaB->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($tokenA)->deleteJson('/api/almacenes/'.$destinoA->id)
            ->assertStatus(409);
        $this->assertDatabaseHas('traslados_inventario', ['empresa_id' => $empresaA->id, 'id' => $trasladoId, 'cantidad_recibida' => '0.000000']);
    }

    public function test_recibir_traslado_exige_autenticacion_y_empresa_activa(): void
    {
        [$usuario, $empresa] = $this->prepararAdministrador();
        $tokenSinEmpresa = $usuario->createToken('sin-empresa')->plainTextToken;

        $this->getJson('/api/inventario/transferencias-en-transito')->assertUnauthorized();
        $this->solicitudConToken($tokenSinEmpresa)->getJson('/api/inventario/transferencias-en-transito')
            ->assertStatus(409)->assertJsonPath('code', 'empresa_activa_requerida');
        $this->assertDatabaseHas('empresas', ['id' => $empresa->id]);
    }

    public function test_producto_no_puede_cambiar_configuracion_incompatible_con_traslado_pendiente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$origen, $destino, $producto] = $this->prepararArticulo($empresa, 'TRANSITO-PRODUCTO-PENDIENTE');
        $this->registrarSaldo($token, $origen, $producto, '5.000000', '3.0000000000');

        $this->solicitudConToken($token)->postJson('/api/inventario/transferencias-en-transito', [
            'almacen_origen_id' => $origen->id,
            'almacen_destino_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '5.000000',
            'clave_idempotencia' => '84507dc7-d492-4e31-a17e-36fe84289cf3',
        ])->assertCreated();

        $this->solicitudConToken($token)->patchJson('/api/productos/'.$producto->id, [
            'controla_existencias' => false,
        ])->assertStatus(409);
        $this->solicitudConToken($token)->patchJson('/api/productos/'.$producto->id, [
            'tipo' => 'servicio',
        ])->assertStatus(409);

        $this->assertDatabaseHas('productos', [
            'empresa_id' => $empresa->id,
            'id' => $producto->id,
            'tipo' => 'producto',
            'controla_existencias' => true,
        ]);
        $this->assertDatabaseHas('traslados_inventario', [
            'empresa_id' => $empresa->id,
            'producto_id' => $producto->id,
            'estado' => 'en_transito',
        ]);
    }

    public function test_lote_con_cantidad_pendiente_en_transito_no_puede_darse_de_baja(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$origen, $destino, $producto] = $this->prepararArticulo($empresa, 'TRANSITO-LOTE-PENDIENTE');
        $producto->forceFill(['controla_lotes' => true])->save();
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $origen->id,
            'producto_id' => $producto->id,
            'cantidad' => '5.000000',
            'costo_unitario' => '3.0000000000',
            'lotes' => [[
                'codigo_lote' => 'LOTE-TRANSITO-PENDIENTE',
                'cantidad' => '5.000000',
            ]],
        ])->assertCreated();

        $lote = InventarioLote::query()->where('empresa_id', $empresa->id)->firstOrFail();
        $this->solicitudConToken($token)->postJson('/api/inventario/transferencias-en-transito', [
            'almacen_origen_id' => $origen->id,
            'almacen_destino_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '3.000000',
            'clave_idempotencia' => '313bd376-8fda-4a9e-8997-846272d0e0bc',
        ])->assertCreated();

        $this->solicitudConToken($token)->postJson('/api/inventario/lotes/'.$lote->id.'/bajas', [
            'almacen_id' => $origen->id,
            'cantidad' => '2.000000',
            'motivo' => 'Baja de saldo fisico',
            'clave_idempotencia' => 'fd0ec2aa-9624-48db-83fd-87a5461f4695',
        ])->assertStatus(409);

        $this->assertSame(InventarioLote::ESTADO_DISPONIBLE, $lote->fresh()->estado);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $origen->id,
            'producto_id' => $producto->id,
            'cantidad' => '2.000000',
        ]);
        $this->assertDatabaseCount('traslados_inventario_recepciones', 0);
        $this->assertDatabaseCount('movimientos_inventario', 2);
    }

    public function test_recepcion_rechazada_mientras_el_destino_tenga_conteo_pendiente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$origen, $destino, $producto] = $this->prepararArticulo($empresa, 'TRANSITO-CONTEO-DESTINO');
        $this->registrarSaldo($token, $origen, $producto, '5.000000', '3.0000000000');
        $envio = $this->solicitudConToken($token)->postJson('/api/inventario/transferencias-en-transito', [
            'almacen_origen_id' => $origen->id,
            'almacen_destino_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '3.000000',
            'clave_idempotencia' => '685e64cc-8d2b-4f76-aa04-f7f012cfdf6a',
        ])->assertCreated();
        $trasladoId = $envio->json('traslado.id');

        $this->solicitudConToken($token)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '0.000000',
            'observacion' => 'Conteo fisico previo a recepcion',
        ])->assertCreated()->assertJsonPath('ajuste.estado', 'pendiente');

        $this->solicitudConToken($token)->postJson('/api/inventario/transferencias-en-transito/'.$trasladoId.'/recepciones', [
            'cantidad' => '1.000000',
            'clave_idempotencia' => '1e3bfc5d-876f-43b4-9057-532edc7ee07b',
        ])->assertStatus(409);

        $this->assertDatabaseHas('traslados_inventario', [
            'empresa_id' => $empresa->id,
            'id' => $trasladoId,
            'cantidad_recibida' => '0.000000',
        ]);
        $this->assertDatabaseCount('traslados_inventario_recepciones', 0);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '0.000000',
        ]);
    }

    public function test_reporte_inventario_muestra_mercaderia_en_transito_aislada_por_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [$origenA, $destinoA, $productoA] = $this->prepararArticulo($empresaA, 'REPORTE-TRANSITO-A');
        $this->registrarSaldo($tokenA, $origenA, $productoA, '8.000000', '2.5000000000');
        $this->solicitudConToken($tokenA)->postJson('/api/inventario/transferencias-en-transito', [
            'almacen_origen_id' => $origenA->id,
            'almacen_destino_id' => $destinoA->id,
            'producto_id' => $productoA->id,
            'cantidad' => '3.000000',
            'referencia' => 'REPORTE-TRANSITO-EMPRESA-A',
            'clave_idempotencia' => '2b23047d-677f-4dd0-8b99-1b3295153d6e',
        ])->assertCreated();

        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [$origenB, $destinoB, $productoB] = $this->prepararArticulo($empresaB, 'REPORTE-TRANSITO-B');
        $this->registrarSaldo($tokenB, $origenB, $productoB, '9.000000', '7.0000000000');
        $this->solicitudConToken($tokenB)->postJson('/api/inventario/transferencias-en-transito', [
            'almacen_origen_id' => $origenB->id,
            'almacen_destino_id' => $destinoB->id,
            'producto_id' => $productoB->id,
            'cantidad' => '4.000000',
            'referencia' => 'REPORTE-TRANSITO-EMPRESA-B',
            'clave_idempotencia' => '19f6c735-27dd-4a8b-ab77-ea171db15b65',
        ])->assertCreated();

        $this->solicitudConToken($tokenA)->getJson('/api/reportes/inventario')
            ->assertOk()
            ->assertJsonPath('reporte.transito.cantidad_traslados_pendientes', 1)
            ->assertJsonPath('reporte.transito.valoracion_moneda_base', '7.5000000000')
            ->assertJsonPath('reporte.transito.datos.0.referencia', 'REPORTE-TRANSITO-EMPRESA-A')
            ->assertJsonPath('reporte.transito.datos.0.cantidad_pendiente', '3.000000')
            ->assertJsonMissing(['referencia' => 'REPORTE-TRANSITO-EMPRESA-B']);

        $this->solicitudConToken($tokenB)->getJson('/api/reportes/inventario')
            ->assertOk()
            ->assertJsonPath('reporte.transito.cantidad_traslados_pendientes', 1)
            ->assertJsonPath('reporte.transito.valoracion_moneda_base', '28.0000000000')
            ->assertJsonPath('reporte.transito.datos.0.referencia', 'REPORTE-TRANSITO-EMPRESA-B')
            ->assertJsonMissing(['referencia' => 'REPORTE-TRANSITO-EMPRESA-A']);
    }

    public function test_exportar_traslados_en_transito_aplica_filtros_exporta_todas_las_filas_y_aisla_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [$origenA, $destinoA, $productoA] = $this->prepararArticulo($empresaA, 'EXPORTAR-TRANSITO-A');
        $this->registrarSaldo($tokenA, $origenA, $productoA, '30.000000', '4.5000000000');

        for ($indice = 1; $indice <= 22; $indice++) {
            $referencia = $indice === 1
                ? '=HYPERLINK("TRANSITO-A-01")'
                : 'TRANSITO-A-'.str_pad((string) $indice, 2, '0', STR_PAD_LEFT);

            $this->solicitudConToken($tokenA)->postJson('/api/inventario/transferencias-en-transito', [
                'almacen_origen_id' => $origenA->id,
                'almacen_destino_id' => $destinoA->id,
                'producto_id' => $productoA->id,
                'cantidad' => '1.000000',
                'referencia' => $referencia,
                'clave_idempotencia' => sprintf('30000000-0000-4000-8000-%012d', $indice),
            ])->assertCreated();
        }

        $pagina = $this->solicitudConToken($tokenA)->getJson(
            '/api/inventario/transferencias-en-transito?estado=en_transito&almacen_id='.$origenA->id
                .'&producto_id='.$productoA->id.'&buscar=TRANSITO-A&por_pagina=20'
        )->assertOk()->assertJsonPath('traslados.total', 22);
        $this->assertCount(20, $pagina->json('traslados.data'));

        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [$origenB, $destinoB, $productoB] = $this->prepararArticulo($empresaB, 'EXPORTAR-TRANSITO-B');
        $this->registrarSaldo($tokenB, $origenB, $productoB, '5.000000', '2.0000000000');
        $this->solicitudConToken($tokenB)->postJson('/api/inventario/transferencias-en-transito', [
            'almacen_origen_id' => $origenB->id,
            'almacen_destino_id' => $destinoB->id,
            'producto_id' => $productoB->id,
            'cantidad' => '1.000000',
            'referencia' => 'TRANSITO-B-PRIVADO',
            'clave_idempotencia' => '30000000-0000-4000-8000-000000000023',
        ])->assertCreated();

        $csv = $this->solicitudConToken($tokenA)->get(
            '/api/inventario/transferencias-en-transito/exportar?estado=en_transito&almacen_id='.$origenA->id
                .'&producto_id='.$productoA->id.'&buscar=TRANSITO-A'
        )->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();

        $this->assertStringContainsString('traslado_id,fecha_envio,referencia,estado,almacen_origen_codigo', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertSame(22, substr_count($csv, 'TRANSITO-A-'));
        $this->assertStringNotContainsString('TRANSITO-B-PRIVADO', $csv);
        $this->assertStringNotContainsString('EXPORTAR-TRANSITO-B', $csv);

        $this->solicitudConToken($tokenA)->get('/api/inventario/transferencias-en-transito/exportar?empresa_id='.$empresaB->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);
    }

    public function test_exportar_traslados_en_transito_exige_autenticacion_y_ambos_permisos(): void
    {
        [, $empresa, $tokenAdministrador] = $this->prepararAdministrador();
        $tokenSoloInventario = $this->tokenConPermisos($empresa, 'solo inventario para exportar', ['inventario.ver']);
        $tokenSoloExportacion = $this->tokenConPermisos($empresa, 'solo exportar traslados', ['reportes.exportar']);

        $this->getJson('/api/inventario/transferencias-en-transito/exportar')->assertUnauthorized();
        $this->solicitudConToken($tokenSoloInventario)
            ->get('/api/inventario/transferencias-en-transito/exportar')->assertForbidden();
        $this->solicitudConToken($tokenSoloExportacion)
            ->get('/api/inventario/transferencias-en-transito/exportar')->assertForbidden();
        $this->solicitudConToken($tokenAdministrador)
            ->get('/api/inventario/transferencias-en-transito/exportar')->assertOk();
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa Traslados '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $token = $usuario->createToken('administrador-inventario');
        $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return [$usuario, $empresa, $token->plainTextToken];
    }

    private function prepararArticulo(Empresa $empresa, string $codigo): array
    {
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-'.$codigo,
            'descripcion' => 'Unidad de prueba',
            'simbolo' => 'und',
            'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'PROD-'.$codigo,
            'nombre' => 'Producto '.$codigo,
            'tipo' => 'producto',
            'precio_venta' => '1.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);
        $origen = $empresa->almacenes()->create(['codigo' => 'ORI-'.$codigo, 'nombre' => 'Origen '.$codigo, 'activo' => true]);
        $destino = $empresa->almacenes()->create(['codigo' => 'DES-'.$codigo, 'nombre' => 'Destino '.$codigo, 'activo' => true]);

        return [$origen, $destino, $producto];
    }

    private function registrarSaldo(string $token, Almacen $almacen, Producto $producto, string $cantidad, string $costo): void
    {
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => $cantidad,
            'costo_unitario' => $costo,
        ])->assertCreated();
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /** @param list<string> $nombresPermisos */
    private function tokenConPermisos(Empresa $empresa, string $nombreRol, array $nombresPermisos): string
    {
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($empresa->id);
        $rol = Role::query()->create([
            'name' => $nombreRol.'-'.$empresa->id,
            'guard_name' => 'web',
            'empresa_id' => $empresa->id,
        ]);
        $rol->syncPermissions(array_map(
            fn (string $permiso): Permission => Permission::findOrCreate($permiso, 'web'),
            $nombresPermisos,
        ));
        $usuario->assignRole($rol);
        $usuario->unsetRelation('roles')->unsetRelation('permissions');
        $token = $usuario->createToken($nombreRol)->plainTextToken;
        $usuario->tokens()->latest('id')->firstOrFail()->forceFill(['empresa_id' => $empresa->id])->save();
        $registrar->setPermissionsTeamId(null);

        return $token;
    }
}
