<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\OrdenCompra;
use App\Models\Producto;
use App\Models\SolicitudCompra;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SolicitudesCompraApiTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    private int $documento = 98600000000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registrar = app(PermissionRegistrar::class);
        $this->registrar->setPermissionsTeamId(null);

        // El archivo dedicado será incorporado por routes/api.php en el bloque
        // de integración. Esta carga local mantiene estas pruebas ejecutables
        // sin editar la tabla de rutas compartida.
        Route::prefix('api')->group(require base_path('routes/solicitudes_compra.php'));
    }

    protected function tearDown(): void
    {
        $this->registrar->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_crea_edita_envia_aprueba_y_consulta_una_solicitud_aislada(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador();
        [, $producto] = $this->prepararProveedorYProducto($empresa, 'FLUJO');
        $payload = $this->payloadSolicitud($producto);

        $respuesta = $this->conToken($token)->postJson('/api/solicitudes-compra', $payload + ['empresa_id' => $empresa->id + 1]);
        $respuesta->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->assertDatabaseCount('solicitudes_compra', 0);

        $creada = $this->conToken($token)->postJson('/api/solicitudes-compra', $payload)
            ->assertCreated()
            ->assertJsonPath('solicitud.empresa_id', $empresa->id)
            ->assertJsonPath('solicitud.estado', SolicitudCompra::ESTADO_BORRADOR)
            ->assertJsonPath('solicitud.detalles.0.cantidad_requerida', '3.000000')
            ->json('solicitud');

        $this->assertSame($usuario->id, $creada['usuario_solicita_id']);
        $this->conToken($token)->patchJson('/api/solicitudes-compra/'.$creada['id'], ['motivo' => 'Reposición ajustada.'])
            ->assertOk()->assertJsonPath('solicitud.motivo', 'Reposición ajustada.');
        $this->conToken($token)->postJson('/api/solicitudes-compra/'.$creada['id'].'/enviar')
            ->assertOk()->assertJsonPath('solicitud.estado', SolicitudCompra::ESTADO_PENDIENTE);
        $this->conToken($token)->postJson('/api/solicitudes-compra/'.$creada['id'].'/aprobar')
            ->assertOk()->assertJsonPath('solicitud.estado', SolicitudCompra::ESTADO_APROBADA)
            ->assertJsonPath('solicitud.usuario_aprueba_id', $usuario->id);
        $this->conToken($token)->getJson('/api/solicitudes-compra?estado=aprobada')
            ->assertOk()->assertJsonPath('solicitudes.total', 1);

        $this->assertDatabaseCount('operaciones_inventario', 0);
        $this->assertDatabaseCount('ordenes_compra', 0);
    }

    public function test_rechazo_registra_actor_fecha_y_motivo_y_borrador_puede_retirarse(): void
    {
        [$usuario, $empresa, $token] = $this->prepararAdministrador();
        [, $producto] = $this->prepararProveedorYProducto($empresa, 'RECHAZO');
        $solicitud = $this->crearSolicitud($token, $producto);
        $this->conToken($token)->postJson('/api/solicitudes-compra/'.$solicitud->id.'/enviar')->assertOk();
        $this->conToken($token)->postJson('/api/solicitudes-compra/'.$solicitud->id.'/rechazar', [
            'motivo_rechazo' => 'No corresponde a la necesidad aprobada.',
        ])->assertOk()->assertJsonPath('solicitud.estado', SolicitudCompra::ESTADO_RECHAZADA)
            ->assertJsonPath('solicitud.usuario_rechaza_id', $usuario->id)
            ->assertJsonPath('solicitud.motivo_rechazo', 'No corresponde a la necesidad aprobada.');
        $this->assertNotNull($solicitud->fresh()->rechazado_at);

        $borrador = $this->crearSolicitud($token, $producto);
        $this->conToken($token)->deleteJson('/api/solicitudes-compra/'.$borrador->id)->assertOk();
        $this->assertSoftDeleted('solicitudes_compra', ['id' => $borrador->id]);
    }

    public function test_conversion_crea_orden_borrador_sin_reservar_stock_y_es_idempotente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [$proveedor, $producto] = $this->prepararProveedorYProducto($empresa, 'CONVERTIR');
        $solicitud = $this->crearSolicitud($token, $producto);
        $this->conToken($token)->postJson('/api/solicitudes-compra/'.$solicitud->id.'/enviar')->assertOk();
        $this->conToken($token)->postJson('/api/solicitudes-compra/'.$solicitud->id.'/aprobar')->assertOk();
        $linea = $solicitud->detalles()->firstOrFail();
        $payload = [
            'tercero_id' => $proveedor->id,
            'numero' => 'OC-SOL-'.$solicitud->id,
            'fecha' => '2026-12-24',
            'detalles' => [['solicitud_detalle_id' => $linea->id, 'precio_unitario' => '2.7500000000']],
        ];

        $primera = $this->conToken($token)->postJson('/api/solicitudes-compra/'.$solicitud->id.'/convertir', $payload)
            ->assertOk()->assertJsonPath('compra.estado', OrdenCompra::ESTADO_BORRADOR)->json('compra');
        $segunda = $this->conToken($token)->postJson('/api/solicitudes-compra/'.$solicitud->id.'/convertir', $payload)
            ->assertOk()->assertJsonPath('compra.id', $primera['id'])->json('compra');

        $this->assertSame($primera['id'], $segunda['id']);
        $this->assertDatabaseCount('ordenes_compra', 1);
        $this->assertDatabaseHas('solicitudes_compra', [
            'id' => $solicitud->id,
            'empresa_id' => $empresa->id,
            'estado' => SolicitudCompra::ESTADO_CONVERTIDA,
            'orden_compra_id' => $primera['id'],
        ]);
        $this->assertDatabaseCount('operaciones_inventario', 0);
    }

    public function test_no_permite_referencias_de_otra_empresa_ni_consultar_solicitud_ajena(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        [, $productoB] = $this->prepararProveedorYProducto($empresaB, 'AJENA');
        $solicitudB = $this->crearSolicitud($tokenB, $productoB);
        [, $productoA] = $this->prepararProveedorYProducto($empresaA, 'PROPIA');

        $this->conToken($tokenA)->getJson('/api/solicitudes-compra/'.$solicitudB->id)->assertNotFound();
        $this->conToken($tokenA)->postJson('/api/solicitudes-compra', $this->payloadSolicitud($productoB))
            ->assertUnprocessable()->assertJsonValidationErrors(['detalles.0.producto_id']);
        $this->conToken($tokenA)->postJson('/api/solicitudes-compra', $this->payloadSolicitud($productoA) + ['empresa_id' => $empresaB->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->assertDatabaseHas('solicitudes_compra', ['id' => $solicitudB->id, 'empresa_id' => $empresaB->id]);
    }

    public function test_no_autenticado_no_puede_consultar_solicitudes(): void
    {
        $this->getJson('/api/solicitudes-compra')->assertUnauthorized();
    }

    public function test_cantidad_admite_seis_decimales_y_rechaza_siete(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        [, $producto] = $this->prepararProveedorYProducto($empresa, 'PRECISION');
        $payload = $this->payloadSolicitud($producto);
        $payload['detalles'][0]['cantidad_requerida'] = '1.000006';

        $this->conToken($token)->postJson('/api/solicitudes-compra', $payload)
            ->assertCreated()->assertJsonPath('solicitud.detalles.0.cantidad_requerida', '1.000006');

        $payload['detalles'][0]['cantidad_requerida'] = '1.0000007';
        $this->conToken($token)->postJson('/api/solicitudes-compra', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['detalles.0.cantidad_requerida']);
        $this->assertDatabaseCount('solicitudes_compra', 1);
    }

    public function test_miembro_sin_permiso_de_compras_no_puede_consultar_ni_crear_solicitudes(): void
    {
        [, $empresa] = $this->prepararAdministrador();
        $miembro = User::factory()->create();
        $empresa->usuarios()->attach($miembro->id, ['rol' => 'miembro', 'activo' => true]);
        $token = $miembro->createToken('miembro-sin-permisos');
        $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        $this->conToken($token->plainTextToken)->getJson('/api/solicitudes-compra')->assertForbidden();
        $this->conToken($token->plainTextToken)->postJson('/api/solicitudes-compra', [])->assertForbidden();
        $this->assertDatabaseCount('solicitudes_compra', 0);
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa Solicitudes '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $token = $usuario->createToken('solicitudes-test');
        $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return [$usuario, $empresa, $token->plainTextToken];
    }

    private function prepararProveedorYProducto(Empresa $empresa, string $prefijo): array
    {
        $proveedor = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => 'P-'.$prefijo.'-'.$this->documento,
            'razon_social' => 'Proveedor '.$prefijo,
            'es_proveedor' => true,
            'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'UND-'.$prefijo, 'descripcion' => 'Unidad', 'simbolo' => 'und', 'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->id,
            'codigo' => 'PROD-'.$prefijo,
            'nombre' => 'Producto '.$prefijo,
            'tipo' => 'producto',
            'precio_venta' => '10.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);

        return [$proveedor, $producto];
    }

    private function payloadSolicitud(Producto $producto): array
    {
        return [
            'motivo' => 'Reposición para atender demanda prevista.',
            'detalles' => [[
                'producto_id' => $producto->id,
                'unidad_medida_id' => $producto->unidad_medida_id,
                'cantidad_requerida' => '3.0000',
            ]],
        ];
    }

    private function crearSolicitud(string $token, Producto $producto): SolicitudCompra
    {
        $respuesta = $this->conToken($token)->postJson('/api/solicitudes-compra', $this->payloadSolicitud($producto))->assertCreated();

        return SolicitudCompra::query()->findOrFail($respuesta->json('solicitud.id'));
    }

    private function conToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
