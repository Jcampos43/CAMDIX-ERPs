<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\NotaVenta;
use App\Models\OperacionInventario;
use App\Models\PedidoVenta;
use App\Models\Producto;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class NotasVentaApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 94700000000;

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

    public function test_pedido_de_producto_emite_nota_interna_al_completar_el_despacho(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararProducto($empresa, 'PRODUCTO');
        $this->registrarStock($token, $almacen, $producto, '2');
        $pedido = $this->crearPedido($token, $cliente->id, [['producto_id' => $producto->id, 'cantidad' => '2']]);

        $this->solicitudConToken($token)->getJson('/api/ventas/'.$pedido->id.'/nota-venta')->assertNotFound();
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/aprobar')->assertOk();
        $detalle = $pedido->detalles()->firstOrFail();
        $respuesta = $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/despachos', [
            'numero' => 'DESP-PRODUCTO',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->id, 'cantidad' => '2']],
        ])->assertCreated()
            ->assertJsonPath('nota_venta.numero', 'NV-000001')
            ->assertJsonPath('nota_venta.pedido.estado', 'despachado')
            ->assertJsonPath('nota_venta.pedido.detalles.0.cantidad', '2.000000')
            ->assertJsonCount(1, 'nota_venta.pedido.cuotas');

        $notaId = $respuesta->json('nota_venta.id');
        $this->solicitudConToken($token)->getJson('/api/ventas/'.$pedido->id)->assertOk()
            ->assertJsonPath('pedido.nota_venta.id', $notaId)
            ->assertJsonPath('pedido.nota_venta.numero', 'NV-000001')
            ->assertJsonCount(0, 'pedido.documentos_financieros');
        $this->assertDatabaseCount('notas_venta', 1);
        $this->assertDatabaseHas('notas_venta', [
            'id' => $notaId,
            'empresa_id' => $empresa->id,
            'pedido_venta_id' => $pedido->id,
            'numero' => 'NV-000001',
            'usuario_emite_id' => $empresa->usuarios()->firstOrFail()->id,
        ]);
        DB::table('notas_venta')->where('id', $notaId)->update(['emitida_at' => '2026-12-08 02:30:00']);
        $this->solicitudConToken($token)->getJson('/api/notas-venta/'.$notaId)->assertOk()
            ->assertJsonPath('nota_venta.numero', 'NV-000001');
        $this->solicitudConToken($token)->getJson('/api/notas-venta?desde=2026-12-07&hasta=2026-12-07')->assertOk()
            ->assertJsonCount(1, 'notas_venta.data');
        $this->solicitudConToken($token)->getJson('/api/notas-venta?desde=2026-12-08&hasta=2026-12-08')->assertOk()
            ->assertJsonCount(0, 'notas_venta.data');
        $this->solicitudConToken($token)->postJson('/api/notas-venta')->assertMethodNotAllowed();
    }

    public function test_pedido_mixto_emite_una_nota_solo_despues_del_ultimo_servicio(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararProducto($empresa, 'MIXTO');
        [, $servicio] = $this->prepararProducto($empresa, 'SERVICIO');
        $servicio->forceFill(['tipo' => 'servicio', 'controla_existencias' => false])->save();
        $this->registrarStock($token, $almacen, $producto, '1');
        $pedido = $this->crearPedido($token, $cliente->id, [
            ['producto_id' => $producto->id, 'cantidad' => '1'],
            ['producto_id' => $servicio->id, 'cantidad' => '2'],
        ]);
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/aprobar')->assertOk();
        $detalles = $pedido->detalles()->get()->keyBy('tipo_producto');

        $respuestaDespacho = $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/despachos', [
            'numero' => 'DESP-MIXTO',
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalles['producto']->id, 'cantidad' => '1']],
        ])->assertCreated()->assertJsonPath('nota_venta', null);
        $this->assertDatabaseCount('notas_venta', 0);
        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedido->id, 'estado' => 'despacho_parcial']);

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/servicios', [
            'numero' => 'ENT-MIXTO-1',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalles['servicio']->id, 'cantidad' => '1']],
        ])->assertCreated()->assertJsonPath('nota_venta', null);
        $this->assertDatabaseCount('notas_venta', 0);

        $this->assertSame(2, OperacionInventario::query()->where('empresa_id', $empresa->id)->count());
        $respuestaFinal = $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/servicios', [
            'numero' => 'ENT-MIXTO-2',
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalles['servicio']->id, 'cantidad' => '1']],
        ])->assertCreated()
            ->assertJsonPath('nota_venta.numero', 'NV-000001')
            ->assertJsonPath('nota_venta.pedido.estado', 'despachado');

        $this->assertDatabaseCount('notas_venta', 1);
        $this->assertSame(2, OperacionInventario::query()->where('empresa_id', $empresa->id)->count());
        $this->assertDatabaseCount('entregas_servicio_venta', 2);
    }

    public function test_numeracion_de_notas_es_por_empresa_y_lectura_no_revela_notas_ajenas(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        $notaA = $this->completarPedidoDeProducto($empresaA, $tokenA, 'NOTA-A');
        $notaB = $this->completarPedidoDeProducto($empresaB, $tokenB, 'NOTA-B');

        $this->assertSame('NV-000001', $notaA->numero);
        $this->assertSame('NV-000001', $notaB->numero);
        $this->solicitudConToken($tokenA)->getJson('/api/notas-venta/'.$notaB->id)->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/ventas/'.$notaB->pedido_venta_id.'/nota-venta')->assertNotFound();
        $this->solicitudConToken($tokenA)->getJson('/api/notas-venta')
            ->assertOk()->assertJsonCount(1, 'notas_venta.data')
            ->assertJsonPath('notas_venta.data.0.id', $notaA->id);
        $this->assertDatabaseHas('notas_venta', ['id' => $notaB->id, 'empresa_id' => $empresaB->id]);
    }

    public function test_serie_nota_configurable_y_error_de_emision_revierte_el_ultimo_despacho(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        $this->solicitudConToken($token)->postJson('/api/ventas/series', [
            'tipo_documento' => 'nota_venta',
            'codigo_serie' => 'INT',
            'predeterminada' => true,
        ])->assertCreated()->assertJsonPath('serie.tipo_documento', 'nota_venta');

        [$cliente, $producto, $almacen] = $this->prepararProducto($empresa, 'SERIE');
        $this->registrarStock($token, $almacen, $producto, '1');
        $pedido = $this->crearPedido($token, $cliente->id, [['producto_id' => $producto->id, 'cantidad' => '1']]);
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/aprobar')->assertOk();
        $detalle = $pedido->detalles()->firstOrFail();

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/despachos', [
            'numero' => 'DESP-SERIE', 'almacen_id' => $almacen->id, 'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->id, 'cantidad' => '1']],
        ])->assertCreated()->assertJsonPath('nota_venta.numero', 'INT-000001');

        $this->assertDatabaseHas('series_documentos', [
            'empresa_id' => $empresa->id,
            'tipo_documento' => 'nota_venta',
            'codigo_serie' => 'INT',
            'ultimo_correlativo' => 1,
        ]);
    }

    public function test_falla_de_serie_revierte_despacho_estado_y_movimiento_de_inventario(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$cliente, $producto, $almacen] = $this->prepararProducto($empresa, 'ROLLBACK');
        $this->registrarStock($token, $almacen, $producto, '1');
        $pedido = $this->crearPedido($token, $cliente->id, [['producto_id' => $producto->id, 'cantidad' => '1']]);
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/aprobar')->assertOk();
        $detalle = $pedido->detalles()->firstOrFail();
        $empresa->seriesDocumentos()->create([
            'tipo_documento' => 'nota_venta',
            'codigo_serie' => 'INV',
            'ultimo_correlativo' => 0,
            'longitud_correlativo' => 6,
            'predeterminada' => true,
            'activo' => false,
        ]);

        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/despachos', [
            'numero' => 'DESP-ROLLBACK', 'almacen_id' => $almacen->id, 'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->id, 'cantidad' => '1']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['serie_documento_id']);

        $this->assertDatabaseCount('despachos_venta', 0);
        $this->assertDatabaseCount('notas_venta', 0);
        $this->assertDatabaseCount('operaciones_inventario', 1);
        $this->assertDatabaseHas('pedidos_venta', ['id' => $pedido->id, 'estado' => 'aprobado']);
        $this->assertDatabaseHas('existencias_almacen', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '1.000000',
        ]);
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa Nota '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin-notas')];
    }

    private function prepararProducto(Empresa $empresa, string $prefijo): array
    {
        $cliente = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => $prefijo.'-'.$this->documento++,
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
            'nombre' => 'Artículo '.$prefijo,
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

        return [$cliente, $producto, $almacen];
    }

    private function registrarStock(string $token, $almacen, Producto $producto, string $cantidad): void
    {
        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => $cantidad,
            'costo_unitario' => '5.00',
        ])->assertCreated();
    }

    private function crearPedido(string $token, int $clienteId, array $detalles): PedidoVenta
    {
        $respuesta = $this->solicitudConToken($token)->postJson('/api/ventas', [
            'tercero_id' => $clienteId,
            'fecha' => '2026-12-07',
            'detalles' => $detalles,
        ])->assertCreated();

        return PedidoVenta::query()->findOrFail($respuesta->json('pedido.id'));
    }

    private function completarPedidoDeProducto(Empresa $empresa, string $token, string $prefijo): NotaVenta
    {
        [$cliente, $producto, $almacen] = $this->prepararProducto($empresa, $prefijo);
        $this->registrarStock($token, $almacen, $producto, '1');
        $pedido = $this->crearPedido($token, $cliente->id, [['producto_id' => $producto->id, 'cantidad' => '1']]);
        $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/aprobar')->assertOk();
        $detalle = $pedido->detalles()->firstOrFail();
        $respuesta = $this->solicitudConToken($token)->postJson('/api/ventas/'.$pedido->id.'/despachos', [
            'numero' => 'DESP-'.$prefijo,
            'almacen_id' => $almacen->id,
            'fecha' => '2026-12-07',
            'detalles' => [['detalle_id' => $detalle->id, 'cantidad' => '1']],
        ])->assertCreated();

        return NotaVenta::query()->findOrFail($respuesta->json('nota_venta.id'));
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
