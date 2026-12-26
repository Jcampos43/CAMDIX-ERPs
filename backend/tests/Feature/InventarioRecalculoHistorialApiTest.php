<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\InventarioService;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InventarioRecalculoHistorialApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 98700000000;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_usuario_consulta_versiones_inmutables_y_detalle_filtrado_de_su_empresa(): void
    {
        [$usuario, $empresa, $token, $almacen, $producto] = $this->prepararAdministrador('HISTORIAL-A');
        $inicial = app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '10',
            'costo_unitario' => '5',
        ]);
        DB::table('operaciones_inventario')->where('id', $inicial->id)->update(['fecha_efectiva' => '2026-12-01 09:00:00']);
        $entrada = app(InventarioService::class)->registrarEntrada($empresa, $usuario, [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '5',
            'costo_unitario' => '15',
        ]);
        DB::table('operaciones_inventario')->where('id', $entrada->id)->update(['fecha_efectiva' => '2026-12-10 09:00:00']);

        $recalculo = $this->aplicar($token, (int) $inicial->id, '2026-12-02 10:00:00', 'e78f50bc-2507-4cdf-aeaa-3fc3d2110101');

        $historial = $this->solicitud($token)->getJson('/api/inventario/recalculos?producto_id='.$producto->id.'&almacen_id='.$almacen->id.'&desde=2026-12-02&hasta=2026-12-02')
            ->assertOk()
            ->assertJsonPath('data.0.id', $recalculo)
            ->assertJsonPath('data.0.version', 1)
            ->assertJsonPath('data.0.usuario.id', $usuario->id)
            ->assertJsonPath('data.0.operacion.tipo', 'saldo_inicial')
            ->assertJsonPath('data.0.streams_total', 1)
            ->assertJsonPath('data.0.streams_activos', 1)
            ->assertJsonPath('data.0.activo_en_todos_los_streams', true)
            ->assertJsonPath('data.0.movimientos_count', 2);
        $this->assertSame(1, $historial->json('total'));

        $detalle = $this->solicitud($token)->getJson('/api/inventario/recalculos/'.$recalculo.'?por_pagina=10')
            ->assertOk()
            ->assertJsonPath('recalculo.id', $recalculo)
            ->assertJsonPath('recalculo.motivo', 'Ajustar fecha efectiva con evidencia documental.')
            ->assertJsonPath('detalles.data.0.almacen_codigo', $almacen->codigo)
            ->assertJsonPath('detalles.data.0.producto_codigo', $producto->codigo)
            ->assertJsonPath('detalles.data.0.fecha_efectiva', '2026-12-02 15:00:00');
        $this->assertCount(2, $detalle->json('detalles.data'));
    }

    public function test_historial_y_detalle_no_exponen_versiones_de_otra_empresa(): void
    {
        [$usuarioA, , $tokenA] = $this->prepararAdministrador('HISTORIAL-B');
        [$usuarioB, $empresaB, $tokenB, $almacenB, $productoB] = $this->prepararAdministrador('HISTORIAL-C');
        $inicialB = app(InventarioService::class)->registrarSaldoInicial($empresaB, $usuarioB, [
            'almacen_id' => $almacenB->id,
            'producto_id' => $productoB->id,
            'cantidad' => '2',
            'costo_unitario' => '3',
        ]);
        $idAjeno = $this->aplicar($tokenB, (int) $inicialB->id, '2026-12-02 10:00:00', 'e78f50bc-2507-4cdf-aeaa-3fc3d2110102');

        $this->solicitud($tokenA)->getJson('/api/inventario/recalculos')
            ->assertOk()
            ->assertJsonPath('total', 0);
        $this->solicitud($tokenA)->getJson('/api/inventario/recalculos/'.$idAjeno)->assertNotFound();
        $this->solicitud($tokenA)->getJson('/api/inventario/recalculos?empresa_id='.$empresaB->id)->assertUnprocessable();
    }

    public function test_historial_y_detalle_exigen_permiso_y_autenticacion(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador('HISTORIAL-D');
        $sinPermiso = User::factory()->create();
        $empresa->usuarios()->attach($sinPermiso->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenSinPermiso = $this->crearToken($sinPermiso, $empresa);

        $this->withToken('token-invalido')->getJson('/api/inventario/recalculos')->assertUnauthorized();
        $this->solicitud($tokenSinPermiso)->getJson('/api/inventario/recalculos')->assertForbidden();
        $this->solicitud($tokenSinPermiso)->getJson('/api/inventario/recalculos/1')->assertForbidden();
        $this->solicitud($token)->getJson('/api/inventario/recalculos/0')->assertNotFound();
    }

    private function aplicar(string $token, int $operacionId, string $fechaEfectiva, string $clave): int
    {
        $datos = [
            'operacion_inventario_id' => $operacionId,
            'fecha_efectiva' => $fechaEfectiva,
            'motivo' => 'Ajustar fecha efectiva con evidencia documental.',
            'clave_idempotencia' => $clave,
        ];
        $simulacion = $this->solicitud($token)->postJson('/api/inventario/recalculos/simular', $datos)
            ->assertOk()
            ->json('simulacion');

        return (int) $this->solicitud($token)->postJson('/api/inventario/recalculos/aplicar', [
            ...$datos,
            'hash_proyeccion' => $simulacion['hash_proyeccion'],
        ])->assertOk()->json('recalculo.recalculo.id');
    }

    private function prepararAdministrador(string $codigo): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa '.$codigo,
            'numero_documento' => (string) $this->documento++,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $unidad = $empresa->unidadesMedida()->create(['codigo' => 'UND', 'descripcion' => 'Unidad', 'simbolo' => 'und', 'activo' => true]);
        $almacen = $empresa->almacenes()->create(['codigo' => $codigo, 'nombre' => $codigo, 'activo' => true]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'P-'.$codigo,
            'nombre' => 'Producto '.$codigo,
            'tipo' => 'producto',
            'precio_venta' => '1',
            'controla_existencias' => true,
            'activo' => true,
        ]);

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa), $almacen, $producto];
    }

    private function crearToken(User $usuario, Empresa $empresa): string
    {
        $creado = $usuario->createToken('inventario-recalculo-historial');
        $creado->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return $creado->plainTextToken;
    }

    private function solicitud(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
