<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\Empresa;
use App\Models\InventarioLote;
use App\Models\InventarioLoteSaldo;
use App\Models\InventarioSerie;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InventarioApiTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    private int $documento = 93100000000;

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

    public function test_promedio_ponderado_movil_kardex_salida_y_prohibicion_de_stock_negativo(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'CENTRAL');

        $saldoInicial = $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10.0000',
            'costo_unitario' => '2.0000000000',
            'referencia' => 'APERTURA-01',
        ])->assertCreated()
            ->assertJsonPath('operacion.tipo', 'saldo_inicial')
            ->assertJsonPath('operacion.movimientos.0.costo_promedio_posterior', '2.0000000000');
        $this->assertNotNull($saldoInicial->json('operacion.fecha_efectiva'));

        $this->solicitudConToken($token)->postJson('/api/inventario/entradas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10',
            'costo_unitario' => '4',
        ])->assertCreated()
            ->assertJsonPath('operacion.movimientos.0.costo_promedio_posterior', '3.0000000000');

        $this->solicitudConToken($token)->postJson('/api/inventario/salidas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '5',
        ])->assertCreated()
            ->assertJsonPath('operacion.movimientos.0.costo_unitario', '3.0000000000')
            ->assertJsonPath('operacion.movimientos.0.cantidad_posterior', '15.000000');

        $this->solicitudConToken($token)->postJson('/api/inventario/salidas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '15.0001',
        ])->assertStatus(409);

        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'costo_unitario' => '1',
        ])->assertStatus(409);

        $this->solicitudConToken($token)->getJson('/api/inventario/existencias?almacen_id='.$almacen->id)
            ->assertOk()
            ->assertJsonPath('existencias.data.0.cantidad', '15.000000')
            ->assertJsonPath('existencias.data.0.costo_promedio', '3.0000000000');

        $this->solicitudConToken($token)->getJson('/api/inventario/kardex?almacen_id='.$almacen->id.'&producto_id='.$producto->id)
            ->assertOk()
            ->assertJsonCount(3, 'movimientos.data')
            ->assertJsonPath('movimientos.data.2.tipo', 'salida');

        $this->assertDatabaseCount('movimientos_inventario', 3);
        $this->assertDatabaseHas('empresa_usuario', ['empresa_id' => $empresa->id, 'user_id' => $usuario->id, 'activo' => true]);
    }

    public function test_lotes_vigentes_se_despachan_por_fefo_y_los_vencidos_quedan_en_cuarentena(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'FEFO');
        $producto->forceFill([
            'controla_lotes' => true,
            'controla_vencimientos' => true,
        ])->save();

        $fechaAyer = '2020-01-01';
        $fechaTemprana = '2099-01-01';
        $fechaTardia = '2099-02-01';

        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10',
            'costo_unitario' => '2.25',
            'lotes' => [
                ['codigo_lote' => 'FEFO-TARDIO', 'cantidad' => '7', 'fecha_vencimiento' => $fechaTardia],
                ['codigo_lote' => 'FEFO-TEMPRANO', 'cantidad' => '3', 'fecha_vencimiento' => $fechaTemprana],
            ],
        ])->assertCreated();

        $this->solicitudConToken($token)->postJson('/api/inventario/entradas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'costo_unitario' => '2.25',
            'lotes' => [
                ['codigo_lote' => 'FEFO-VENCIDO', 'cantidad' => '1', 'fecha_vencimiento' => $fechaAyer],
            ],
        ])->assertCreated();

        $vencido = InventarioLote::query()->where('empresa_id', $empresa->id)->where('codigo_lote', 'FEFO-VENCIDO')->firstOrFail();
        $this->assertSame($fechaAyer, $vencido->fecha_vencimiento?->format('Y-m-d'));
        $this->assertSame(InventarioLote::ESTADO_CUARENTENA, $vencido->estado);

        $this->solicitudConToken($token)->postJson('/api/inventario/salidas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '5',
        ])->assertCreated();

        $asignaciones = DB::table('movimiento_inventario_lotes')
            ->join('movimientos_inventario', 'movimientos_inventario.id', '=', 'movimiento_inventario_lotes.movimiento_id')
            ->join('inventario_lotes', 'inventario_lotes.id', '=', 'movimiento_inventario_lotes.lote_id')
            ->where('movimientos_inventario.empresa_id', $empresa->id)
            ->where('movimientos_inventario.tipo', 'salida')
            ->orderBy('movimiento_inventario_lotes.id')
            ->get(['inventario_lotes.codigo_lote', 'movimiento_inventario_lotes.cantidad']);

        $this->assertSame([
            ['codigo_lote' => 'FEFO-TEMPRANO', 'cantidad' => '3.000000'],
            ['codigo_lote' => 'FEFO-TARDIO', 'cantidad' => '2.000000'],
        ], $asignaciones->map(fn ($fila): array => [
            'codigo_lote' => $fila->codigo_lote,
            'cantidad' => (string) BigDecimal::of((string) $fila->cantidad)->toScale(6),
        ])->all());
        $this->assertSame('1.000000', (string) BigDecimal::of((string) InventarioLoteSaldo::query()->where('lote_id', $vencido->id)->value('cantidad'))->toScale(6));
        $this->assertSame(3, InventarioLote::query()->where('empresa_id', $empresa->id)->count());
    }

    public function test_series_individuales_conservan_identidad_y_almacen_en_una_transferencia(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$origen, $producto] = $this->prepararArticulo($empresa, 'SERIE-ORIGEN');
        $destino = $this->crearAlmacen($empresa, 'SERIE-DESTINO');
        $producto->forceFill(['controla_series' => true])->save();

        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $origen->id,
            'producto_id' => $producto->id,
            'cantidad' => '2',
            'costo_unitario' => '11.75',
            'series' => ['SERIE-001', 'SERIE-002'],
        ])->assertCreated();

        $transferencia = $this->solicitudConToken($token)->postJson('/api/inventario/transferencias', [
            'almacen_origen_id' => $origen->id,
            'almacen_destino_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'clave_idempotencia' => '20f09d42-7fd4-4c4e-8ee9-24f60eea2e85',
        ])->assertCreated();

        $series = InventarioSerie::query()->where('empresa_id', $empresa->id)->orderBy('numero_serie')->get();
        $this->assertCount(2, $series);
        $this->assertSame(InventarioSerie::ESTADO_DISPONIBLE, $series[0]->estado);
        $this->assertSame((int) $destino->id, (int) $series[0]->almacen_id);
        $this->assertSame(InventarioSerie::ESTADO_DISPONIBLE, $series[1]->estado);
        $this->assertSame((int) $origen->id, (int) $series[1]->almacen_id);
        $this->assertSame(4, DB::table('movimiento_inventario_series')->where('empresa_id', $empresa->id)->count());
        $this->assertSame('1.000000', (string) $empresa->existenciasAlmacen()->where('almacen_id', $origen->id)->where('producto_id', $producto->id)->value('cantidad'));
        $this->assertSame('1.000000', (string) $empresa->existenciasAlmacen()->where('almacen_id', $destino->id)->where('producto_id', $producto->id)->value('cantidad'));

        $movimientosTransferencia = collect($transferencia->json('operacion.movimientos'));
        $movimientoSalida = $movimientosTransferencia->firstWhere('tipo', 'transferencia_salida');
        $movimientoEntrada = $movimientosTransferencia->firstWhere('tipo', 'transferencia_entrada');
        $this->assertNotNull($movimientoSalida);
        $this->assertNotNull($movimientoEntrada);
        $this->assertSame((int) $movimientoSalida['id'], (int) DB::table('movimiento_inventario_series')
            ->where('empresa_id', $empresa->id)
            ->where('movimiento_id', $movimientoEntrada['id'])
            ->where('serie_id', $series[0]->id)
            ->value('movimiento_origen_id'));
    }

    public function test_transferencia_conserva_lote_y_serie_y_enlaza_el_movimiento_original(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$origen, $producto] = $this->prepararArticulo($empresa, 'LOTE-SERIE-ORIGEN');
        $destino = $this->crearAlmacen($empresa, 'LOTE-SERIE-DESTINO');
        $producto->forceFill([
            'controla_lotes' => true,
            'controla_vencimientos' => true,
            'controla_series' => true,
        ])->save();

        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $origen->id,
            'producto_id' => $producto->id,
            'cantidad' => '2',
            'costo_unitario' => '14.50',
            'lotes' => [[
                'codigo_lote' => 'LOTE-TRASLADO-01',
                'cantidad' => '2',
                'fecha_vencimiento' => '2099-12-31',
                'series' => ['SER-TRASLADO-01', 'SER-TRASLADO-02'],
            ]],
        ])->assertCreated();

        $respuesta = $this->solicitudConToken($token)->postJson('/api/inventario/transferencias', [
            'almacen_origen_id' => $origen->id,
            'almacen_destino_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'clave_idempotencia' => '85997393-633d-4a2e-bf1a-143ac2b282f1',
        ])->assertCreated();

        $salida = collect($respuesta->json('operacion.movimientos'))->firstWhere('tipo', 'transferencia_salida');
        $entrada = collect($respuesta->json('operacion.movimientos'))->firstWhere('tipo', 'transferencia_entrada');
        $loteId = DB::table('inventario_lotes')->where('empresa_id', $empresa->id)->where('codigo_lote', 'LOTE-TRASLADO-01')->value('id');
        $serieId = DB::table('inventario_series')->where('empresa_id', $empresa->id)->where('numero_serie', 'SER-TRASLADO-01')->value('id');

        $this->assertNotNull($salida);
        $this->assertNotNull($entrada);
        $this->assertDatabaseHas('movimiento_inventario_lotes', [
            'empresa_id' => $empresa->id,
            'movimiento_id' => $entrada['id'],
            'movimiento_origen_id' => $salida['id'],
            'lote_id' => $loteId,
            'sentido' => 'entrada',
        ]);
        $this->assertDatabaseHas('movimiento_inventario_series', [
            'empresa_id' => $empresa->id,
            'movimiento_id' => $entrada['id'],
            'movimiento_origen_id' => $salida['id'],
            'serie_id' => $serieId,
            'sentido' => 'entrada',
        ]);
        $this->assertDatabaseHas('inventario_lotes_saldos', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $destino->id,
            'lote_id' => $loteId,
            'cantidad' => '1.000000',
        ]);
        $this->assertDatabaseHas('inventario_series', [
            'empresa_id' => $empresa->id,
            'id' => $serieId,
            'almacen_id' => $destino->id,
            'estado' => InventarioSerie::ESTADO_DISPONIBLE,
        ]);
    }

    public function test_exportacion_kardex_entrega_historial_completo_y_neutraliza_texto_de_formula(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'EXPORTAR');

        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10.25',
            'costo_unitario' => '3.125',
            'referencia' => '=HYPERLINK("https://example.test")',
        ])->assertCreated();

        $respuesta = $this->solicitudConToken($token)->get(
            '/api/inventario/kardex/exportar?almacen_id='.$almacen->id.'&producto_id='.$producto->id
        )->assertOk();

        $contenido = $respuesta->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $contenido);
        $this->assertStringContainsString('almacen_codigo,almacen,producto_codigo,producto,fecha_hora', $contenido);
        $this->assertStringContainsString("'=HYPERLINK", $contenido);
        $lineas = preg_split('/\r\n|\n|\r/', ltrim($contenido, "\xEF\xBB\xBF"));
        $campos = str_getcsv($lineas[1]);
        $this->assertMatchesRegularExpression('/^10\.25(?:0*)$/', $campos[10]);

        $this->solicitudConToken($token)->getJson(
            '/api/inventario/kardex/exportar?almacen_id='.$almacen->id.'&producto_id='.$producto->id.'&empresa_id='.$empresa->id
        )->assertUnprocessable();
        $this->solicitudConToken($token)->getJson(
            '/api/inventario/kardex/exportar?almacen_id='.$almacen->id.'&producto_id='.$producto->id.'&page=1'
        )->assertUnprocessable();
    }

    public function test_exportacion_kardex_rechaza_referencias_de_otra_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [, $empresaB] = $this->prepararAdministrador();
        [$almacenB, $productoB] = $this->prepararArticulo($empresaB, 'AJENA');

        $this->solicitudConToken($tokenA)->get(
            '/api/inventario/kardex/exportar?almacen_id='.$almacenB->id.'&producto_id='.$productoB->id
        )->assertNotFound();
    }

    public function test_exportacion_kardex_requiere_permisos_de_inventario_y_exportacion(): void
    {
        [, $empresa, $tokenAdmin] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'PERMISOS');
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'consulta', 'activo' => true]);
        $token = $this->crearToken($usuario, $empresa, 'sin-permisos-exportar');

        $this->solicitudConToken($token)->get(
            '/api/inventario/kardex/exportar?almacen_id='.$almacen->id.'&producto_id='.$producto->id
        )->assertForbidden();

        $this->solicitudConToken($tokenAdmin)->getJson(
            '/api/inventario/kardex/exportar?almacen_id='.$almacen->id.'&producto_id='.$producto->id.'&por_pagina=50'
        )->assertUnprocessable();
    }

    public function test_exportacion_de_conteos_aplica_filtros_incluye_diferencias_y_snapshot_trazable(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'CONTEO-CSV');
        $producto->forceFill(['controla_lotes' => true])->save();
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '3.5',
            'costo_unitario' => '1.25',
            'lotes' => [['codigo_lote' => '=LOTE-FORMULA', 'cantidad' => '3.5']],
        ])->assertCreated();
        $this->solicitudConToken($token)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '2.5',
            'observacion' => '=OBSERVACION-FORMULA',
            'lotes' => [['codigo_lote' => '=LOTE-FORMULA', 'cantidad' => '2.5']],
        ])->assertCreated();

        $respuesta = $this->solicitudConToken($token)->get(
            '/api/inventario/ajustes/exportar?estado=pendiente&almacen_id='.$almacen->id
            .'&producto_id='.$producto->id.'&desde='.now()->toDateString().'&hasta='.now()->toDateString()
        )->assertOk();
        $contenido = $respuesta->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $contenido);
        $this->assertStringContainsString('conteo_id,registrado_en,almacen_codigo,almacen,producto_codigo,producto', $contenido);
        $this->assertStringContainsString("'=OBSERVACION-FORMULA", $contenido);
        $this->assertStringContainsString('=LOTE-FORMULA', $contenido);
        $this->assertStringContainsString('-1.000000', $contenido);

        $this->solicitudConToken($token)->getJson('/api/inventario/ajustes/exportar?empresa_id='.$empresa->id)->assertUnprocessable();
        $this->solicitudConToken($token)->getJson('/api/inventario/ajustes/exportar?page=2')->assertUnprocessable();
        $this->solicitudConToken($token)->getJson('/api/inventario/ajustes/exportar?desde=2026-12-20&hasta=2026-12-19')->assertUnprocessable();
    }

    public function test_exportacion_de_conteos_no_expone_otra_empresa_y_exige_permisos(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [$almacenA, $productoA] = $this->prepararArticulo($empresaA, 'CSV-A');
        [$almacenB, $productoB] = $this->prepararArticulo($empresaB, 'CSV-B');
        foreach ([[$tokenA, $almacenA, $productoA, 'A-PRIVADO'], [$tokenB, $almacenB, $productoB, 'B-PRIVADO']] as [$token, $almacen, $producto, $observacion]) {
            $this->solicitudConToken($token)->postJson('/api/inventario/ajustes', [
                'almacen_id' => $almacen->id,
                'producto_id' => $producto->id,
                'cantidad_contada' => '0',
                'observacion' => $observacion,
            ])->assertCreated();
        }

        $contenidoA = $this->solicitudConToken($tokenA)->get('/api/inventario/ajustes/exportar')->assertOk()->streamedContent();
        $this->assertStringContainsString('A-PRIVADO', $contenidoA);
        $this->assertStringNotContainsString('B-PRIVADO', $contenidoA);

        $lector = $this->agregarMiembroConRol($empresaA, 'consulta');
        $tokenLector = $this->crearToken($lector, $empresaA, 'lector-sin-exportacion-conteos');
        $this->solicitudConToken($tokenLector)->get('/api/inventario/ajustes/exportar')->assertForbidden();
    }

    public function test_transferencia_es_atomica_y_conserva_costo_entre_almacenes(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$origen, $producto] = $this->prepararArticulo($empresa, 'ORIGEN');
        $destino = $this->crearAlmacen($empresa, 'DESTINO');

        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $origen->id,
            'producto_id' => $producto->id,
            'cantidad' => '8',
            'costo_unitario' => '2.5000000000',
        ])->assertCreated();

        $this->solicitudConToken($token)->postJson('/api/inventario/transferencias', [
            'almacen_origen_id' => $origen->id,
            'almacen_destino_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '3',
            'clave_idempotencia' => 'ddf56c77-a65c-4fd2-8ff2-a0f32fd7ec29',
            'referencia' => 'TRASLADO-01',
        ])->assertCreated()
            ->assertJsonCount(2, 'operacion.movimientos')
            ->assertJsonPath('operacion.movimientos.0.costo_unitario', '2.5000000000')
            ->assertJsonPath('operacion.movimientos.1.costo_unitario', '2.5000000000');

        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $origen->id,
            'producto_id' => $producto->id,
            'cantidad' => '5.0000',
        ]);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '3.0000',
            'costo_promedio' => '2.5000000000',
        ]);

        $this->solicitudConToken($token)->postJson('/api/inventario/transferencias', [
            'almacen_origen_id' => $origen->id,
            'almacen_destino_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '99',
            'clave_idempotencia' => 'e0254176-a154-42ea-9a58-8ee627544c32',
        ])->assertStatus(409);

        $this->assertDatabaseCount('operaciones_inventario', 2);
        $this->assertDatabaseCount('movimientos_inventario', 3);
    }

    public function test_transferencia_reintentada_reutiliza_operacion_y_conflicto_no_duplica_movimientos(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$origen, $producto] = $this->prepararArticulo($empresa, 'TRASLADO-IDEMPOTENTE');
        $destino = $this->crearAlmacen($empresa, 'TRASLADO-IDEMPOTENTE-DESTINO');
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $origen->id,
            'producto_id' => $producto->id,
            'cantidad' => '4',
            'costo_unitario' => '3',
        ])->assertCreated();

        $solicitud = [
            'almacen_origen_id' => $origen->id,
            'almacen_destino_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '2.000000',
            'clave_idempotencia' => 'db6c0c68-4239-41cc-ad23-c17253549d91',
        ];
        $primera = $this->solicitudConToken($token)->postJson('/api/inventario/transferencias', $solicitud)->assertCreated();
        $segunda = $this->solicitudConToken($token)->postJson('/api/inventario/transferencias', $solicitud)
            ->assertOk()->assertJsonPath('repetida', true);
        $this->assertSame($primera->json('operacion.id'), $segunda->json('operacion.id'));

        $conflicto = $solicitud;
        $conflicto['cantidad'] = '1';
        $this->solicitudConToken($token)->postJson('/api/inventario/transferencias', $conflicto)->assertStatus(409);

        $this->assertSame(2, DB::table('operaciones_inventario')->where('empresa_id', $empresa->id)->count());
        $this->assertSame(3, DB::table('movimientos_inventario')->where('empresa_id', $empresa->id)->count());
        $this->assertSame(1, DB::table('operaciones_inventario_idempotencias')
            ->where('empresa_id', $empresa->id)
            ->where('clave_idempotencia', $solicitud['clave_idempotencia'])
            ->count());
    }

    public function test_fallo_de_transferencia_no_consume_la_clave_de_idempotencia(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$origen, $producto] = $this->prepararArticulo($empresa, 'TRASLADO-ROLLBACK');
        $destino = $this->crearAlmacen($empresa, 'TRASLADO-ROLLBACK-DESTINO');
        $solicitud = [
            'almacen_origen_id' => $origen->id,
            'almacen_destino_id' => $destino->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'clave_idempotencia' => 'ec8e3eb9-5516-41bb-aa65-dc7741551168',
        ];

        $this->solicitudConToken($token)->postJson('/api/inventario/transferencias', $solicitud)->assertStatus(409);
        $this->assertDatabaseMissing('operaciones_inventario_idempotencias', [
            'empresa_id' => $empresa->id,
            'clave_idempotencia' => $solicitud['clave_idempotencia'],
        ]);

        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $origen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'costo_unitario' => '3',
        ])->assertCreated();

        $this->solicitudConToken($token)->postJson('/api/inventario/transferencias', $solicitud)->assertCreated();
    }

    public function test_historial_de_transferencias_se_aisla_por_empresa_y_filtra_sin_exponer_claves(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [$usuarioB, $empresaB] = $this->prepararAdministrador();
        $tokenB = $this->crearToken($usuarioB, $empresaB, 'admin-b');

        $registrarTraslado = function (Empresa $empresa, string $token, string $codigo, string $referencia): int {
            [$origen, $producto] = $this->prepararArticulo($empresa, $codigo.'-ORIGEN');
            $destino = $this->crearAlmacen($empresa, $codigo.'-DESTINO');

            $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
                'almacen_id' => $origen->id,
                'producto_id' => $producto->id,
                'cantidad' => '5',
                'costo_unitario' => '2',
            ])->assertCreated();

            return $this->solicitudConToken($token)->postJson('/api/inventario/transferencias', [
                'almacen_origen_id' => $origen->id,
                'almacen_destino_id' => $destino->id,
                'producto_id' => $producto->id,
                'cantidad' => '2',
                'clave_idempotencia' => (string) Str::uuid(),
                'referencia' => $referencia,
            ])->assertCreated()->json('operacion.id');
        };

        $idA = $registrarTraslado($empresaA, $tokenA, 'HIST-A', 'TRASLADO-A');
        $idB = $registrarTraslado($empresaB, $tokenB, 'HIST-B', 'TRASLADO-B');

        $this->solicitudConToken($tokenA)->getJson('/api/inventario/transferencias?buscar=TRASLADO-A')
            ->assertOk()
            ->assertJsonCount(1, 'transferencias.data')
            ->assertJsonPath('transferencias.data.0.id', $idA)
            ->assertJsonPath('transferencias.data.0.movimientos.0.producto.codigo', 'PROD-HIST-A-ORIGEN')
            ->assertJsonMissing(['id' => $idB])
            ->assertJsonMissingPath('transferencias.data.0.clave_idempotencia');

        $this->solicitudConToken($tokenA)->getJson('/api/inventario/transferencias/'.$idB)->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/inventario/transferencias/'.$idA)->assertOk()
            ->assertJsonPath('transferencia.id', $idA)
            ->assertJsonMissingPath('transferencia.clave_idempotencia');
        $this->solicitudConToken($tokenA)->getJson('/api/inventario/transferencias?empresa_id='.$empresaB->id)->assertUnprocessable();
        $this->solicitudConToken($tokenA)->getJson('/api/inventario/transferencias/'.$idA.'?empresa_id='.$empresaB->id)->assertUnprocessable();
        $this->solicitudConToken($tokenA)->getJson('/api/inventario/transferencias?almacen_id=999999')->assertOk()
            ->assertJsonCount(0, 'transferencias.data');
    }

    public function test_inventario_acepta_seis_decimales_y_rechaza_siete(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'PRECISION');

        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1.123456',
            'costo_unitario' => '2.00',
        ])->assertCreated()
            ->assertJsonPath('operacion.movimientos.0.cantidad', '1.123456');

        $this->solicitudConToken($token)->postJson('/api/inventario/entradas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '0.000001',
            'costo_unitario' => '2.00',
        ])->assertCreated()
            ->assertJsonPath('operacion.movimientos.0.cantidad_posterior', '1.123457');

        $this->solicitudConToken($token)->postJson('/api/inventario/entradas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '0.0000001',
            'costo_unitario' => '2.00',
        ])->assertUnprocessable()->assertJsonValidationErrors(['cantidad']);

        $this->solicitudConToken($token)->getJson('/api/inventario/existencias?almacen_id='.$almacen->id)
            ->assertOk()->assertJsonPath('existencias.data.0.cantidad', '1.123457');
    }

    public function test_empresa_activa_aisla_existencias_kardex_y_destinos_de_traslado(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [$almacenA, $productoA] = $this->prepararArticulo($empresaA, 'A');
        [$almacenB, $productoB] = $this->prepararArticulo($empresaB, 'B');

        $this->solicitudConToken($tokenB)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacenB->id,
            'producto_id' => $productoB->id,
            'cantidad' => '2',
            'costo_unitario' => '7',
        ])->assertCreated();

        $this->solicitudConToken($tokenA)->getJson('/api/inventario/existencias')
            ->assertOk()
            ->assertJsonCount(0, 'existencias.data');
        $this->solicitudConToken($tokenA)->getJson('/api/inventario/kardex?almacen_id='.$almacenB->id.'&producto_id='.$productoB->id)
            ->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/inventario/existencias?empresa_id='.$empresaB->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($tokenA)->getJson('/api/inventario/kardex?almacen_id='.$almacenA->id.'&producto_id='.$productoA->id.'&empresa_id='.$empresaB->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($tokenA)->postJson('/api/inventario/transferencias', [
            'almacen_origen_id' => $almacenA->id,
            'almacen_destino_id' => $almacenB->id,
            'producto_id' => $productoA->id,
            'cantidad' => '1',
            'clave_idempotencia' => '936354d0-e7ce-43fc-bbb0-4984b8f752a2',
        ])->assertUnprocessable()->assertJsonValidationErrors(['almacen_destino_id']);
        $this->solicitudConToken($tokenA)->postJson('/api/inventario/entradas', [
            'almacen_id' => $almacenA->id,
            'producto_id' => $productoB->id,
            'cantidad' => '1',
            'costo_unitario' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors(['producto_id']);
        $this->solicitudConToken($tokenA)->postJson('/api/inventario/entradas', [
            'empresa_id' => $empresaB->id,
            'almacen_id' => $almacenA->id,
            'producto_id' => $productoA->id,
            'cantidad' => '1',
            'costo_unitario' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresaB->id,
            'almacen_id' => $almacenB->id,
            'producto_id' => $productoB->id,
            'cantidad' => '2.0000',
        ]);
    }

    public function test_conteo_no_cambia_stock_hasta_que_otro_miembro_lo_aprueba(): void
    {
        [, $empresa, $tokenAdmin] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'CONTEO');
        $supervisor = $this->agregarMiembroConRol($empresa, 'supervisor');
        $tokenSupervisor = $this->crearToken($supervisor, $empresa, 'supervisor');

        $this->solicitudConToken($tokenAdmin)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10',
            'costo_unitario' => '4',
        ])->assertCreated();

        $this->solicitudConToken($tokenSupervisor)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '12',
            'observacion' => 'Conteo físico',
        ])->assertCreated()->assertJsonPath('ajuste.estado', 'pendiente');

        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10.0000',
        ]);

        $ajuste = $empresa->ajustesInventario()->firstOrFail();
        $this->solicitudConToken($tokenSupervisor)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/aprobar')->assertForbidden();
        $this->solicitudConToken($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/aprobar')
            ->assertOk()
            ->assertJsonPath('ajuste.estado', 'aprobado');

        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '12.0000',
            'costo_promedio' => '4.0000000000',
        ]);
        $this->assertDatabaseHas('movimientos_inventario', [
            'empresa_id' => $empresa->id,
            'tipo' => 'ajuste_entrada',
            'cantidad' => '2.0000',
        ]);

        $this->solicitudConToken($tokenSupervisor)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '0',
        ])->assertCreated();
        $ajusteSalida = $empresa->ajustesInventario()->where('estado', 'pendiente')->firstOrFail();
        $this->solicitudConToken($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajusteSalida->id.'/aprobar')
            ->assertOk()
            ->assertJsonPath('ajuste.estado', 'aprobado');

        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '0.0000',
            'costo_promedio' => '0.0000000000',
        ]);
        $this->assertDatabaseHas('movimientos_inventario', [
            'empresa_id' => $empresa->id,
            'tipo' => 'ajuste_salida',
            'cantidad' => '12.0000',
        ]);
    }

    public function test_conteo_obsoleto_no_aplica_ajuste_y_puede_rechazarse(): void
    {
        [$usuarioAdmin, $empresa, $tokenAdmin] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'OBSOLETO');
        $supervisor = $this->agregarMiembroConRol($empresa, 'supervisor');
        $tokenSupervisor = $this->crearToken($supervisor, $empresa, 'supervisor');

        $this->solicitudConToken($tokenAdmin)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '5',
            'costo_unitario' => '3',
        ])->assertCreated();
        $this->solicitudConToken($tokenSupervisor)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '7',
        ])->assertCreated();

        $ajuste = $empresa->ajustesInventario()->firstOrFail();
        $this->solicitudConToken($tokenAdmin)->postJson('/api/inventario/entradas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'costo_unitario' => '3',
        ])->assertCreated();

        $this->solicitudConToken($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/aprobar')->assertStatus(409);
        $this->assertDatabaseHas('ajustes_inventario', ['id' => $ajuste->id, 'estado' => 'pendiente']);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '6.0000',
        ]);

        $this->solicitudConToken($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/rechazar', [
            'motivo_rechazo' => 'El saldo cambió; se requiere un nuevo conteo.',
        ])->assertOk()->assertJsonPath('ajuste.estado', 'rechazado');
        $this->assertDatabaseHas('ajustes_inventario', [
            'id' => $ajuste->id,
            'estado' => 'rechazado',
            'aprobado_por' => null,
            'rechazado_por' => $usuarioAdmin->id,
        ]);
    }

    public function test_el_aprobador_define_el_costo_de_un_conteo_que_agrega_existencias_sin_costo(): void
    {
        [, $empresa, $tokenAdmin] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'COSTO-AJUSTE');
        $supervisor = $this->agregarMiembroConRol($empresa, 'supervisor');
        $tokenSupervisor = $this->crearToken($supervisor, $empresa, 'supervisor');

        $this->solicitudConToken($tokenSupervisor)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '2',
            'costo_unitario' => '0.01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['costo_unitario']);

        $this->solicitudConToken($tokenSupervisor)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '2',
        ])->assertCreated();

        $ajuste = $empresa->ajustesInventario()->firstOrFail();
        $this->solicitudConToken($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/aprobar')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['costo_unitario']);
        $this->assertDatabaseHas('ajustes_inventario', ['id' => $ajuste->id, 'estado' => 'pendiente']);
        $this->assertDatabaseCount('movimientos_inventario', 0);

        $this->solicitudConToken($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/aprobar', [
            'costo_unitario' => '1.2500000000',
        ])->assertOk()->assertJsonPath('ajuste.estado', 'aprobado');

        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '2.0000',
            'costo_promedio' => '1.2500000000',
        ]);
    }

    public function test_no_permite_servicios_sin_control_de_stock_ni_operar_sin_permiso(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        $almacen = $this->crearAlmacen($empresa, 'SERVICIOS');
        $unidad = $this->crearUnidad($empresa);
        $servicio = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'SERVICIO-01',
            'nombre' => 'Servicio de soporte',
            'tipo' => 'servicio',
            'precio_venta' => '20.00',
            'controla_existencias' => false,
        ]);
        $supervisor = $this->agregarMiembroConRol($empresa, 'supervisor');
        $tokenSupervisor = $this->crearToken($supervisor, $empresa, 'supervisor');

        $this->solicitudConToken($token)->postJson('/api/inventario/entradas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $servicio->id,
            'cantidad' => '1',
            'costo_unitario' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors(['producto_id']);

        $producto = $this->crearProducto($empresa, $unidad, 'SOLO-LECTURA');
        $this->solicitudConToken($tokenSupervisor)->postJson('/api/inventario/entradas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'costo_unitario' => '1',
        ])->assertForbidden();

        $lector = User::factory()->create();
        $empresa->usuarios()->attach($lector->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenLector = $this->crearToken($lector, $empresa, 'sin-inventario');
        $this->solicitudConToken($tokenLector)->getJson('/api/inventario/existencias')->assertForbidden();
        $this->solicitudConToken($tokenLector)->getJson('/api/inventario/kardex?almacen_id='.$almacen->id.'&producto_id='.$producto->id)->assertForbidden();

        $this->assertDatabaseCount('operaciones_inventario', 0);
        $this->assertDatabaseCount('movimientos_inventario', 0);
    }

    public function test_no_se_puede_archivar_producto_ni_desactivar_almacen_con_stock(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'PROTECCION');
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '2',
            'costo_unitario' => '5',
        ])->assertCreated();

        $this->solicitudConToken($token)->patchJson('/api/productos/'.$producto->id, [
            'activo' => false,
        ])->assertStatus(409);
        $this->solicitudConToken($token)->deleteJson('/api/productos/'.$producto->id)->assertStatus(409);
        $this->solicitudConToken($token)->patchJson('/api/almacenes/'.$almacen->id, [
            'activo' => false,
        ])->assertStatus(409);
        $this->solicitudConToken($token)->deleteJson('/api/almacenes/'.$almacen->id)->assertStatus(409);

        $this->assertDatabaseHas('productos', ['id' => $producto->id, 'deleted_at' => null, 'activo' => true]);
        $this->assertDatabaseHas('almacenes', ['id' => $almacen->id, 'deleted_at' => null, 'activo' => true]);
    }

    public function test_historial_no_se_puede_actualizar_ni_eliminar_por_eloquent(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'INMUTABLE');
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
            'costo_unitario' => '1',
        ])->assertCreated();
        $movimiento = MovimientoInventario::query()->firstOrFail();

        try {
            $movimiento->forceFill(['observacion' => 'cambio'])->save();
            $this->fail('El historial no debió permitir actualización.');
        } catch (LogicException $exception) {
            $this->assertSame('Los movimientos de inventario son inmutables.', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        $movimiento->delete();
    }

    public function test_sin_autenticacion_o_sin_empresa_activa_no_se_consulta_inventario(): void
    {
        [$usuario] = $this->prepararAdministrador();
        $tokenSinEmpresa = $usuario->createToken('sin-empresa')->plainTextToken;

        $this->solicitudConToken($tokenSinEmpresa)->getJson('/api/inventario/existencias')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');
        $this->solicitudConToken($tokenSinEmpresa)->getJson('/api/inventario/kardex?almacen_id=1&producto_id=1')
            ->assertStatus(409)
            ->assertJsonPath('code', 'empresa_activa_requerida');

        Auth::forgetGuards();
        $this->withToken('token-invalido')->getJson('/api/inventario/existencias')->assertUnauthorized();
        $this->withToken('token-invalido')->getJson('/api/inventario/kardex?almacen_id=1&producto_id=1')->assertUnauthorized();
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa Inventario '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin')];
    }

    private function prepararArticulo(Empresa $empresa, string $codigoAlmacen): array
    {
        $almacen = $this->crearAlmacen($empresa, $codigoAlmacen);
        $unidad = $this->crearUnidad($empresa);
        $producto = $this->crearProducto($empresa, $unidad, 'PROD-'.$codigoAlmacen);

        return [$almacen, $producto];
    }

    private function crearAlmacen(Empresa $empresa, string $codigo): Almacen
    {
        return $empresa->almacenes()->create([
            'codigo' => $codigo,
            'nombre' => 'Almacén '.$codigo,
            'activo' => true,
        ]);
    }

    private function crearUnidad(Empresa $empresa): UnidadMedida
    {
        return $empresa->unidadesMedida()->create([
            'codigo' => 'UND',
            'descripcion' => 'Unidad',
            'simbolo' => 'und',
            'activo' => true,
        ]);
    }

    private function crearProducto(Empresa $empresa, UnidadMedida $unidad, string $codigo): Producto
    {
        return $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => $codigo,
            'nombre' => 'Producto '.$codigo,
            'tipo' => 'producto',
            'precio_venta' => '1.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);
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
