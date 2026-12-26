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

class InventarioRecalculoApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 98600000000;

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

    public function test_administrador_simula_y_aplica_recalculo_con_hash_idempotente_y_kardex_versionado(): void
    {
        [$usuario, $empresa, $token, $almacen, $producto] = $this->prepararAdministrador('RECALCULO-API-A');
        $inicial = app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
            'almacen_id' => $almacen->id, 'producto_id' => $producto->id, 'cantidad' => '10', 'costo_unitario' => '5',
        ]);
        $this->fijarFecha($inicial, '2026-12-01 09:00:00');
        $posterior = app(InventarioService::class)->registrarEntrada($empresa, $usuario, [
            'almacen_id' => $almacen->id, 'producto_id' => $producto->id, 'cantidad' => '10', 'costo_unitario' => '20',
        ]);
        $this->fijarFecha($posterior, '2026-12-10 09:00:00');
        $salida = app(InventarioService::class)->registrarSalida($empresa, $usuario, [
            'almacen_id' => $almacen->id, 'producto_id' => $producto->id, 'cantidad' => '10',
        ]);
        $this->fijarFecha($salida, '2026-12-20 09:00:00');
        $objetivo = app(InventarioService::class)->registrarEntrada($empresa, $usuario, [
            'almacen_id' => $almacen->id, 'producto_id' => $producto->id, 'cantidad' => '10', 'costo_unitario' => '10',
        ]);
        $this->fijarFecha($objetivo, '2026-12-25 09:00:00');

        $datos = [
            'operacion_inventario_id' => $objetivo->id,
            'fecha_efectiva' => '2026-12-05 09:00:00',
            'motivo' => 'Corregir fecha por documento de recepción.',
            'clave_idempotencia' => 'e78f50bc-2507-4cdf-aeaa-3fc3d2110001',
        ];
        $simulada = $this->solicitud($token)->postJson('/api/inventario/recalculos/simular', $datos)
            ->assertOk()
            ->assertJsonPath('simulacion.empresa_id', $empresa->id)
            ->assertJsonPath('simulacion.requiere_regularizacion', true)
            ->assertJsonStructure(['simulacion' => ['hash_proyeccion', 'movimientos', 'saldos_por_stream']]);
        $hash = $simulada->json('simulacion.hash_proyeccion');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);

        $this->solicitud($token)->postJson('/api/inventario/recalculos/aplicar', [
            ...$datos,
            'hash_proyeccion' => $hash,
        ])->assertOk()
            ->assertJsonPath('recalculo.idempotente', false);

        $this->assertSame('11.6666666667', (string) DB::table('existencias_almacen')
            ->where('empresa_id', $empresa->id)->where('almacen_id', $almacen->id)->where('producto_id', $producto->id)
            ->value('costo_promedio'));
        $this->assertSame('2026-12-25 09:00:00', DB::table('operaciones_inventario')->where('id', $objetivo->id)->value('fecha_efectiva'));

        $kardex = $this->solicitud($token)->getJson('/api/inventario/kardex?almacen_id='.$almacen->id.'&producto_id='.$producto->id)
            ->assertOk();
        $movimientos = collect($kardex->json('movimientos.data'));
        $this->assertSame(
            $objetivo->movimientos()->firstOrFail()->id,
            $movimientos->firstWhere('fecha_efectiva', '2026-12-05T14:00:00.000000Z')['id'] ?? $movimientos->firstWhere('fecha_efectiva', '2026-12-05 14:00:00')['id'] ?? null,
        );
    }

    public function test_no_expone_operaciones_de_otra_empresa_ni_acepta_empresa_id_del_cliente(): void
    {
        [$usuarioA, , $tokenA] = $this->prepararAdministrador('RECALCULO-API-B');
        [$usuarioB, $empresaB, , $almacenB, $productoB] = $this->prepararAdministrador('RECALCULO-API-C');
        $operacionAjena = app(InventarioService::class)->registrarSaldoInicial($empresaB, $usuarioB, [
            'almacen_id' => $almacenB->id, 'producto_id' => $productoB->id, 'cantidad' => '1', 'costo_unitario' => '1',
        ]);

        $this->solicitud($tokenA)->postJson('/api/inventario/recalculos/simular', [
            'operacion_inventario_id' => $operacionAjena->id,
            'fecha_efectiva' => '2026-12-01 10:00:00',
            'motivo' => 'Intento de consultar operación ajena.',
            'clave_idempotencia' => 'e78f50bc-2507-4cdf-aeaa-3fc3d2110002',
        ])->assertUnprocessable();

        $this->solicitud($tokenA)->getJson('/api/inventario/recalculos/candidatos?empresa_id='.$empresaB->id)
            ->assertUnprocessable();
    }

    public function test_sin_autenticacion_o_permiso_no_se_puede_listar_ni_simular(): void
    {
        [$usuario, $empresa, , $almacen, $producto] = $this->prepararAdministrador('RECALCULO-API-D');
        $sinPermiso = User::factory()->create();
        $empresa->usuarios()->attach($sinPermiso->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenSinPermiso = $this->crearToken($sinPermiso, $empresa);
        $operacion = app(InventarioService::class)->registrarSaldoInicial($empresa, $usuario, [
            'almacen_id' => $almacen->id, 'producto_id' => $producto->id, 'cantidad' => '1', 'costo_unitario' => '1',
        ]);

        $this->withToken('token-invalido')->getJson('/api/inventario/recalculos/candidatos')->assertUnauthorized();
        $this->solicitud($tokenSinPermiso)->getJson('/api/inventario/recalculos/candidatos')->assertForbidden();
        $this->solicitud($tokenSinPermiso)->postJson('/api/inventario/recalculos/simular', [
            'operacion_inventario_id' => $operacion->id,
            'fecha_efectiva' => '2026-12-01 10:00:00',
            'motivo' => 'Intento no autorizado para simular.',
            'clave_idempotencia' => 'e78f50bc-2507-4cdf-aeaa-3fc3d2110003',
        ])->assertForbidden();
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
        $creado = $usuario->createToken('recalculo-api');
        $creado->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return $creado->plainTextToken;
    }

    private function solicitud(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    private function fijarFecha(object $operacion, string $fecha): void
    {
        DB::table('operaciones_inventario')->where('id', $operacion->id)->update(['fecha_efectiva' => $fecha]);
    }
}
