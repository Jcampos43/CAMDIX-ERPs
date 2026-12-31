<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\InventarioLote;
use App\Models\InventarioLoteSaldo;
use App\Models\InventarioSerie;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use App\Services\TrazabilidadInventarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InventarioTrazabilidadApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 95100000000;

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

    public function test_transicion_historica_concilia_todos_los_almacenes_sin_alterar_stock_ni_kardex_y_es_idempotente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$almacenA, $almacenB, $producto] = $this->prepararArticulo($empresa);
        $this->registrarSaldo($token, $almacenA->id, $producto->id, '3');
        $this->registrarSaldo($token, $almacenB->id, $producto->id, '2');
        $solicitud = [
            'producto_id' => $producto->id,
            'controla_lotes' => true,
            'controla_vencimientos' => true,
            'controla_series' => false,
            'clave_idempotencia' => 'bf802f26-d47c-42e3-aacd-3ff3b57effe5',
            'motivo' => 'Conteo físico documentado en ambos almacenes',
            'detalles' => [
                ['almacen_id' => $almacenA->id, 'cantidad_contada' => '3', 'lotes' => [[
                    'codigo_lote' => 'HIST-A-001', 'cantidad' => '3', 'fecha_ingreso' => '2026-01-15', 'fecha_vencimiento' => '2027-01-15',
                ]]],
                ['almacen_id' => $almacenB->id, 'cantidad_contada' => '2', 'lotes' => [[
                    'codigo_lote' => 'HIST-B-001', 'cantidad' => '2', 'fecha_ingreso' => '2026-02-10', 'fecha_vencimiento' => '2027-02-10',
                ]]],
            ],
        ];

        $respuesta = $this->solicitudConToken($token)->postJson('/api/inventario/trazabilidad/transiciones', $solicitud)
            ->assertCreated()->assertJsonPath('transicion.cantidad_total', '5.000000');
        $id = $respuesta->json('transicion.transicion_id');
        $this->assertDatabaseCount('transiciones_trazabilidad_inventario', 1);
        $this->assertDatabaseCount('movimientos_inventario', 2);
        $this->assertDatabaseCount('inventario_lotes_saldos', 2);
        $this->assertSame('3.000000', (string) $empresa->existenciasAlmacen()->where('almacen_id', $almacenA->id)->where('producto_id', $producto->id)->value('cantidad'));
        $this->assertSame('2.000000', (string) $empresa->existenciasAlmacen()->where('almacen_id', $almacenB->id)->where('producto_id', $producto->id)->value('cantidad'));
        $this->assertDatabaseHas('productos', ['id' => $producto->id, 'controla_lotes' => true, 'controla_vencimientos' => true]);

        $this->solicitudConToken($token)->postJson('/api/inventario/trazabilidad/transiciones', $solicitud)
            ->assertOk()->assertJsonPath('transicion.transicion_id', $id)->assertJsonPath('transicion.repetida', true);
        $this->assertDatabaseCount('transiciones_trazabilidad_inventario', 1);
        $this->assertDatabaseCount('inventario_lotes_saldos', 2);
    }

    public function test_transicion_rechaza_series_duplicadas_y_lotes_duplicados_sin_escribir(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$almacen, , $producto] = $this->prepararArticulo($empresa);
        $this->registrarSaldo($token, $almacen->id, $producto->id, '2');
        $solicitud = [
            'producto_id' => $producto->id,
            'controla_lotes' => true,
            'controla_vencimientos' => false,
            'controla_series' => true,
            'clave_idempotencia' => 'dd4c2781-86b2-47d4-bbc1-658af6e5d4c1',
            'motivo' => 'Conteo serial duplicado',
            'detalles' => [[
                'almacen_id' => $almacen->id,
                'cantidad_contada' => '2',
                'lotes' => [[
                    'codigo_lote' => 'DUP-1', 'cantidad' => '1', 'fecha_ingreso' => '2026-01-01', 'series' => ['SERIE-DUP', 'SERIE-DUP'],
                ], [
                    'codigo_lote' => 'DUP-2', 'cantidad' => '1', 'fecha_ingreso' => '2026-01-01', 'series' => ['SERIE-OK'],
                ]],
            ]],
        ];
        $this->solicitudConToken($token)->postJson('/api/inventario/trazabilidad/transiciones', $solicitud)->assertUnprocessable();
        $this->assertDatabaseCount('transiciones_trazabilidad_inventario', 0);
        $this->assertDatabaseCount('inventario_series', 0);
        $this->assertDatabaseCount('inventario_lotes_saldos', 0);

        $solicitud['clave_idempotencia'] = 'e2e97e6f-d118-4caf-a195-970c2381e592';
        $solicitud['detalles'][0]['lotes'][1]['codigo_lote'] = 'DUP-1';
        $solicitud['detalles'][0]['lotes'][1]['series'] = ['SERIE-OK'];
        $this->solicitudConToken($token)->postJson('/api/inventario/trazabilidad/transiciones', $solicitud)->assertUnprocessable();
        $this->assertDatabaseCount('transiciones_trazabilidad_inventario', 0);
        $this->assertDatabaseCount('inventario_lotes', 0);
    }

    public function test_transicion_historica_no_permite_combinar_lotes_y_series(): void
    {
        [$almacen, , $producto, $token] = $this->prepararArticulo();
        $this->registrarSaldo($token, $almacen->id, $producto->id, '2');

        $this->solicitudConToken($token)->postJson('/api/inventario/trazabilidad/transiciones', [
            'producto_id' => $producto->id,
            'controla_lotes' => true,
            'controla_vencimientos' => false,
            'controla_series' => true,
            'clave_idempotencia' => '9c8e5a81-02ca-4212-98b0-711f4d28a8e7',
            'motivo' => 'Prueba de exclusividad de trazabilidad',
            'detalles' => [[
                'almacen_id' => $almacen->id,
                'cantidad_contada' => '2',
                'lotes' => [[
                    'codigo_lote' => 'TRAZA-EXCLUYENTE',
                    'cantidad' => '2',
                    'fecha_ingreso' => '2026-01-01',
                ]],
            ]],
        ])->assertUnprocessable();

        $this->assertDatabaseCount('transiciones_trazabilidad_inventario', 0);
        $this->assertDatabaseCount('inventario_lotes', 0);
        $this->assertDatabaseCount('inventario_series', 0);
        $this->assertDatabaseHas('productos', [
            'id' => $producto->id,
            'controla_lotes' => false,
            'controla_series' => false,
        ]);
    }

    public function test_catalogos_y_acciones_de_trazabilidad_quedan_aislados_por_empresa(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [$almacenA, , $productoA] = $this->prepararArticulo($empresaA);
        [$almacenB, , $productoB] = $this->prepararArticulo($empresaB);
        $productoA->forceFill(['controla_lotes' => true])->save();
        $productoB->forceFill(['controla_lotes' => true])->save();
        $this->registrarSaldo($tokenA, $almacenA->id, $productoA->id, '1', lote: ['codigo_lote' => 'TENANT-A', 'cantidad' => '1', 'fecha_vencimiento' => '2099-01-01']);
        $this->registrarSaldo($tokenB, $almacenB->id, $productoB->id, '1', lote: ['codigo_lote' => 'TENANT-B', 'cantidad' => '1', 'fecha_vencimiento' => '2099-01-01']);

        $this->solicitudConToken($tokenA)->getJson('/api/inventario/lotes')->assertOk()
            ->assertJsonCount(1, 'lotes.data')->assertJsonPath('lotes.data.0.codigo_lote', 'TENANT-A');
        $this->solicitudConToken($tokenA)->getJson('/api/inventario/lotes?empresa_id='.$empresaB->id)->assertUnprocessable();
        $this->solicitudConToken($tokenA)->getJson('/api/inventario/lotes?producto_id='.$productoB->id)->assertUnprocessable();
        $this->assertSame($empresaA->id, (int) $empresaA->lotesInventario()->firstOrFail()->empresa_id);
    }

    public function test_catalogo_de_series_admite_filtrar_el_lote_y_el_almacen(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$almacen, , $producto] = $this->prepararArticulo($empresa, serial: true);
        $producto->forceFill(['controla_lotes' => true])->save();
        $lote = $empresa->lotesInventario()->create([
            'producto_id' => $producto->id,
            'codigo_lote' => 'SERIES-FILTRO',
            'fecha_ingreso' => '2026-01-01',
            'estado' => InventarioLote::ESTADO_DISPONIBLE,
        ]);
        $empresa->seriesInventario()->create([
            'producto_id' => $producto->id,
            'lote_id' => $lote->id,
            'almacen_id' => $almacen->id,
            'numero_serie' => 'SERIE-FILTRO-1',
            'estado' => InventarioSerie::ESTADO_DISPONIBLE,
        ]);

        $this->solicitudConToken($token)
            ->getJson('/api/inventario/series?lote_id='.$lote->id.'&almacen_id='.$almacen->id.'&por_pagina=1')
            ->assertOk()
            ->assertJsonCount(1, 'series.data')
            ->assertJsonPath('series.data.0.numero_serie', 'SERIE-FILTRO-1');
    }

    public function test_alertas_usan_30_60_90_por_defecto_y_admiten_configuracion_empresarial(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador();
        $this->solicitudConToken($token)->getJson('/api/inventario/vencimientos')->assertOk()
            ->assertJsonPath('dias_anticipacion', [30, 60, 90]);
        $this->solicitudConToken($token)->putJson('/api/inventario/vencimientos/alertas', [
            'dias_anticipacion' => [15, 45, 120],
        ])->assertOk()->assertJsonPath('dias_anticipacion', [15, 45, 120]);
        $this->solicitudConToken($token)->getJson('/api/inventario/vencimientos')->assertOk()
            ->assertJsonPath('dias_anticipacion', [15, 45, 120]);
        $this->assertSame(3, $empresa->alertasVencimientoInventario()->where('activo', true)->count());
        $this->assertSame($usuario->id, $empresa->usuarios()->whereKey($usuario->id)->firstOrFail()->id);
    }

    public function test_baja_de_lote_es_idempotente_y_conserva_evento_vinculado_al_movimiento(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$almacen, , $producto] = $this->prepararArticulo($empresa);
        $producto->forceFill(['controla_lotes' => true])->save();
        $this->registrarSaldo($token, $almacen->id, $producto->id, '2', lote: [
            'codigo_lote' => 'BAJA-TRAZA', 'cantidad' => '2', 'fecha_vencimiento' => '2099-01-01',
        ]);
        $lote = $empresa->lotesInventario()->where('codigo_lote', 'BAJA-TRAZA')->firstOrFail();
        $solicitud = [
            'almacen_id' => $almacen->id,
            'cantidad' => '2',
            'motivo' => 'Daño registrado en inspección',
            'clave_idempotencia' => 'bb459511-9f98-44d1-8391-e809f1105531',
        ];

        $primera = $this->solicitudConToken($token)->postJson('/api/inventario/lotes/'.$lote->id.'/bajas', $solicitud)->assertCreated();
        $segunda = $this->solicitudConToken($token)->postJson('/api/inventario/lotes/'.$lote->id.'/bajas', $solicitud)->assertOk();
        $movimientoId = $primera->json('operacion.movimientos.0.id');
        $this->assertSame($movimientoId, $segunda->json('operacion.movimientos.0.id'));
        $this->assertSame(InventarioLote::ESTADO_BAJA, $lote->fresh()->estado);
        $this->assertDatabaseHas('inventario_lotes_eventos', [
            'lote_id' => $lote->id,
            'movimiento_id' => $movimientoId,
            'tipo' => 'baja_total',
        ]);
        $this->assertSame(2, $empresa->movimientosInventario()->count());
        $this->assertSame('0.000000', (string) $empresa->existenciasAlmacen()->where('almacen_id', $almacen->id)->where('producto_id', $producto->id)->value('cantidad'));
    }

    public function test_rechaza_saldos_de_series_inconsistentes_con_su_lote_aunque_coincida_el_total_general(): void
    {
        [, $empresa] = $this->prepararAdministrador();
        [$almacen, , $producto] = $this->prepararArticulo($empresa, serial: true);
        $producto->forceFill(['controla_lotes' => true])->save();

        $loteA = $empresa->lotesInventario()->create([
            'producto_id' => $producto->id,
            'codigo_lote' => 'SERIES-A',
            'fecha_ingreso' => '2026-01-01',
            'estado' => InventarioLote::ESTADO_DISPONIBLE,
        ]);
        $loteB = $empresa->lotesInventario()->create([
            'producto_id' => $producto->id,
            'codigo_lote' => 'SERIES-B',
            'fecha_ingreso' => '2026-01-01',
            'estado' => InventarioLote::ESTADO_DISPONIBLE,
        ]);

        foreach ([[$loteA, '1'], [$loteB, '1']] as [$lote, $cantidad]) {
            InventarioLoteSaldo::query()->forceCreate([
                'empresa_id' => $empresa->id,
                'almacen_id' => $almacen->id,
                'producto_id' => $producto->id,
                'lote_id' => $lote->id,
                'cantidad' => $cantidad,
            ]);
        }

        foreach (['SERIE-A-1', 'SERIE-A-2'] as $numero) {
            $empresa->seriesInventario()->create([
                'producto_id' => $producto->id,
                'lote_id' => $loteA->id,
                'almacen_id' => $almacen->id,
                'numero_serie' => $numero,
                'estado' => InventarioSerie::ESTADO_DISPONIBLE,
            ]);
        }

        try {
            app(TrazabilidadInventarioService::class)->validarSaldoFisico($empresa, $producto, $almacen, '2');
            $this->fail('La diferencia de series entre lotes debía invalidar la conciliación.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa trazabilidad '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $personal = $usuario->createToken('admin-trazabilidad');
        $personal->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return [$usuario, $empresa, $personal->plainTextToken];
    }

    private function prepararArticulo(?Empresa $empresa = null, bool $serial = false): array
    {
        if ($empresa === null) {
            $usuario = User::factory()->create();
            $empresa = Empresa::query()->create([
                'razon_social' => 'Empresa serial '.$this->documento,
                'numero_documento' => (string) $this->documento++,
                'activo' => true,
            ]);
            $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
            app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
            $personal = $usuario->createToken('admin-serial');
            $personal->accessToken->forceFill(['empresa_id' => $empresa->id])->save();
            $token = $personal->plainTextToken;
        } else {
            $token = null;
        }

        $almacenA = $empresa->almacenes()->create(['codigo' => 'TRZ-A-'.substr((string) $empresa->id, -5), 'nombre' => 'Almacén A', 'activo' => true]);
        $almacenB = $empresa->almacenes()->create(['codigo' => 'TRZ-B-'.substr((string) $empresa->id, -5), 'nombre' => 'Almacén B', 'activo' => true]);
        $unidad = $empresa->unidadesMedida()->create(['codigo' => 'UND', 'descripcion' => 'Unidad', 'simbolo' => 'und', 'activo' => true]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'TRZ-PROD-'.$empresa->id,
            'nombre' => 'Producto para transición',
            'tipo' => 'producto',
            'precio_venta' => '1.00',
            'controla_existencias' => true,
            'controla_series' => $serial,
            'activo' => true,
        ]);

        return [$almacenA, $almacenB, $producto, $token];
    }

    private function registrarSaldo(string $token, int $almacenId, int $productoId, string $cantidad, ?array $lote = null): void
    {
        $datos = [
            'almacen_id' => $almacenId,
            'producto_id' => $productoId,
            'cantidad' => $cantidad,
            'costo_unitario' => '1.25',
        ];
        if ($lote !== null) {
            $datos['lotes'] = [[
                'codigo_lote' => $lote['codigo_lote'],
                'cantidad' => $lote['cantidad'],
                'fecha_vencimiento' => $lote['fecha_vencimiento'],
            ]];
        }

        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', $datos)->assertCreated();
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
