<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\User;
use App\Services\CompraService;
use App\Services\ProvisionarAdministradorInicialService;
use App\Services\SeguimientoImportacionService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeguimientoImportacionApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 94100000000;

    private int $secuencia = 1;

    public function test_crea_lista_y_registra_transiciones_con_idempotencia(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('seguimiento-principal');
        [$orden] = $this->crearOrdenAprobada($empresa, $usuario, 'MISMO');
        $claveCreacion = (string) Str::uuid();
        $datos = [
            'clave_idempotencia' => $claveCreacion,
            'referencia_transporte' => 'BL-IMPORT-001',
            'transportista' => 'Transportes del Pacífico',
            'fecha_estimada_arribo' => '2027-01-15',
            'ordenes_compra_ids' => [$orden->getKey()],
        ];

        $creacion = $this->solicitudConToken($token)
            ->postJson('/api/compras/embarques', $datos)
            ->assertCreated();
        $creacion->assertJsonPath('seguimiento_importacion.estado_actual', 'planificado')
            ->assertJsonPath('seguimiento_importacion.proveedor.id', $orden->tercero_id)
            ->assertJsonPath('seguimiento_importacion.ordenes.0.id', $orden->getKey())
            ->assertJsonPath('seguimiento_importacion.eventos.0.estado', 'planificado')
            ->assertJsonPath('seguimiento_importacion.eventos.0.usuario.id', $usuario->getKey());
        $seguimientoId = $creacion->json('seguimiento_importacion.id');

        $this->solicitudConToken($token)
            ->postJson('/api/compras/embarques', $datos)
            ->assertOk()
            ->assertJsonPath('seguimiento_importacion.id', $seguimientoId);
        $this->assertDatabaseCount('seguimientos_importacion', 1);
        $this->assertDatabaseCount('seguimiento_importacion_eventos', 1);

        $this->solicitudConToken($token)
            ->getJson('/api/compras/embarques?buscar=BL-IMPORT&estado=planificado&por_pagina=5')
            ->assertOk()
            ->assertJsonPath('seguimientos_importacion.total', 1)
            ->assertJsonPath('seguimientos_importacion.data.0.id', $seguimientoId);

        $claveEvento = (string) Str::uuid();
        $evento = ['clave_idempotencia' => $claveEvento, 'estado' => 'en_transito', 'nota' => 'Embarque confirmado.'];
        $this->solicitudConToken($token)
            ->postJson("/api/compras/embarques/{$seguimientoId}/eventos", $evento)
            ->assertCreated()
            ->assertJsonPath('seguimiento_importacion.estado_actual', 'en_transito')
            ->assertJsonPath('seguimiento_importacion.eventos.1.usuario.id', $usuario->getKey());

        $this->solicitudConToken($token)
            ->postJson("/api/compras/embarques/{$seguimientoId}/eventos", $evento)
            ->assertOk();
        $this->assertDatabaseCount('seguimiento_importacion_eventos', 2);

        $this->solicitudConToken($token)
            ->postJson("/api/compras/embarques/{$seguimientoId}/eventos", [
                'clave_idempotencia' => (string) Str::uuid(),
                'estado' => 'finalizado',
            ])
            ->assertStatus(409);
    }

    public function test_aísla_ordenes_y_expedientes_por_empresa_y_proveedor(): void
    {
        [$empresaA, $usuarioA, $tokenA] = $this->prepararAdministrador('seguimiento-empresa-a');
        [$empresaB, $usuarioB, $tokenB] = $this->prepararAdministrador('seguimiento-empresa-b');
        [$ordenA, $proveedorA, $productoA, $almacenA] = $this->crearOrdenAprobada($empresaA, $usuarioA, 'TENANT-A');
        [$ordenB] = $this->crearOrdenAprobada($empresaB, $usuarioB, 'TENANT-B');
        [$ordenOtroProveedor] = $this->crearOrdenAprobada($empresaA, $usuarioA, 'TENANT-A-OTRO-PROV');
        $seguimiento = $this->crearSeguimiento($tokenA, [$ordenA->getKey()], 'TENANT-REF');

        $this->solicitudConToken($tokenB)
            ->getJson('/api/compras/embarques/'.$seguimiento)
            ->assertNotFound();

        $this->solicitudConToken($tokenA)
            ->postJson('/api/compras/embarques', [
                'clave_idempotencia' => (string) Str::uuid(),
                'referencia_transporte' => 'BL-CRUCE-EMPRESA',
                'ordenes_compra_ids' => [$ordenA->getKey(), $ordenB->getKey()],
            ])
            ->assertUnprocessable();

        $this->solicitudConToken($tokenA)
            ->postJson('/api/compras/embarques', [
                'clave_idempotencia' => (string) Str::uuid(),
                'referencia_transporte' => 'BL-CRUCE-PROVEEDOR',
                'ordenes_compra_ids' => [$ordenA->getKey(), $ordenOtroProveedor->getKey()],
            ])
            ->assertUnprocessable();

        $this->assertDatabaseCount('seguimientos_importacion', 1);
        $this->assertSame(0, $this->solicitudConToken($tokenB)
            ->getJson('/api/compras/embarques')
            ->assertOk()
            ->json('seguimientos_importacion.total'));

        $this->assertNotNull($proveedorA);
        $this->assertNotNull($productoA);
        $this->assertNotNull($almacenA);
    }

    public function test_asocia_recepcion_parcial_solo_si_corresponde_a_una_orden_del_expediente(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('seguimiento-recepcion');
        [$orden, , , $almacen] = $this->crearOrdenAprobada($empresa, $usuario, 'RECEPCION-A');
        [$ordenNoAsociada] = $this->crearOrdenAprobada($empresa, $usuario, 'RECEPCION-B');
        $recepcion = $this->registrarRecepcionParcial($empresa, $usuario, $orden, $almacen);
        $recepcionNoAsociada = $this->registrarRecepcionParcial($empresa, $usuario, $ordenNoAsociada, $almacen);
        $seguimiento = $this->crearSeguimiento($token, [$orden->getKey()], 'BL-RECEPCION');

        $respuesta = $this->solicitudConToken($token)
            ->postJson("/api/compras/embarques/{$seguimiento}/recepciones", [
                'clave_idempotencia' => (string) Str::uuid(),
                'recepcion_compra_ids' => [$recepcion->getKey()],
            ])
            ->assertCreated()
            ->assertJsonPath('seguimiento_importacion.recepciones.0.id', $recepcion->getKey())
            ->assertJsonPath('seguimiento_importacion.recepciones.0.orden_compra_id', $orden->getKey());

        $this->assertSame(1, $respuesta->json('seguimiento_importacion.cantidad_recepciones'));

        $this->solicitudConToken($token)
            ->postJson("/api/compras/embarques/{$seguimiento}/recepciones", [
                'clave_idempotencia' => (string) Str::uuid(),
                'recepcion_compra_ids' => [$recepcionNoAsociada->getKey()],
            ])
            ->assertUnprocessable();
        $this->assertDatabaseCount('seguimiento_importacion_recepciones', 1);
    }

    public function test_usuario_sin_permiso_no_puede_consultar_ni_gestionar_seguimientos(): void
    {
        [$empresa] = $this->prepararAdministrador('seguimiento-autorizacion');
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'vendedor', 'activo' => true]);
        $token = $usuario->createToken('seguimiento-sin-permiso');
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        $this->solicitudConToken($token->plainTextToken)
            ->getJson('/api/compras/embarques')
            ->assertForbidden();

        $this->solicitudConToken($token->plainTextToken)
            ->postJson('/api/compras/embarques', [
                'clave_idempotencia' => (string) Str::uuid(),
                'referencia_transporte' => 'BL-SIN-PERMISO',
                'ordenes_compra_ids' => [1],
            ])
            ->assertForbidden();
    }

    public function test_rechaza_solicitudes_sin_autenticacion(): void
    {
        $this->getJson('/api/compras/embarques')->assertUnauthorized();
        $this->postJson('/api/compras/embarques', [])->assertUnauthorized();
    }

    public function test_rechaza_contexto_si_la_membresia_activa_se_desactiva(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('seguimiento-membresia');
        EmpresaUsuario::query()
            ->where('empresa_id', $empresa->getKey())
            ->where('user_id', $usuario->getKey())
            ->update(['activo' => false]);

        $this->solicitudConToken($token)
            ->getJson('/api/compras/embarques')
            ->assertStatus(409);
    }

    public function test_rechaza_empresa_id_en_solicitudes_y_no_cambia_el_contexto_del_token(): void
    {
        [$empresaA, $usuarioA, $tokenA] = $this->prepararAdministrador('seguimiento-contexto-a');
        [$empresaB] = $this->prepararAdministrador('seguimiento-contexto-b');
        [$ordenA] = $this->crearOrdenAprobada($empresaA, $usuarioA, 'CONTEXTO');

        $this->solicitudConToken($tokenA)
            ->postJson('/api/compras/embarques', [
                'empresa_id' => $empresaB->getKey(),
                'clave_idempotencia' => (string) Str::uuid(),
                'referencia_transporte' => 'BL-CONTEXTO-FALSO',
                'ordenes_compra_ids' => [$ordenA->getKey()],
            ])
            ->assertUnprocessable();

        $seguimientoId = $this->crearSeguimiento($tokenA, [$ordenA->getKey()], 'BL-CONTEXTO-VALIDO');
        $this->solicitudConToken($tokenA)
            ->postJson("/api/compras/embarques/{$seguimientoId}/eventos", [
                'empresa_id' => $empresaB->getKey(),
                'clave_idempotencia' => (string) Str::uuid(),
                'nota' => 'La empresa enviada no reemplaza el contexto autenticado.',
            ])
            ->assertUnprocessable();

        $this->solicitudConToken($tokenA)
            ->getJson('/api/compras/embarques')
            ->assertOk()
            ->assertJsonPath('seguimientos_importacion.total', 1);
        $this->assertDatabaseCount('seguimiento_importacion_eventos', 1);
    }

    public function test_revierte_toda_la_creacion_si_falla_el_evento_inicial(): void
    {
        [$empresa, $usuario] = $this->prepararAdministrador('seguimiento-rollback');
        [$orden] = $this->crearOrdenAprobada($empresa, $usuario, 'ROLLBACK');
        DB::unprepared("CREATE TRIGGER seguimiento_importacion_evento_falla BEFORE INSERT ON seguimiento_importacion_eventos BEGIN SELECT RAISE(ABORT, 'fallo de auditoria'); END");

        try {
            app(SeguimientoImportacionService::class)->crear($empresa, $usuario, [
                'clave_idempotencia' => (string) Str::uuid(),
                'referencia_transporte' => 'BL-ROLLBACK',
                'ordenes_compra_ids' => [$orden->getKey()],
            ]);
            $this->fail('La excepción del evento de auditoría debe propagarse.');
        } catch (QueryException) {
            $this->assertDatabaseCount('seguimientos_importacion', 0);
            $this->assertDatabaseCount('seguimiento_importacion_ordenes', 0);
            $this->assertDatabaseCount('seguimiento_importacion_eventos', 0);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS seguimiento_importacion_evento_falla');
        }
    }

    private function prepararAdministrador(string $nombre): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa importación '.$nombre,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $token = $usuario->createToken($nombre);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return [$empresa, $usuario, $token->plainTextToken];
    }

    private function crearOrdenAprobada(Empresa $empresa, User $usuario, string $prefijo): array
    {
        $numero = $this->secuencia++;
        $proveedor = $empresa->terceros()->create([
            'tipo_documento' => 'RUC',
            'numero_documento' => 'IMP-'.$prefijo.'-'.$numero,
            'razon_social' => 'Proveedor '.$prefijo,
            'es_proveedor' => true,
            'activo' => true,
        ]);
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => 'IMP-'.$numero,
            'descripcion' => 'Unidad de prueba',
            'simbolo' => 'und',
            'activo' => true,
        ]);
        $producto = $empresa->productos()->create([
            'unidad_medida_id' => $unidad->getKey(),
            'codigo' => 'IMP-'.$numero,
            'nombre' => 'Producto '.$prefijo,
            'tipo' => 'producto',
            'precio_venta' => '10.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);
        $almacen = $empresa->almacenes()->create([
            'codigo' => 'IMP-'.$numero,
            'nombre' => 'Almacén '.$prefijo,
            'activo' => true,
        ]);

        $compras = app(CompraService::class);
        $orden = $compras->crear($empresa, $usuario, [
            'tercero_id' => $proveedor->getKey(),
            'numero' => 'OC-IMP-'.$numero,
            'fecha' => '2026-12-21',
            'detalles' => [[
                'producto_id' => $producto->getKey(),
                'cantidad' => '5',
                'precio_unitario' => '3.50',
            ]],
        ]);
        $orden = $compras->aprobar($empresa, $usuario, (int) $orden->getKey());

        return [$orden, $proveedor, $producto, $almacen];
    }

    private function registrarRecepcionParcial(Empresa $empresa, User $usuario, $orden, $almacen)
    {
        return app(CompraService::class)->registrarRecepcion($empresa, $usuario, (int) $orden->getKey(), [
            'almacen_id' => $almacen->getKey(),
            'numero' => 'REC-IMP-'.$this->secuencia++,
            'fecha' => '2026-12-21',
            'detalles' => [[
                'detalle_id' => $orden->detalles()->firstOrFail()->getKey(),
                'cantidad' => '2',
                'costo_unitario' => '3.50',
            ]],
        ]);
    }

    private function crearSeguimiento(string $token, array $ordenes, string $referencia): int
    {
        return $this->solicitudConToken($token)
            ->postJson('/api/compras/embarques', [
                'clave_idempotencia' => (string) Str::uuid(),
                'referencia_transporte' => $referencia,
                'ordenes_compra_ids' => $ordenes,
            ])
            ->assertCreated()
            ->json('seguimiento_importacion.id');
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
