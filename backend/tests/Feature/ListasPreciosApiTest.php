<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ListasPreciosApiTest extends TestCase
{
    use RefreshDatabase;

    private static int $documento = 93600000000;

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

    public function test_administrador_crea_consulta_actualiza_y_archiva_lista_con_precios(): void
    {
        [$empresa, $token] = $this->prepararEmpresa();
        $producto = $this->crearProducto($empresa, 'BASE');

        $creada = $this->conToken($token)->postJson('/api/listas-precios', [
            'codigo' => 'MAYORISTA',
            'nombre' => 'Precio mayorista',
            'moneda' => 'PEN',
            'vigente_desde' => '2026-12-01',
            'vigente_hasta' => '2027-12-31',
            'detalles' => [['producto_id' => $producto->id, 'precio_unitario' => '8.50']],
        ])->assertCreated()
            ->assertJsonPath('lista_precio.empresa_id', $empresa->id)
            ->assertJsonPath('lista_precio.moneda', 'PEN')
            ->assertJsonPath('lista_precio.detalles.0.precio_unitario', '8.50');

        $id = $creada->json('lista_precio.id');
        $this->conToken($token)->getJson('/api/listas-precios/'.$id)
            ->assertOk()->assertJsonPath('lista_precio.codigo', 'MAYORISTA');
        $this->conToken($token)->patchJson('/api/listas-precios/'.$id, [
            'nombre' => 'Precio mayorista actualizado',
            'detalles' => [['producto_id' => $producto->id, 'precio_unitario' => '8.25']],
        ])->assertOk()
            ->assertJsonPath('lista_precio.nombre', 'Precio mayorista actualizado')
            ->assertJsonPath('lista_precio.detalles.0.precio_unitario', '8.25');

        $this->conToken($token)->patchJson('/api/listas-precios/'.$id, [
            'vigente_desde' => '2028-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('vigente_hasta');

        $this->conToken($token)->deleteJson('/api/listas-precios/'.$id)->assertOk();
        $this->assertSoftDeleted('listas_precios', ['id' => $id]);
        $this->conToken($token)->getJson('/api/listas-precios/'.$id)->assertNotFound();
    }

    public function test_listas_y_productos_de_otras_empresas_quedan_aislados(): void
    {
        [$empresaA, $tokenA] = $this->prepararEmpresa();
        [$empresaB, $tokenB] = $this->prepararEmpresa();
        $productoA = $this->crearProducto($empresaA, 'AISLA-A');
        $productoB = $this->crearProducto($empresaB, 'AISLA-B');

        $listaB = $this->conToken($tokenB)->postJson('/api/listas-precios', [
            'codigo' => 'SOLO-B',
            'nombre' => 'Empresa B',
            'moneda' => 'USD',
            'vigente_desde' => '2026-12-01',
            'detalles' => [['producto_id' => $productoB->id, 'precio_unitario' => '4.99']],
        ])->assertCreated()->json('lista_precio.id');

        $this->conToken($tokenA)->getJson('/api/listas-precios/'.$listaB)->assertNotFound();
        $this->conToken($tokenA)->postJson('/api/listas-precios', [
            'codigo' => 'CRUCE',
            'nombre' => 'Cruce',
            'moneda' => 'PEN',
            'vigente_desde' => '2026-12-01',
            'detalles' => [['producto_id' => $productoB->id, 'precio_unitario' => '1.00']],
        ])->assertUnprocessable()->assertJsonValidationErrors('detalles.0.producto_id');

        $listaA = $this->conToken($tokenA)->postJson('/api/listas-precios', [
            'codigo' => 'SOLO-A',
            'nombre' => 'Empresa A',
            'moneda' => 'PEN',
            'vigente_desde' => '2026-12-01',
            'empresa_id' => $empresaB->id,
            'detalles' => [['producto_id' => $productoA->id, 'precio_unitario' => '2.00']],
        ])->assertUnprocessable()->assertJsonValidationErrors('empresa_id');
        $this->assertDatabaseMissing('listas_precios', ['codigo' => 'SOLO-A']);
    }

    public function test_valida_codigo_moneda_vigencia_y_detalles_unicos(): void
    {
        [$empresa, $token] = $this->prepararEmpresa();
        $producto = $this->crearProducto($empresa, 'VALIDA');
        $payload = [
            'codigo' => 'RETAIL',
            'nombre' => 'Lista minorista',
            'moneda' => 'EUR',
            'vigente_desde' => '2026-12-01',
            'vigente_hasta' => '2026-11-30',
            'detalles' => [
                ['producto_id' => $producto->id, 'precio_unitario' => '1.00'],
                ['producto_id' => $producto->id, 'precio_unitario' => '2.00'],
            ],
        ];

        $this->conToken($token)->postJson('/api/listas-precios', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['moneda', 'vigente_hasta', 'detalles.1.producto_id']);
        $this->assertDatabaseCount('listas_precios', 0);
    }

    public function test_sin_autenticacion_o_sin_permiso_no_se_pueden_administrar_listas(): void
    {
        [$empresa, $token] = $this->prepararEmpresa();
        $this->getJson('/api/listas-precios')->assertUnauthorized();
        $this->conToken($token)->getJson('/api/listas-precios')->assertOk();

        $sinPermiso = User::factory()->create();
        $empresa->usuarios()->attach($sinPermiso->id, ['rol' => 'usuario', 'activo' => true]);
        $tokenSinPermiso = $sinPermiso->createToken('sin-permiso')->plainTextToken;
        $sinPermiso->tokens()->latest('id')->firstOrFail()->forceFill(['empresa_id' => $empresa->id])->save();
        $this->conToken($tokenSinPermiso)->getJson('/api/listas-precios')->assertForbidden();
        $tokenSinContexto = $sinPermiso->createToken('sin-contexto')->plainTextToken;
        $this->conToken($tokenSinContexto)->getJson('/api/listas-precios')->assertStatus(409);
        $this->assertDatabaseCount('listas_precios', 0);
    }

    /** @return array{Empresa, string} */
    private function prepararEmpresa(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa listas '.$usuario->id,
            'numero_documento' => (string) self::$documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $token = $usuario->createToken('listas-precios')->plainTextToken;
        $registro = $usuario->tokens()->latest('id')->firstOrFail();
        $registro->forceFill(['empresa_id' => $empresa->id])->save();

        return [$empresa, $token];
    }

    private function crearProducto(Empresa $empresa, string $sufijo): object
    {
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-'.$sufijo,
            'descripcion' => 'Unidad',
            'simbolo' => 'und',
            'activo' => true,
        ]);

        return $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'SKU-'.$sufijo,
            'nombre' => 'Producto '.$sufijo,
            'tipo' => 'producto',
            'precio_venta' => '10.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);
    }

    private function conToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
