<?php

namespace Tests\Feature;

use App\Models\AjusteInventarioLote;
use App\Models\AjusteInventarioSerie;
use App\Models\Empresa;
use App\Models\InventarioLote;
use App\Models\InventarioLoteSaldo;
use App\Models\InventarioSerie;
use App\Models\Producto;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ConteoTrazableInventarioTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    private int $documento = 94900000000;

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

    public function test_conteo_de_lotes_aplica_delta_por_lote_sin_cambiar_el_costo_promedio(): void
    {
        [$admin, $empresa, $tokenAdmin, $almacen, $producto] = $this->preparar(controlaLotes: true);
        $contador = $this->miembroAdministrador($empresa);
        $tokenContador = $this->crearToken($contador, $empresa, 'contador');
        $this->registrarSaldo($tokenAdmin, $almacen->id, $producto, '5', [
            ['codigo_lote' => 'CONTEO-A', 'cantidad' => '2'],
            ['codigo_lote' => 'CONTEO-B', 'cantidad' => '3'],
        ]);

        $this->solicitud($tokenContador)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '4',
            'lotes' => [
                ['codigo_lote' => 'CONTEO-A', 'cantidad' => '1'],
                ['codigo_lote' => 'CONTEO-B', 'cantidad' => '3'],
            ],
        ])->assertCreated()->assertJsonCount(2, 'ajuste.lotes_contados');

        $ajuste = $empresa->ajustesInventario()->firstOrFail();
        $snapshotLote = AjusteInventarioLote::query()->where('ajuste_id', $ajuste->id)->firstOrFail();
        try {
            $snapshotLote->forceFill(['cantidad_contada' => '99'])->save();
            $this->fail('El snapshot de lotes debe ser inmutable.');
        } catch (LogicException $exception) {
            $this->assertSame('El snapshot de lotes del conteo es inmutable.', $exception->getMessage());
        }
        try {
            $snapshotLote->delete();
            $this->fail('El snapshot de lotes no debe eliminarse por Eloquent.');
        } catch (LogicException $exception) {
            $this->assertSame('El snapshot de lotes del conteo es inmutable.', $exception->getMessage());
        }
        $this->assertSame('5.000000', (string) $empresa->existenciasAlmacen()->where('almacen_id', $almacen->id)->where('producto_id', $producto->id)->value('cantidad'));
        $this->solicitud($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/aprobar')->assertOk();
        $ajuste->refresh();

        $this->assertSame('1.000000', (string) InventarioLoteSaldo::query()->where('empresa_id', $empresa->id)->where('almacen_id', $almacen->id)->where('producto_id', $producto->id)->whereHas('lote', fn ($q) => $q->where('codigo_lote', 'CONTEO-A'))->value('cantidad'));
        $this->assertSame('3.000000', (string) InventarioLoteSaldo::query()->where('empresa_id', $empresa->id)->where('almacen_id', $almacen->id)->where('producto_id', $producto->id)->whereHas('lote', fn ($q) => $q->where('codigo_lote', 'CONTEO-B'))->value('cantidad'));
        $existencia = $empresa->existenciasAlmacen()->where('almacen_id', $almacen->id)->where('producto_id', $producto->id)->firstOrFail();
        $this->assertSame('4.000000', (string) $existencia->cantidad);
        $this->assertSame('2.5000000000', (string) $existencia->costo_promedio);
        $this->assertDatabaseHas('movimiento_inventario_lotes', [
            'empresa_id' => $empresa->id,
            'sentido' => 'salida',
            'cantidad' => '1.000000',
        ]);
        $this->assertNotNull($ajuste->operacion_id);
        $this->assertDatabaseHas('movimientos_inventario', [
            'empresa_id' => $empresa->id,
            'operacion_id' => $ajuste->operacion_id,
            'tipo' => 'ajuste_salida',
        ]);
        $this->assertNotNull($admin->id);
        $this->solicitud($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/aprobar')->assertStatus(409);
        $this->assertSame(2, DB::table('movimientos_inventario')->where('empresa_id', $empresa->id)->count());
    }

    public function test_distribucion_de_lotes_obsoleta_se_rechaza_aunque_el_total_no_cambie(): void
    {
        [, $empresa, $tokenAdmin, $almacen, $producto] = $this->preparar(controlaLotes: true);
        $contador = $this->miembroAdministrador($empresa);
        $tokenContador = $this->crearToken($contador, $empresa, 'contador');
        $this->registrarSaldo($tokenAdmin, $almacen->id, $producto, '5', [
            ['codigo_lote' => 'CAMBIO-A', 'cantidad' => '2'],
            ['codigo_lote' => 'CAMBIO-B', 'cantidad' => '3'],
        ]);
        $this->solicitud($tokenContador)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '5',
            'lotes' => [
                ['codigo_lote' => 'CAMBIO-A', 'cantidad' => '1'],
                ['codigo_lote' => 'CAMBIO-B', 'cantidad' => '4'],
            ],
        ])->assertCreated();
        $ajuste = $empresa->ajustesInventario()->firstOrFail();

        $loteA = $empresa->lotesInventario()->where('codigo_lote', 'CAMBIO-A')->firstOrFail();
        $loteB = $empresa->lotesInventario()->where('codigo_lote', 'CAMBIO-B')->firstOrFail();
        InventarioLoteSaldo::query()->where('lote_id', $loteA->id)->update(['cantidad' => '1']);
        InventarioLoteSaldo::query()->where('lote_id', $loteB->id)->update(['cantidad' => '4']);

        $this->solicitud($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/aprobar')->assertStatus(409);
        $this->assertDatabaseHas('ajustes_inventario', ['id' => $ajuste->id, 'estado' => 'pendiente']);
        $this->assertSame(1, DB::table('movimientos_inventario')->where('empresa_id', $empresa->id)->count());
        $this->assertSame('5.000000', (string) $empresa->existenciasAlmacen()->where('almacen_id', $almacen->id)->where('producto_id', $producto->id)->value('cantidad'));
    }

    public function test_conteo_de_series_con_neto_cero_reemplaza_identidad_con_movimientos_trazables(): void
    {
        [, $empresa, $tokenAdmin, $almacen, $producto] = $this->preparar(controlaSeries: true);
        $contador = $this->miembroAdministrador($empresa);
        $tokenContador = $this->crearToken($contador, $empresa, 'contador');
        $this->registrarSaldo($tokenAdmin, $almacen->id, $producto, '2', series: ['SERIE-A', 'SERIE-B']);
        $this->solicitud($tokenContador)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '2',
            'series' => [['numero_serie' => 'SERIE-B'], ['numero_serie' => 'SERIE-C']],
        ])->assertCreated()->assertJsonCount(3, 'ajuste.series_contadas');
        $ajuste = $empresa->ajustesInventario()->firstOrFail();
        $snapshotSerie = AjusteInventarioSerie::query()->where('ajuste_id', $ajuste->id)->firstOrFail();
        try {
            $snapshotSerie->forceFill(['contada' => ! $snapshotSerie->contada])->save();
            $this->fail('El snapshot de series debe ser inmutable.');
        } catch (LogicException $exception) {
            $this->assertSame('El snapshot de series del conteo es inmutable.', $exception->getMessage());
        }
        $this->assertDatabaseMissing('inventario_series', ['empresa_id' => $empresa->id, 'numero_serie' => 'SERIE-C']);

        $this->solicitud($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/aprobar')->assertOk();

        $this->assertDatabaseHas('inventario_series', ['empresa_id' => $empresa->id, 'numero_serie' => 'SERIE-A', 'estado' => InventarioSerie::ESTADO_FALTANTE, 'almacen_id' => null]);
        $this->assertDatabaseHas('inventario_series', ['empresa_id' => $empresa->id, 'numero_serie' => 'SERIE-C', 'estado' => InventarioSerie::ESTADO_DISPONIBLE, 'almacen_id' => $almacen->id]);
        $this->assertSame('2.000000', (string) $empresa->existenciasAlmacen()->where('almacen_id', $almacen->id)->where('producto_id', $producto->id)->value('cantidad'));
        $this->assertDatabaseHas('movimiento_inventario_series', ['empresa_id' => $empresa->id, 'sentido' => 'salida']);
        $this->assertDatabaseHas('movimiento_inventario_series', ['empresa_id' => $empresa->id, 'sentido' => 'entrada']);
        $this->assertSame(3, DB::table('movimientos_inventario')->where('empresa_id', $empresa->id)->count());
    }

    public function test_conteo_combinado_reconcilia_series_distintas_dentro_del_mismo_lote(): void
    {
        [, $empresa, $tokenAdmin, $almacen, $producto] = $this->preparar(controlaLotes: true, controlaSeries: true);
        $contador = $this->miembroAdministrador($empresa);
        $tokenContador = $this->crearToken($contador, $empresa, 'contador');
        $this->registrarSaldo($tokenAdmin, $almacen->id, $producto, '2', [[
            'codigo_lote' => 'LOTE-SERIE',
            'cantidad' => '2',
            'series' => ['SERIE-LOTE-1', 'SERIE-LOTE-2'],
        ]]);
        $this->solicitud($tokenContador)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '2',
            'lotes' => [['codigo_lote' => 'LOTE-SERIE', 'cantidad' => '2']],
            'series' => [
                ['numero_serie' => 'SERIE-LOTE-2', 'codigo_lote' => 'LOTE-SERIE'],
                ['numero_serie' => 'SERIE-LOTE-3', 'codigo_lote' => 'LOTE-SERIE'],
            ],
        ])->assertCreated();
        $ajuste = $empresa->ajustesInventario()->firstOrFail();
        $this->assertDatabaseMissing('inventario_series', ['empresa_id' => $empresa->id, 'numero_serie' => 'SERIE-LOTE-3']);

        $this->solicitud($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/aprobar')->assertOk();

        $this->assertDatabaseHas('inventario_series', ['empresa_id' => $empresa->id, 'numero_serie' => 'SERIE-LOTE-1', 'estado' => InventarioSerie::ESTADO_FALTANTE]);
        $this->assertDatabaseHas('inventario_series', ['empresa_id' => $empresa->id, 'numero_serie' => 'SERIE-LOTE-3', 'estado' => InventarioSerie::ESTADO_DISPONIBLE, 'lote_id' => $empresa->lotesInventario()->where('codigo_lote', 'LOTE-SERIE')->value('id')]);
        $this->assertSame('2.000000', (string) InventarioLoteSaldo::query()->where('empresa_id', $empresa->id)->where('almacen_id', $almacen->id)->whereHas('lote', fn ($q) => $q->where('codigo_lote', 'LOTE-SERIE'))->value('cantidad'));
    }

    public function test_lote_vencido_detectado_en_conteo_ingresa_en_cuarentena_y_no_se_habilita(): void
    {
        [, $empresa, $tokenAdmin, $almacen, $producto] = $this->preparar(controlaLotes: true, controlaVencimientos: true);
        $contador = $this->miembroAdministrador($empresa);
        $tokenContador = $this->crearToken($contador, $empresa, 'contador');
        $this->solicitud($tokenContador)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '1',
            'lotes' => [[
                'codigo_lote' => 'VENCIDO-CONTADO',
                'cantidad' => '1',
                'fecha_ingreso' => '2020-01-01',
                'fecha_vencimiento' => '2020-02-01',
            ]],
        ])->assertCreated();
        $ajuste = $empresa->ajustesInventario()->firstOrFail();
        $this->assertDatabaseMissing('inventario_lotes', ['empresa_id' => $empresa->id, 'codigo_lote' => 'VENCIDO-CONTADO']);

        $this->solicitud($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/aprobar', ['costo_unitario' => '3'])->assertOk();
        $lote = $empresa->lotesInventario()->where('codigo_lote', 'VENCIDO-CONTADO')->firstOrFail();
        $this->assertSame(InventarioLote::ESTADO_CUARENTENA, $lote->estado);
        $this->solicitud($tokenAdmin)->postJson('/api/inventario/salidas', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1',
        ])->assertStatus(409);
    }

    public function test_conteo_cero_sin_lotes_fisicos_se_puede_aprobar(): void
    {
        [, $empresa, , $almacen, $producto] = $this->preparar(controlaLotes: true);
        $contador = $this->miembroAdministrador($empresa);
        $tokenContador = $this->crearToken($contador, $empresa, 'contador');
        $tokenAdmin = $this->tokenEmpresa($empresa->usuarios()->firstOrFail(), $empresa, 'admin-conteo');
        $this->solicitud($tokenContador)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '0',
            'lotes' => [],
        ])->assertCreated();
        $ajuste = $empresa->ajustesInventario()->firstOrFail();
        $this->solicitud($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/aprobar')->assertOk();
        $this->solicitud($tokenContador)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '0',
            'lotes' => [],
        ])->assertCreated();
        $segundoAjuste = $empresa->ajustesInventario()->where('id', '!=', $ajuste->id)->firstOrFail();
        $this->solicitud($tokenAdmin)->postJson('/api/inventario/ajustes/'.$segundoAjuste->id.'/aprobar')->assertOk();
        $this->assertDatabaseHas('ajustes_inventario', ['id' => $ajuste->id, 'estado' => 'aprobado']);
        $this->assertDatabaseCount('ajustes_inventario', 2);
    }

    public function test_fallo_al_capturar_series_revierte_el_ajuste_y_el_snapshot_parcial(): void
    {
        [, $empresa, , $almacen, $producto] = $this->preparar(controlaLotes: true, controlaSeries: true);
        $token = $this->tokenEmpresa($empresa->usuarios()->firstOrFail(), $empresa, 'admin-captura');
        $this->solicitud($token)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '1',
            'lotes' => [[
                'codigo_lote' => 'ROLLBACK-CONTEO', 'cantidad' => '1',
                'fecha_ingreso' => '2026-12-17',
            ]],
            'series' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors(['series']);

        $this->assertDatabaseCount('ajustes_inventario', 0);
        $this->assertDatabaseCount('ajustes_inventario_lotes', 0);
        $this->assertDatabaseCount('ajustes_inventario_series', 0);
        $this->assertDatabaseCount('inventario_lotes', 0);
        $this->assertDatabaseCount('inventario_series', 0);
    }

    public function test_no_aprueba_un_conteo_que_deje_disponible_negativo_por_reservas(): void
    {
        [$admin, $empresa, $tokenAdmin, $almacen, $producto] = $this->preparar();
        $cliente = $empresa->terceros()->create([
            'tipo_documento' => 'RUC', 'numero_documento' => '20555'.$this->documento++,
            'razon_social' => 'Cliente de prueba', 'es_cliente' => true, 'activo' => true,
        ]);
        $this->registrarSaldo($tokenAdmin, $almacen->id, $producto, '5');
        $pedido = $this->solicitud($tokenAdmin)->postJson('/api/ventas', [
            'tercero_id' => $cliente->id,
            'fecha' => now()->toDateString(),
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '4']],
        ])->assertCreated();
        $pedidoId = $pedido->json('pedido.id');
        $detalleId = $pedido->json('pedido.detalles.0.id');
        $this->solicitud($tokenAdmin)->postJson('/api/ventas/'.$pedidoId.'/aprobar')->assertOk();
        $this->solicitud($tokenAdmin)->postJson('/api/ventas/'.$pedidoId.'/detalles/'.$detalleId.'/reservas', [
            'almacen_id' => $almacen->id,
            'cantidad' => '4',
            'clave_idempotencia' => 'conteo-reserva-01',
        ])->assertCreated();

        $producto->forceFill(['controla_lotes' => true])->save();
        $lote = $empresa->lotesInventario()->create([
            'producto_id' => $producto->id,
            'codigo_lote' => 'RESERVADO',
            'fecha_ingreso' => now()->toDateString(),
            'estado' => InventarioLote::ESTADO_DISPONIBLE,
        ]);
        InventarioLoteSaldo::query()->forceCreate([
            'empresa_id' => $empresa->id, 'almacen_id' => $almacen->id, 'producto_id' => $producto->id,
            'lote_id' => $lote->id, 'cantidad' => '5',
        ]);
        $contador = $this->miembroAdministrador($empresa);
        $tokenContador = $this->crearToken($contador, $empresa, 'contador');
        $this->solicitud($tokenContador)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_contada' => '3',
            'lotes' => [['codigo_lote' => 'RESERVADO', 'cantidad' => '3']],
        ])->assertCreated();
        $ajuste = $empresa->ajustesInventario()->firstOrFail();

        $this->solicitud($tokenAdmin)->postJson('/api/inventario/ajustes/'.$ajuste->id.'/aprobar')->assertStatus(409);
        $this->assertDatabaseHas('ajustes_inventario', ['id' => $ajuste->id, 'estado' => 'pendiente']);
        $this->assertSame('5.000000', (string) $empresa->existenciasAlmacen()->where('almacen_id', $almacen->id)->where('producto_id', $producto->id)->value('cantidad'));
    }

    public function test_contexto_empresa_y_relaciones_del_conteo_no_aceptan_ids_de_otro_tenant(): void
    {
        [, $empresaA, $tokenA, $almacenA, $productoA] = $this->preparar(controlaLotes: true);
        [, $empresaB, , , $productoB] = $this->preparar(controlaLotes: true);

        $this->solicitud($tokenA)->postJson('/api/inventario/ajustes', [
            'empresa_id' => $empresaB->id,
            'almacen_id' => $almacenA->id,
            'producto_id' => $productoA->id,
            'cantidad_contada' => '1',
            'lotes' => [['codigo_lote' => 'TENANT-LOTE', 'cantidad' => '1', 'fecha_ingreso' => now()->toDateString()]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitud($tokenA)->postJson('/api/inventario/ajustes', [
            'almacen_id' => $almacenA->id,
            'producto_id' => $productoB->id,
            'cantidad_contada' => '1',
            'lotes' => [['codigo_lote' => 'TENANT-LOTE', 'cantidad' => '1', 'fecha_ingreso' => now()->toDateString()]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['producto_id']);
        $this->assertDatabaseCount('ajustes_inventario', 0);
        $this->assertSame(0, $empresaA->lotesInventario()->count());
    }

    private function preparar(bool $controlaLotes = false, bool $controlaSeries = false, bool $controlaVencimientos = false): array
    {
        $admin = User::factory()->create();
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa Conteo '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($admin->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $admin);
        $almacen = $empresa->almacenes()->create(['codigo' => 'CONTEO-'.$empresa->id, 'nombre' => 'Almacén de conteo', 'activo' => true]);
        $unidad = $empresa->unidadesMedida()->create(['codigo' => 'UND', 'descripcion' => 'Unidad', 'simbolo' => 'und', 'activo' => true]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id, 'codigo' => 'CONTEO-P-'.$empresa->id, 'nombre' => 'Producto contable',
            'tipo' => 'producto', 'precio_venta' => '1.00', 'controla_existencias' => true, 'activo' => true,
        ]);
        $producto->forceFill([
            'controla_lotes' => $controlaLotes,
            'controla_series' => $controlaSeries,
            'controla_vencimientos' => $controlaVencimientos,
        ])->save();

        return [$admin, $empresa, $this->tokenEmpresa($admin, $empresa, 'admin'), $almacen, $producto];
    }

    private function miembroAdministrador(Empresa $empresa): User
    {
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $rol = Role::query()->where('empresa_id', $empresa->id)->where('codigo_sistema', 'administrador')->firstOrFail();
        $this->registrar->setPermissionsTeamId($empresa->id);
        try {
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }

        return $usuario;
    }

    private function registrarSaldo(string $token, int $almacenId, Producto $producto, string $cantidad, array $lotes = [], array $series = []): void
    {
        $datos = [
            'almacen_id' => $almacenId,
            'producto_id' => $producto->id,
            'cantidad' => $cantidad,
            'costo_unitario' => '2.5',
        ];
        if ($lotes !== []) {
            $datos['lotes'] = $lotes;
        }
        if ($series !== []) {
            $datos['series'] = $series;
        }
        $this->solicitud($token)->postJson('/api/inventario/saldos-iniciales', $datos)->assertCreated();
    }

    private function tokenEmpresa(User $usuario, Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken($nombre);
        $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return $token->plainTextToken;
    }

    private function crearToken(User $usuario, Empresa $empresa, string $nombre): string
    {
        return $this->tokenEmpresa($usuario, $empresa, $nombre);
    }

    private function solicitud(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
