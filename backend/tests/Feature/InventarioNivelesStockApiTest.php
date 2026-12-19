<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InventarioNivelesStockApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 94100000000;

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

    public function test_administrador_consulta_configura_actualiza_y_elimina_niveles_de_stock(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'CENTRAL');

        $this->solicitudConToken($token)->postJson('/api/inventario/saldos-iniciales', [
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad' => '4.125',
            'costo_unitario' => '2',
        ])->assertCreated();

        $ruta = "/api/inventario/niveles/{$almacen->id}/{$producto->id}";
        $this->solicitudConToken($token)->putJson($ruta, [
            'cantidad_minima' => '5.000000',
            'cantidad_maxima' => '20.500000',
        ])->assertOk()
            ->assertJsonPath('nivel_stock.cantidad_minima', '5.000000')
            ->assertJsonPath('nivel_stock.cantidad_maxima', '20.500000');

        $this->solicitudConToken($token)->getJson('/api/inventario/niveles')
            ->assertOk()
            ->assertJsonPath('niveles_stock.data.0.cantidad_actual', '4.125000')
            ->assertJsonPath('niveles_stock.data.0.estado_nivel', 'bajo')
            ->assertJsonPath('niveles_stock.data.0.almacen_codigo', 'CENTRAL')
            ->assertJsonPath('niveles_stock.data.0.producto_codigo', 'PROD-CENTRAL');

        $this->solicitudConToken($token)->putJson($ruta, [
            'cantidad_minima' => '4.125000',
            'cantidad_maxima' => '4.125000',
        ])->assertOk();

        $this->solicitudConToken($token)->getJson('/api/inventario/niveles')
            ->assertOk()
            ->assertJsonPath('niveles_stock.data.0.estado_nivel', 'normal');

        $this->solicitudConToken($token)->putJson($ruta, [
            'cantidad_minima' => null,
            'cantidad_maxima' => '3',
        ])->assertOk();

        $this->solicitudConToken($token)->getJson('/api/inventario/niveles')
            ->assertOk()
            ->assertJsonPath('niveles_stock.data.0.estado_nivel', 'sobre');

        $this->solicitudConToken($token)->deleteJson($ruta)->assertOk();
        $this->assertDatabaseCount('inventario_niveles_stock', 0);
        $this->assertDatabaseCount('movimientos_inventario', 1);
    }

    public function test_guardar_niveles_es_idempotente_y_valida_limites_y_precision(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'VALIDACION');
        $ruta = "/api/inventario/niveles/{$almacen->id}/{$producto->id}";
        $datos = ['cantidad_minima' => '1.000001', 'cantidad_maxima' => '5'];

        $this->solicitudConToken($token)->putJson($ruta, $datos)->assertOk();
        $this->solicitudConToken($token)->putJson($ruta, $datos)->assertOk();
        $this->assertDatabaseCount('inventario_niveles_stock', 1);

        $this->solicitudConToken($token)->putJson($ruta, [
            'cantidad_minima' => '6', 'cantidad_maxima' => '5',
        ])->assertUnprocessable()->assertJsonValidationErrors(['cantidad_maxima']);
        $this->solicitudConToken($token)->putJson($ruta, [
            'cantidad_minima' => '1.0000001', 'cantidad_maxima' => '5',
        ])->assertUnprocessable()->assertJsonValidationErrors(['cantidad_minima']);
        $this->solicitudConToken($token)->putJson($ruta, [
            'cantidad_minima' => null, 'cantidad_maxima' => null,
        ])->assertUnprocessable()->assertJsonValidationErrors(['cantidad_minima']);

        $this->assertDatabaseHas('inventario_niveles_stock', [
            'empresa_id' => $empresa->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'cantidad_minima' => '1.000001',
            'cantidad_maxima' => '5.000000',
        ]);
    }

    public function test_no_cruza_empresas_ni_acepta_empresa_en_el_body(): void
    {
        [$usuarioA, $empresaA, $tokenA] = $this->prepararAdministrador();
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [$almacenB, $productoB] = $this->prepararArticulo($empresaB, 'AJENA');
        $rutaAjena = "/api/inventario/niveles/{$almacenB->id}/{$productoB->id}";

        $this->solicitudConToken($tokenB)->putJson($rutaAjena, [
            'cantidad_minima' => '2',
            'cantidad_maxima' => '8',
        ])->assertOk();

        $this->solicitudConToken($tokenA)->getJson('/api/inventario/niveles?almacen_id='.$almacenB->id)
            ->assertOk()->assertJsonCount(0, 'niveles_stock.data');
        $this->solicitudConToken($tokenA)->getJson('/api/inventario/niveles?empresa_id='.$empresaB->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($tokenA)->putJson($rutaAjena, [
            'cantidad_minima' => '1', 'cantidad_maxima' => null,
        ])->assertNotFound();
        $this->solicitudConToken($tokenA)->deleteJson($rutaAjena)->assertNotFound();

        $this->solicitudConToken($tokenB)->getJson('/api/inventario/niveles')
            ->assertOk()
            ->assertJsonCount(1, 'niveles_stock.data')
            ->assertJsonPath('niveles_stock.data.0.cantidad_minima', '2.000000');

        [$almacenA, $productoA] = $this->prepararArticulo($empresaA, 'PROPIO');
        $this->solicitudConToken($tokenA)->putJson("/api/inventario/niveles/{$almacenA->id}/{$productoA->id}", [
            'empresa_id' => $empresaB->id,
            'cantidad_minima' => '1',
            'cantidad_maxima' => null,
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->assertDatabaseCount('inventario_niveles_stock', 1);
        $this->assertDatabaseMissing('inventario_niveles_stock', [
            'empresa_id' => $empresaA->id,
            'almacen_id' => $almacenA->id,
            'producto_id' => $productoA->id,
        ]);
        $this->assertDatabaseHas('empresa_usuario', ['empresa_id' => $empresaA->id, 'user_id' => $usuarioA->id, 'activo' => true]);
    }

    public function test_stock_ausente_se_interpreta_como_cero_para_un_minimo(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'SIN-SALDO');

        $this->solicitudConToken($token)->putJson("/api/inventario/niveles/{$almacen->id}/{$producto->id}", [
            'cantidad_minima' => '0.000001',
            'cantidad_maxima' => null,
        ])->assertOk();

        $this->solicitudConToken($token)->getJson('/api/inventario/niveles')
            ->assertOk()
            ->assertJsonPath('niveles_stock.data.0.cantidad_actual', '0.000000')
            ->assertJsonPath('niveles_stock.data.0.estado_nivel', 'bajo');
    }

    public function test_requiere_permiso_membresia_activa_y_token_autenticado(): void
    {
        [, $empresa, $tokenAdministrador] = $this->prepararAdministrador();
        [$almacen, $producto] = $this->prepararArticulo($empresa, 'PERMISOS');
        $lector = User::factory()->create();
        $empresa->usuarios()->attach($lector->id, ['rol' => 'lector', 'activo' => true]);
        $tokenLector = $this->crearToken($lector, $empresa, 'lector');
        $rutaLista = '/api/inventario/niveles';
        $rutaRegistro = "/api/inventario/niveles/{$almacen->id}/{$producto->id}";

        $this->solicitudConToken($tokenLector)->getJson($rutaLista)->assertForbidden();
        $this->solicitudConToken($tokenLector)->putJson($rutaRegistro, [
            'cantidad_minima' => '1', 'cantidad_maxima' => null,
        ])->assertForbidden();

        $empresa->usuarios()->updateExistingPivot($lector->id, ['activo' => false]);
        $this->solicitudConToken($tokenLector)->getJson($rutaLista)->assertStatus(409);

        $this->solicitudConToken($tokenAdministrador)->putJson($rutaRegistro, [
            'cantidad_minima' => '1', 'cantidad_maxima' => null,
        ])->assertOk();
        Auth::forgetGuards();
        $this->withToken('token-invalido')->getJson($rutaLista)->assertUnauthorized();
    }

    public function test_no_se_configuran_niveles_para_servicios_ni_productos_sin_control_de_stock(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        $almacen = $this->crearAlmacen($empresa, 'NO-INVENTARIABLE');
        $unidad = $this->crearUnidad($empresa);
        $servicio = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'SERVICIO-TEST',
            'nombre' => 'Servicio de prueba',
            'tipo' => 'servicio',
            'precio_venta' => '10.00',
            'controla_existencias' => false,
            'activo' => true,
        ]);
        $ruta = "/api/inventario/niveles/{$almacen->id}/{$servicio->id}";

        $this->solicitudConToken($token)->putJson($ruta, [
            'cantidad_minima' => '1', 'cantidad_maxima' => null,
        ])->assertNotFound();
        $this->assertDatabaseCount('inventario_niveles_stock', 0);
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa niveles '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin')];
    }

    private function prepararArticulo(Empresa $empresa, string $codigo): array
    {
        return [$this->crearAlmacen($empresa, $codigo), $this->crearProducto($empresa, $codigo)];
    }

    private function crearAlmacen(Empresa $empresa, string $codigo): Almacen
    {
        return $empresa->almacenes()->create(['codigo' => $codigo, 'nombre' => 'Almacén '.$codigo, 'activo' => true]);
    }

    private function crearProducto(Empresa $empresa, string $codigo): Producto
    {
        return $empresa->productos()->create([
            'unidad_medida_id' => $this->crearUnidad($empresa)->id,
            'codigo' => 'PROD-'.$codigo,
            'nombre' => 'Producto '.$codigo,
            'tipo' => 'producto',
            'precio_venta' => '1.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);
    }

    private function crearUnidad(Empresa $empresa): UnidadMedida
    {
        return $empresa->unidadesMedida()->create([
            'codigo' => 'UND', 'descripcion' => 'Unidad', 'simbolo' => 'und', 'activo' => true,
        ]);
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
