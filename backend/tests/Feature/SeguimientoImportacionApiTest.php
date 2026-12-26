<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\Producto;
use App\Models\SeguimientoImportacion;
use App\Models\User;
use App\Services\CompraService;
use App\Services\ProvisionarAdministradorInicialService;
use App\Services\SeguimientoImportacionService;
use Brick\Math\BigDecimal;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SeguimientoImportacionApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 94100000000;

    private int $secuencia = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $registrarRutas = require base_path('routes/importaciones_gastos.php');
        Route::prefix('api')->middleware('api')->group($registrarRutas);
        $registrarRutasLiquidaciones = require base_path('routes/importaciones_liquidaciones.php');
        Route::prefix('api')->middleware('api')->group($registrarRutasLiquidaciones);
    }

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

    public function test_previsualiza_costos_desde_recepciones_vinculadas_sin_escribir_movimientos(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('preview-costos-recepcion');
        [$orden, , , $almacen] = $this->crearOrdenAprobada($empresa, $usuario, 'PREVIEW-COSTOS');
        $recepcion = $this->registrarRecepcionParcial($empresa, $usuario, $orden, $almacen);
        $embarque = $this->crearSeguimiento($token, [$orden->getKey()], 'BL-PREVIEW-COSTOS');
        $this->solicitudConToken($token)
            ->postJson("/api/compras/embarques/{$embarque}/recepciones", [
                'clave_idempotencia' => (string) Str::uuid(),
                'recepcion_compra_ids' => [$recepcion->getKey()],
            ])
            ->assertCreated();

        $recepcionesAntes = DB::table('recepciones_compra')->count();
        $vinculosAntes = DB::table('seguimiento_importacion_recepciones')->count();
        $operacionesAntes = DB::table('operaciones_inventario')->count();
        $respuesta = $this->solicitudConToken($token)
            ->postJson("/api/compras/embarques/{$embarque}/costos-importacion/previsualizar", [
                'conceptos_costos' => [[
                    'tipo' => 'flete',
                    'importe' => '24.00',
                    'moneda' => 'PEN',
                    'fecha_reconocimiento' => '2026-12-21',
                    'base_distribucion' => 'cantidad',
                    'directamente_atribuible' => true,
                ]],
            ])
            ->assertOk();

        $respuesta->assertJsonPath('previsualizacion.origen.tipo', 'embarque')
            ->assertJsonPath('previsualizacion.origen.id', $embarque)
            ->assertJsonPath('previsualizacion.origen.recepciones.0.id', $recepcion->getKey())
            ->assertJsonPath('previsualizacion.origen.base_distribucion', 'cantidad')
            ->assertJsonPath('previsualizacion.origen.unidad_medida', 'und')
            ->assertJsonPath('previsualizacion.total_capitalizable_preliminar', '24.0000000000')
            ->assertJsonPath('previsualizacion.inventario_actualizado', false)
            ->assertJsonPath('previsualizacion.contabilizacion_definitiva_habilitada', false);
        $this->assertDatabaseCount('recepciones_compra', $recepcionesAntes);
        $this->assertDatabaseCount('seguimiento_importacion_recepciones', $vinculosAntes);
        $this->assertDatabaseCount('operaciones_inventario', $operacionesAntes);
        $this->assertDatabaseCount('facturas_proveedor', 0);
        $this->assertDatabaseCount('cuentas_por_pagar', 0);

        $this->solicitudConToken($token)
            ->postJson("/api/compras/embarques/{$embarque}/costos-importacion/previsualizar", [
                'empresa_id' => 999999,
                'conceptos_costos' => [[
                    'tipo' => 'flete',
                    'importe' => '24.00',
                    'moneda' => 'PEN',
                    'fecha_reconocimiento' => '2026-12-21',
                    'base_distribucion' => 'cantidad',
                    'directamente_atribuible' => true,
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['empresa_id']);
    }

    public function test_preview_de_importacion_no_revela_embarque_ajeno_y_exige_permiso_de_seguimiento(): void
    {
        [$empresaA, $usuarioA, $tokenA] = $this->prepararAdministrador('preview-costos-tenant-a');
        [$empresaB, $usuarioB, $tokenB] = $this->prepararAdministrador('preview-costos-tenant-b');
        [$ordenA] = $this->crearOrdenAprobada($empresaA, $usuarioA, 'PREVIEW-TENANT-A');
        $embarqueA = $this->crearSeguimiento($tokenA, [$ordenA->getKey()], 'BL-PREVIEW-TENANT-A');

        $costos = ['conceptos_costos' => [[
            'tipo' => 'flete',
            'importe' => '1.00',
            'moneda' => 'PEN',
            'fecha_reconocimiento' => '2026-12-21',
            'base_distribucion' => 'cantidad',
            'directamente_atribuible' => true,
        ]]];
        $this->solicitudConToken($tokenB)
            ->postJson("/api/compras/embarques/{$embarqueA}/costos-importacion/previsualizar", $costos)
            ->assertNotFound();

        $tokenSinImportaciones = $this->tokenConPermisos(
            $empresaA,
            'preview-costos-sin-importaciones',
            ['compras.ver', 'compras.facturas.ver'],
        );
        $this->solicitudConToken($tokenSinImportaciones)
            ->postJson("/api/compras/embarques/{$embarqueA}/costos-importacion/previsualizar", $costos)
            ->assertForbidden();

        $embarqueSinRecepciones = $this->crearSeguimiento($tokenA, [$ordenA->getKey()], 'BL-PREVIEW-SIN-RECEPCION');
        $this->solicitudConToken($tokenA)
            ->postJson("/api/compras/embarques/{$embarqueSinRecepciones}/costos-importacion/previsualizar", $costos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['embarque']);

        $this->assertSame(0, $this->solicitudConToken($tokenB)->getJson('/api/compras/embarques')->assertOk()->json('seguimientos_importacion.total'));
        $this->assertNotNull($usuarioB);
    }

    public function test_preview_vinculado_rechaza_bases_sin_datos_y_unidades_distintas(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('preview-costos-bases');
        [$orden, $proveedor, , $almacen] = $this->crearOrdenAprobada($empresa, $usuario, 'PREVIEW-BASE-A');
        $ordenDos = app(CompraService::class)->crear($empresa, $usuario, [
            'tercero_id' => $proveedor->getKey(),
            'numero' => 'OC-PREVIEW-BASE-DOS',
            'fecha' => '2026-12-21',
            'detalles' => [[
                'producto_id' => $this->crearProductoConUnidad($empresa, 'kg', 'PREVIEW-BASE-B')->getKey(),
                'cantidad' => '3',
                'precio_unitario' => '5.00',
            ]],
        ]);
        $ordenDos = app(CompraService::class)->aprobar($empresa, $usuario, (int) $ordenDos->getKey());
        $recepcionUno = $this->registrarRecepcionParcial($empresa, $usuario, $orden, $almacen);
        $recepcionDos = app(CompraService::class)->registrarRecepcion($empresa, $usuario, (int) $ordenDos->getKey(), [
            'almacen_id' => $almacen->getKey(),
            'numero' => 'REC-PREVIEW-BASE-DOS',
            'fecha' => '2026-12-21',
            'detalles' => [[
                'detalle_id' => $ordenDos->detalles()->firstOrFail()->getKey(),
                'cantidad' => '1',
                'costo_unitario' => '5.00',
            ]],
        ]);
        $embarque = $this->crearSeguimiento($token, [$orden->getKey(), $ordenDos->getKey()], 'BL-PREVIEW-BASES');
        $this->solicitudConToken($token)
            ->postJson("/api/compras/embarques/{$embarque}/recepciones", [
                'clave_idempotencia' => (string) Str::uuid(),
                'recepcion_compra_ids' => [$recepcionUno->getKey(), $recepcionDos->getKey()],
            ])
            ->assertCreated();

        $costoPeso = ['conceptos_costos' => [[
            'tipo' => 'flete', 'importe' => '10.00', 'moneda' => 'PEN',
            'fecha_reconocimiento' => '2026-12-21', 'base_distribucion' => 'peso', 'directamente_atribuible' => true,
        ]]];
        $this->solicitudConToken($token)
            ->postJson("/api/compras/embarques/{$embarque}/costos-importacion/previsualizar", $costoPeso)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['conceptos_costos.0.base_distribucion']);

        $costoCantidad = ['conceptos_costos' => [[
            'tipo' => 'flete', 'importe' => '10.00', 'moneda' => 'PEN',
            'fecha_reconocimiento' => '2026-12-21', 'base_distribucion' => 'cantidad', 'directamente_atribuible' => true,
        ]]];
        $this->solicitudConToken($token)
            ->postJson("/api/compras/embarques/{$embarque}/costos-importacion/previsualizar", $costoCantidad)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['conceptos_costos.0.base_distribucion']);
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

        $this->solicitudConToken($token->plainTextToken)
            ->get('/api/compras/embarques/exportar')
            ->assertForbidden();
    }

    public function test_exporta_todos_los_resultados_filtrados_sin_exponer_otra_empresa(): void
    {
        [$empresaA, $usuarioA, $tokenA] = $this->prepararAdministrador('seguimiento-export-a');
        [$empresaB, $usuarioB, $tokenB] = $this->prepararAdministrador('seguimiento-export-b');
        [$ordenA] = $this->crearOrdenAprobada($empresaA, $usuarioA, 'EXPORT-A');
        [$ordenB] = $this->crearOrdenAprobada($empresaB, $usuarioB, 'EXPORT-B');
        $primero = $this->crearSeguimiento($tokenA, [$ordenA->getKey()], 'BL-EXPORT-A-001');
        $segundo = $this->crearSeguimiento($tokenA, [$ordenA->getKey()], 'BL-EXPORT-A-002');
        $fueraDeFiltro = $this->crearSeguimiento($tokenA, [$ordenA->getKey()], 'BL-EXPORT-A-003');
        $ajeno = $this->crearSeguimiento($tokenB, [$ordenB->getKey()], 'BL-EXPORT-B-001');
        SeguimientoImportacion::query()->whereKey($fueraDeFiltro)->update(['estado_actual' => 'en_transito']);

        $this->solicitudConToken($tokenA)
            ->getJson('/api/compras/embarques?buscar=BL-EXPORT-A&estado=planificado&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('seguimientos_importacion.total', 2);

        $csv = $this->solicitudConToken($tokenA)
            ->get('/api/compras/embarques/exportar?buscar=BL-EXPORT-A&estado=planificado')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();

        $this->assertStringContainsString('BL-EXPORT-A-001', $csv);
        $this->assertStringContainsString('BL-EXPORT-A-002', $csv);
        $this->assertStringNotContainsString('BL-EXPORT-A-003', $csv);
        $this->assertStringNotContainsString('BL-EXPORT-B-001', $csv);
        $this->assertNotSame($primero, $segundo);
        $this->assertGreaterThan(0, $ajeno);
    }

    public function test_exportacion_neutraliza_formulas_y_exige_ambos_permisos(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('seguimiento-export-formula');
        [$orden] = $this->crearOrdenAprobada($empresa, $usuario, 'EXPORT-FORMULA');
        $id = $this->crearSeguimiento($token, [$orden->getKey()], 'BL-EXPORT-FORMULA');
        SeguimientoImportacion::query()->whereKey($id)->update([
            'transportista' => '=HYPERLINK("https://example.test","x")',
        ]);

        $csv = $this->solicitudConToken($token)
            ->get('/api/compras/embarques/exportar')
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);

        $sinPermisoReporte = $this->tokenConPermisos($empresa, 'solo-importaciones-export', ['compras.importaciones.ver']);
        $this->solicitudConToken($sinPermisoReporte)
            ->get('/api/compras/embarques/exportar')
            ->assertForbidden();

        $sinPermisoImportaciones = $this->tokenConPermisos($empresa, 'solo-reportes-export', ['reportes.exportar']);
        $this->solicitudConToken($sinPermisoImportaciones)
            ->get('/api/compras/embarques/exportar')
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

    public function test_registra_gasto_referencial_y_fija_distribucion_por_cantidad_con_idempotencia(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('gasto-preliminar');
        [$orden, , , $almacen] = $this->crearOrdenAprobada($empresa, $usuario, 'GASTO');
        $recepcionA = $this->registrarRecepcionParcial($empresa, $usuario, $orden, $almacen);
        $recepcionB = $this->registrarRecepcionParcial($empresa, $usuario, $orden, $almacen);
        $embarque = $this->crearSeguimiento($token, [$orden->getKey()], 'BL-GASTO-PRELIMINAR');
        $this->solicitudConToken($token)
            ->postJson("/api/compras/embarques/{$embarque}/recepciones", [
                'clave_idempotencia' => (string) Str::uuid(),
                'recepcion_compra_ids' => [$recepcionA->getKey(), $recepcionB->getKey()],
            ])
            ->assertCreated();

        $datos = [
            'clave_idempotencia' => 'e2a4ff31-6a9e-41c1-9329-a3a1183d2a18',
            'concepto' => 'Cotización de flete internacional',
            'referencia_documental' => 'COT-FLETE-778',
            'fecha_referencia' => '2026-12-22',
            'moneda' => 'USD',
            'importe_referencial' => '10.01',
        ];
        $ruta = "/api/compras/embarques/{$embarque}/gastos-preliminares";
        $respuestaInicial = $this->solicitudConToken($token)->postJson($ruta, $datos)
            ->assertCreated()
            ->assertJsonPath('gasto_importacion_preliminar.estado', 'preliminar_no_contabilizado')
            ->assertJsonPath('gasto_importacion_preliminar.cuenta_por_pagar_creada', false)
            ->assertJsonPath('gasto_importacion_preliminar.inventario_actualizado', false)
            ->assertJsonPath('gasto_importacion_preliminar.asiento_generado', false)
            ->assertJsonPath('gasto_importacion_preliminar.base_distribucion', 'cantidad');
        $primero = $respuestaInicial->json('gasto_importacion_preliminar');
        $this->assertCount(2, $primero['distribuciones']);

        $this->solicitudConToken($token)->postJson($ruta, $datos)
            ->assertOk()
            ->assertJsonPath('gasto_importacion_preliminar.id', $primero['id']);
        $this->solicitudConToken($token)->postJson($ruta, [...$datos, 'importe_referencial' => '10.02'])
            ->assertStatus(409);
        $this->assertDatabaseCount('gasto_importacion_distribuciones_preliminares', 2);

        $listado = $this->solicitudConToken($token)->getJson($ruta.'?por_pagina=1')
            ->assertOk()
            ->assertJsonPath('gastos_importacion_preliminares.total', 1)
            ->assertJsonPath('gastos_importacion_preliminares.data.0.usuario.id', $usuario->getKey())
            ->json('gastos_importacion_preliminares.data.0');
        $this->assertCount(2, $listado['distribuciones']);
        $this->assertSame('2.0000', $listado['distribuciones'][0]['base_cantidad']);
        $this->assertSame('5.00', $listado['distribuciones'][0]['importe_referencial_distribuido']);
        $this->assertSame('5.01', $listado['distribuciones'][1]['importe_referencial_distribuido']);
        $totalDistribuido = array_reduce(
            $listado['distribuciones'],
            static fn (BigDecimal $total, array $fila): BigDecimal => $total->plus($fila['importe_referencial_distribuido']),
            BigDecimal::zero()->toScale(2),
        );
        $this->assertTrue($totalDistribuido->isEqualTo('10.01'));
        $this->assertDatabaseCount('gastos_importacion_preliminares', 1);
        $this->assertDatabaseCount('gasto_importacion_distribuciones_preliminares', 2);
    }

    public function test_gasto_preliminar_distribuye_por_valor_de_recepcion_con_snapshot_y_redondeo(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('gasto-valor');
        [$ordenA, $proveedor, , $almacen] = $this->crearOrdenAprobada($empresa, $usuario, 'GASTO-VALOR-A');
        $unidadB = $empresa->unidadesMedida()->create([
            'codigo' => 'IMP-VALOR-B',
            'descripcion' => 'Caja importada',
            'simbolo' => 'cja',
            'activo' => true,
        ]);
        $productoB = $empresa->productos()->create([
            'unidad_medida_id' => $unidadB->getKey(),
            'codigo' => 'IMP-VALOR-B',
            'nombre' => 'Producto de mayor valor',
            'tipo' => 'producto',
            'precio_venta' => '10.00',
            'controla_existencias' => true,
            'activo' => true,
        ]);
        $ordenB = app(CompraService::class)->crear($empresa, $usuario, [
            'tercero_id' => $proveedor->getKey(),
            'numero' => 'OC-IMP-VALOR-B',
            'fecha' => '2026-12-21',
            'detalles' => [[
                'producto_id' => $productoB->getKey(),
                'cantidad' => '2',
                'precio_unitario' => '10.50',
            ]],
        ]);
        $ordenB = app(CompraService::class)->aprobar($empresa, $usuario, (int) $ordenB->getKey());

        $recepcionA = $this->registrarRecepcionParcial($empresa, $usuario, $ordenA, $almacen);
        $recepcionB = app(CompraService::class)->registrarRecepcion($empresa, $usuario, (int) $ordenB->getKey(), [
            'almacen_id' => $almacen->getKey(),
            'numero' => 'REC-IMP-VALOR-B',
            'fecha' => '2026-12-21',
            'detalles' => [[
                'detalle_id' => $ordenB->detalles()->firstOrFail()->getKey(),
                'cantidad' => '2',
                'costo_unitario' => '10.50',
            ]],
        ]);
        $embarque = $this->crearSeguimiento($token, [$ordenA->getKey(), $ordenB->getKey()], 'BL-GASTO-VALOR');
        $this->solicitudConToken($token)->postJson("/api/compras/embarques/{$embarque}/recepciones", [
            'clave_idempotencia' => (string) Str::uuid(),
            'recepcion_compra_ids' => [$recepcionA->getKey(), $recepcionB->getKey()],
        ])->assertCreated();

        $ruta = "/api/compras/embarques/{$embarque}/gastos-preliminares";
        $datos = [
            'clave_idempotencia' => 'e2a4ff31-6a9e-41c1-9329-a3a1183d2a19',
            'concepto' => 'Seguro internacional',
            'fecha_referencia' => '2026-12-22',
            'moneda' => 'USD',
            'importe_referencial' => '10.01',
            'base_distribucion' => 'valor',
        ];

        $gasto = $this->solicitudConToken($token)->postJson($ruta, $datos)
            ->assertCreated()
            ->assertJsonPath('gasto_importacion_preliminar.base_distribucion', 'valor')
            ->assertJsonPath('gasto_importacion_preliminar.base_valor_moneda', $ordenA->moneda)
            ->assertJsonPath('gasto_importacion_preliminar.costo_capitalizado', false)
            ->assertJsonPath('gasto_importacion_preliminar.asiento_generado', false)
            ->json('gasto_importacion_preliminar');

        $this->assertCount(2, $gasto['distribuciones']);
        $this->assertSame('7.0000000000', $gasto['distribuciones'][0]['base_valor_referencial']);
        $this->assertSame('21.0000000000', $gasto['distribuciones'][1]['base_valor_referencial']);
        $this->assertSame('2.50', $gasto['distribuciones'][0]['importe_referencial_distribuido']);
        $this->assertSame('7.51', $gasto['distribuciones'][1]['importe_referencial_distribuido']);

        $this->solicitudConToken($token)->postJson($ruta, $datos)
            ->assertOk()
            ->assertJsonPath('gasto_importacion_preliminar.id', $gasto['id']);
        $this->solicitudConToken($token)->postJson($ruta, [...$datos, 'base_distribucion' => 'cantidad'])
            ->assertStatus(409);
        $this->solicitudConToken($token)->postJson($ruta, [...$datos, 'base_distribucion' => 'peso', 'clave_idempotencia' => (string) Str::uuid()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['base_distribucion']);

        $this->assertDatabaseCount('gastos_importacion_preliminares', 1);
        $this->assertDatabaseCount('gasto_importacion_distribuciones_preliminares', 2);
    }

    public function test_gasto_preliminar_distribuye_por_peso_con_snapshot_y_idempotencia(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('gasto-peso');
        [$ordenA, $proveedor, $productoA, $almacen] = $this->crearOrdenAprobada($empresa, $usuario, 'GASTO-PESO-A');
        $productoA->forceFill(['peso_unitario_kg' => '2.500000'])->save();
        $recepcionA = $this->registrarRecepcionParcial($empresa, $usuario, $ordenA, $almacen);

        $productoB = $this->crearProductoConUnidad($empresa, 'und', 'GASTO-PESO-B');
        $productoB->forceFill(['peso_unitario_kg' => '1.000000'])->save();
        $ordenB = app(CompraService::class)->crear($empresa, $usuario, [
            'tercero_id' => $proveedor->getKey(),
            'numero' => 'OC-GASTO-PESO-B',
            'fecha' => '2026-12-21',
            'detalles' => [[
                'producto_id' => $productoB->getKey(),
                'cantidad' => '3',
                'precio_unitario' => '3.50',
            ]],
        ]);
        $ordenB = app(CompraService::class)->aprobar($empresa, $usuario, (int) $ordenB->getKey());
        $recepcionB = app(CompraService::class)->registrarRecepcion($empresa, $usuario, (int) $ordenB->getKey(), [
            'almacen_id' => $almacen->getKey(),
            'numero' => 'REC-GASTO-PESO-B',
            'fecha' => '2026-12-21',
            'detalles' => [[
                'detalle_id' => $ordenB->detalles()->firstOrFail()->getKey(),
                'cantidad' => '3',
                'costo_unitario' => '3.50',
            ]],
        ]);
        $embarque = $this->crearSeguimiento($token, [$ordenA->getKey(), $ordenB->getKey()], 'BL-GASTO-PESO');
        $this->solicitudConToken($token)->postJson("/api/compras/embarques/{$embarque}/recepciones", [
            'clave_idempotencia' => (string) Str::uuid(),
            'recepcion_compra_ids' => [$recepcionA->getKey(), $recepcionB->getKey()],
        ])->assertCreated();

        $ruta = "/api/compras/embarques/{$embarque}/gastos-preliminares";
        $datos = [
            'clave_idempotencia' => 'e2a4ff31-6a9e-41c1-9329-a3a1183d2a20',
            'concepto' => 'Flete distribuido por peso',
            'fecha_referencia' => '2026-12-22',
            'moneda' => 'USD',
            'importe_referencial' => '10.01',
            'base_distribucion' => 'peso',
        ];

        $gasto = $this->solicitudConToken($token)->postJson($ruta, $datos)
            ->assertCreated()
            ->assertJsonPath('gasto_importacion_preliminar.unidad_base_distribucion', 'kg')
            ->assertJsonPath('gasto_importacion_preliminar.costo_capitalizado', false)
            ->assertJsonPath('gasto_importacion_preliminar.cuenta_por_pagar_creada', false)
            ->assertJsonPath('gasto_importacion_preliminar.inventario_actualizado', false)
            ->assertJsonPath('gasto_importacion_preliminar.asiento_generado', false)
            ->json('gasto_importacion_preliminar');

        $this->assertCount(2, $gasto['distribuciones']);
        $this->assertSame('5.000000000000', $gasto['distribuciones'][0]['base_peso_kg']);
        $this->assertSame('3.000000000000', $gasto['distribuciones'][1]['base_peso_kg']);
        $this->assertSame('kg', $gasto['distribuciones'][0]['unidad_base_distribucion']);
        $this->assertSame('6.25', $gasto['distribuciones'][0]['importe_referencial_distribuido']);
        $this->assertSame('3.76', $gasto['distribuciones'][1]['importe_referencial_distribuido']);
        $this->solicitudConToken($token)->postJson($ruta, $datos)
            ->assertOk()
            ->assertJsonPath('gasto_importacion_preliminar.id', $gasto['id']);
        $this->solicitudConToken($token)->postJson($ruta, [...$datos, 'base_distribucion' => 'volumen'])
            ->assertStatus(409);
        $this->assertDatabaseCount('gastos_importacion_preliminares', 1);
        $this->assertDatabaseCount('gasto_importacion_distribuciones_preliminares', 2);
    }

    public function test_gasto_preliminar_distribuye_por_volumen_con_unidad_canonica(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('gasto-volumen');
        [$orden, , $producto, $almacen] = $this->crearOrdenAprobada($empresa, $usuario, 'GASTO-VOLUMEN');
        $producto->forceFill(['volumen_unitario_m3' => '0.125000'])->save();
        $recepcion = $this->registrarRecepcionParcial($empresa, $usuario, $orden, $almacen);
        $embarque = $this->crearSeguimiento($token, [$orden->getKey()], 'BL-GASTO-VOLUMEN');
        $this->solicitudConToken($token)->postJson("/api/compras/embarques/{$embarque}/recepciones", [
            'clave_idempotencia' => (string) Str::uuid(),
            'recepcion_compra_ids' => [$recepcion->getKey()],
        ])->assertCreated();

        $gasto = $this->solicitudConToken($token)->postJson("/api/compras/embarques/{$embarque}/gastos-preliminares", [
            'clave_idempotencia' => (string) Str::uuid(),
            'concepto' => 'Seguro distribuido por volumen',
            'fecha_referencia' => '2026-12-22',
            'moneda' => 'USD',
            'importe_referencial' => '5.00',
            'base_distribucion' => 'volumen',
        ])->assertCreated()
            ->assertJsonPath('gasto_importacion_preliminar.unidad_base_distribucion', 'm³')
            ->json('gasto_importacion_preliminar');

        $this->assertSame('0.250000000000', $gasto['distribuciones'][0]['base_volumen_m3']);
        $this->assertSame('m³', $gasto['distribuciones'][0]['unidad_base_distribucion']);
        $this->assertSame('5.00', $gasto['distribuciones'][0]['importe_referencial_distribuido']);
        $this->assertNull($gasto['distribuciones'][0]['base_peso_kg']);
    }

    public function test_gasto_preliminar_identifica_mediciones_fisicas_ausentes_y_no_persiste(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('gasto-medicion-ausente');
        [$orden, , $producto, $almacen] = $this->crearOrdenAprobada($empresa, $usuario, 'GASTO-SIN-MEDIDA');
        $recepcion = $this->registrarRecepcionParcial($empresa, $usuario, $orden, $almacen);
        $embarque = $this->crearSeguimiento($token, [$orden->getKey()], 'BL-GASTO-SIN-MEDIDA');
        $this->solicitudConToken($token)->postJson("/api/compras/embarques/{$embarque}/recepciones", [
            'clave_idempotencia' => (string) Str::uuid(),
            'recepcion_compra_ids' => [$recepcion->getKey()],
        ])->assertCreated();

        foreach ([['peso', 'peso_unitario_kg'], ['volumen', 'volumen_unitario_m3']] as [$base, $atributo]) {
            $this->solicitudConToken($token)->postJson("/api/compras/embarques/{$embarque}/gastos-preliminares", [
                'clave_idempotencia' => (string) Str::uuid(),
                'concepto' => 'Distribución física sin dato',
                'fecha_referencia' => '2026-12-22',
                'moneda' => 'USD',
                'importe_referencial' => '5.00',
                'base_distribucion' => $base,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors(['base_distribucion'])
                ->assertJsonPath('errors.base_distribucion.0', "El producto {$producto->codigo} · {$producto->nombre} no tiene {$atributo} configurado; registra el valor explícito en el catálogo antes de distribuir.");
        }

        $producto->forceFill(['peso_unitario_kg' => '0.000000'])->save();
        $this->solicitudConToken($token)->postJson("/api/compras/embarques/{$embarque}/gastos-preliminares", [
            'clave_idempotencia' => (string) Str::uuid(),
            'concepto' => 'Distribución con base nula',
            'fecha_referencia' => '2026-12-22',
            'moneda' => 'USD',
            'importe_referencial' => '5.00',
            'base_distribucion' => 'peso',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['base_distribucion'])
            ->assertJsonPath('errors.base_distribucion.0', 'La suma de la base de peso (kg) recibida debe ser mayor que cero.');

        $this->assertDatabaseCount('gastos_importacion_preliminares', 0);
        $this->assertDatabaseCount('gasto_importacion_distribuciones_preliminares', 0);
    }

    public function test_gasto_preliminar_no_permite_acceso_cruzado_entre_empresas(): void
    {
        [$empresaA, $usuarioA, $tokenA] = $this->prepararAdministrador('gasto-tenant-a');
        [$ordenA, , , $almacenA] = $this->crearOrdenAprobada($empresaA, $usuarioA, 'GASTO-TENANT-A');
        $recepcionA = $this->registrarRecepcionParcial($empresaA, $usuarioA, $ordenA, $almacenA);
        $embarqueA = $this->crearSeguimiento($tokenA, [$ordenA->getKey()], 'BL-GASTO-TENANT-A');
        $this->solicitudConToken($tokenA)->postJson("/api/compras/embarques/{$embarqueA}/recepciones", [
            'clave_idempotencia' => (string) Str::uuid(),
            'recepcion_compra_ids' => [$recepcionA->getKey()],
        ])->assertCreated();

        [$empresaB, , $tokenB] = $this->prepararAdministrador('gasto-tenant-b');
        $this->solicitudConToken($tokenB)->postJson("/api/compras/embarques/{$embarqueA}/gastos-preliminares", [
            'clave_idempotencia' => (string) Str::uuid(),
            'concepto' => 'No debe cruzar empresa',
            'fecha_referencia' => '2026-12-22',
            'moneda' => 'USD',
            'importe_referencial' => '5.00',
            'base_distribucion' => 'peso',
        ])->assertNotFound();

        $this->assertNotSame($empresaA->getKey(), $empresaB->getKey());
        $this->assertDatabaseCount('gastos_importacion_preliminares', 0);
        $this->assertDatabaseCount('gasto_importacion_distribuciones_preliminares', 0);
    }

    public function test_liquidacion_importacion_versiona_snapshot_y_explica_costos_no_distribuidos(): void
    {
        [$empresa, $usuario, $token] = $this->prepararAdministrador('liquidacion-preliminar');
        [$orden, , , $almacen] = $this->crearOrdenAprobada($empresa, $usuario, 'LIQ-PRELIMINAR');
        $recepcion = $this->registrarRecepcionParcial($empresa, $usuario, $orden, $almacen);
        $embarque = $this->crearSeguimiento($token, [$orden->getKey()], 'BL-LIQ-PRELIMINAR');
        $this->solicitudConToken($token)->postJson("/api/compras/embarques/{$embarque}/recepciones", [
            'clave_idempotencia' => (string) Str::uuid(),
            'recepcion_compra_ids' => [$recepcion->getKey()],
        ])->assertCreated();

        $rutaGastos = "/api/compras/embarques/{$embarque}/gastos-preliminares";
        $this->solicitudConToken($token)->postJson($rutaGastos, [
            'clave_idempotencia' => (string) Str::uuid(),
            'concepto' => 'Seguro distribuido',
            'fecha_referencia' => '2026-12-22',
            'moneda' => 'USD',
            'importe_referencial' => '10.01',
        ])->assertCreated();
        DB::table('gastos_importacion_preliminares')->insert([
            'empresa_id' => $empresa->getKey(),
            'seguimiento_importacion_id' => $embarque,
            'usuario_id' => $usuario->getKey(),
            'concepto' => 'Tasa documental sin base distribuible',
            'referencia_documental' => 'DOC-PENDIENTE',
            'fecha_referencia' => '2026-12-22',
            'moneda' => 'USD',
            'importe_referencial' => '15.00',
            'base_distribucion' => 'cantidad',
            'base_valor_moneda' => null,
            'clave_idempotencia' => (string) Str::uuid(),
            'solicitud_hash' => hash('sha256', 'expense-without-distribution'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ruta = "/api/compras/embarques/{$embarque}/liquidaciones-preliminares";
        $clave = (string) Str::uuid();
        $primera = $this->solicitudConToken($token)->postJson($ruta.'/simular', ['clave_idempotencia' => $clave])
            ->assertCreated()
            ->assertJsonPath('liquidacion_importacion_preliminar.version', 1)
            ->assertJsonPath('liquidacion_importacion_preliminar.estado', 'incompleta')
            ->assertJsonPath('liquidacion_importacion_preliminar.capitalizacion_inventario_habilitada', false)
            ->assertJsonPath('liquidacion_importacion_preliminar.cuenta_por_pagar_creada', false)
            ->assertJsonPath('liquidacion_importacion_preliminar.asiento_generado', false)
            ->json('liquidacion_importacion_preliminar');
        $this->assertSame('25.01', $primera['simulacion']['monedas_separadas'][0]['importe_referencial']);
        $this->assertSame('10.01', $primera['simulacion']['monedas_separadas'][0]['importe_distribuido']);
        $this->assertSame('15.00', $primera['simulacion']['monedas_separadas'][0]['importe_no_distribuido']);
        $this->assertSame('sin_distribucion', $primera['simulacion']['gastos_snapshot'][1]['estado_distribucion']);
        $this->assertSame('10.01', $primera['simulacion']['lineas_recepcion_snapshot'][0]['costos_referenciales_por_moneda']['USD']);

        $this->solicitudConToken($token)->postJson($ruta.'/simular', ['clave_idempotencia' => $clave])
            ->assertOk()
            ->assertJsonPath('liquidacion_importacion_preliminar.id', $primera['id'])
            ->assertJsonPath('liquidacion_importacion_preliminar.version', 1);

        $this->solicitudConToken($token)->postJson($rutaGastos, [
            'clave_idempotencia' => (string) Str::uuid(),
            'concepto' => 'Flete adicional',
            'fecha_referencia' => '2026-12-23',
            'moneda' => 'USD',
            'importe_referencial' => '1.00',
        ])->assertCreated();
        $this->solicitudConToken($token)->postJson($ruta.'/simular', ['clave_idempotencia' => $clave])
            ->assertStatus(409);
        $segunda = $this->solicitudConToken($token)->postJson($ruta.'/simular', ['clave_idempotencia' => (string) Str::uuid()])
            ->assertCreated()
            ->assertJsonPath('liquidacion_importacion_preliminar.version', 2)
            ->json('liquidacion_importacion_preliminar');
        $this->assertSame('26.01', $segunda['simulacion']['monedas_separadas'][0]['importe_referencial']);
        $this->assertSame('15.00', $segunda['simulacion']['monedas_separadas'][0]['importe_no_distribuido']);

        $this->solicitudConToken($token)->getJson($ruta.'?por_pagina=1')
            ->assertOk()
            ->assertJsonPath('liquidaciones_importacion_preliminares.total', 2)
            ->assertJsonPath('liquidaciones_importacion_preliminares.data.0.version', 2);
        $this->solicitudConToken($token)->getJson($ruta.'/'.$primera['id'])
            ->assertOk()
            ->assertJsonPath('liquidacion_importacion_preliminar.version', 1);
        $tokenConsulta = $this->tokenConPermisos($empresa, 'lector-liquidacion-importacion', ['compras.importaciones.ver']);
        $this->solicitudConToken($tokenConsulta)->getJson($ruta)->assertOk();
        $this->solicitudConToken($tokenConsulta)->postJson($ruta.'/simular', ['clave_idempotencia' => (string) Str::uuid()])
            ->assertForbidden();

        [$otraEmpresa, , $tokenOtraEmpresa] = $this->prepararAdministrador('liquidacion-preliminar-otra-empresa');
        $this->solicitudConToken($tokenOtraEmpresa)->getJson($ruta.'/'.$primera['id'])->assertNotFound();
        $this->solicitudConToken($token)->postJson($ruta.'/simular', [
            'clave_idempotencia' => (string) Str::uuid(),
            'empresa_id' => $otraEmpresa->getKey(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->assertDatabaseCount('liquidaciones_importacion_preliminares', 2);
    }

    public function test_resumen_de_gastos_separa_monedas_exporta_y_respeta_el_aislamiento(): void
    {
        [$empresaA, $usuarioA, $tokenA] = $this->prepararAdministrador('resumen-gastos-a');
        [$orden, , , $almacen] = $this->crearOrdenAprobada($empresaA, $usuarioA, 'RESUMEN-GASTOS');
        $recepcionA = $this->registrarRecepcionParcial($empresaA, $usuarioA, $orden, $almacen);
        $recepcionB = $this->registrarRecepcionParcial($empresaA, $usuarioA, $orden, $almacen);
        $embarqueA = $this->crearSeguimiento($tokenA, [$orden->getKey()], 'BL-RESUMEN-GASTOS');
        $rutaRecepciones = "/api/compras/embarques/{$embarqueA}/recepciones";
        $this->solicitudConToken($tokenA)->postJson($rutaRecepciones, [
            'clave_idempotencia' => (string) Str::uuid(),
            'recepcion_compra_ids' => [$recepcionA->getKey(), $recepcionB->getKey()],
        ])->assertCreated();

        $ruta = "/api/compras/embarques/{$embarqueA}/gastos-preliminares";
        foreach ([['USD', '10.01'], ['PEN', '7.09']] as [$moneda, $importe]) {
            $this->solicitudConToken($tokenA)->postJson($ruta, [
                'clave_idempotencia' => (string) Str::uuid(), 'concepto' => 'Referencia '.$moneda,
                'fecha_referencia' => '2026-12-22', 'moneda' => $moneda, 'importe_referencial' => $importe,
            ])->assertCreated();
        }

        $resumen = $this->solicitudConToken($tokenA)->getJson($ruta.'/resumen')
            ->assertOk()
            ->assertJsonPath('resumen_gastos_importacion_preliminares.seguimiento_importacion_id', $embarqueA)
            ->assertJsonPath('resumen_gastos_importacion_preliminares.conversion_moneda', false)
            ->assertJsonPath('resumen_gastos_importacion_preliminares.costo_capitalizado', false)
            ->json('resumen_gastos_importacion_preliminares');
        $monedas = collect($resumen['monedas'])->keyBy('moneda');
        $this->assertCount(2, $monedas);
        $this->assertSame('10.01', $monedas['USD']['importe_referencial']);
        $this->assertSame('10.01', $monedas['USD']['importe_distribuido']);
        $this->assertSame('0.00', $monedas['USD']['diferencia_referencial']);
        $this->assertTrue($monedas['USD']['distribucion_completa']);
        $this->assertSame(2, $monedas['USD']['cantidad_recepciones']);
        $this->assertSame('7.09', $monedas['PEN']['importe_referencial']);
        $this->assertSame('7.09', $monedas['PEN']['importe_distribuido']);

        $csv = $this->solicitudConToken($tokenA)->get($ruta.'/resumen/exportar')
            ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();
        $this->assertStringContainsString("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('USD', $csv);
        $this->assertStringContainsString('PEN', $csv);
        $this->assertStringContainsString('10.01', $csv);
        $this->assertStringContainsString('7.09', $csv);

        [$empresaB, , $tokenB] = $this->prepararAdministrador('resumen-gastos-b');
        $this->solicitudConToken($tokenB)->getJson($ruta.'/resumen')->assertNotFound();
        $tokenConsulta = $this->tokenConPermisos($empresaA, 'lector-resumen-importacion', ['compras.importaciones.ver']);
        $this->solicitudConToken($tokenConsulta)->get($ruta.'/resumen/exportar')->assertForbidden();
        $this->solicitudConToken($tokenA)->getJson($ruta.'/resumen?empresa_id='.$empresaB->getKey())->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        Auth::forgetGuards();
        $this->flushHeaders()->getJson($ruta.'/resumen')->assertUnauthorized();
    }

    public function test_gasto_preliminar_no_cruza_empresa_no_acepta_contexto_del_cliente_y_exige_recepciones(): void
    {
        [$empresaA, $usuarioA, $tokenA] = $this->prepararAdministrador('gasto-islamiento-a');
        [$empresaB, $usuarioB, $tokenB] = $this->prepararAdministrador('gasto-islamiento-b');
        [$ordenA] = $this->crearOrdenAprobada($empresaA, $usuarioA, 'GASTO-A');
        $embarqueA = $this->crearSeguimiento($tokenA, [$ordenA->getKey()], 'BL-GASTO-A');
        $rutaA = "/api/compras/embarques/{$embarqueA}/gastos-preliminares";
        $datos = [
            'clave_idempotencia' => (string) Str::uuid(),
            'concepto' => 'Referencia operativa',
            'fecha_referencia' => '2026-12-22',
            'moneda' => 'PEN',
            'importe_referencial' => '25.00',
        ];

        $this->solicitudConToken($tokenA)->postJson($rutaA, $datos)->assertUnprocessable();
        $this->solicitudConToken($tokenA)->postJson($rutaA, $datos + ['empresa_id' => $empresaB->getKey()])
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($tokenB)->getJson($rutaA)->assertNotFound();
        $this->solicitudConToken($tokenB)->postJson($rutaA, $datos)->assertNotFound();
        $tokenConsulta = $this->tokenConPermisos($empresaA, 'consulta-gasto-preliminar', ['compras.importaciones.ver']);
        $this->solicitudConToken($tokenConsulta)->getJson($rutaA)->assertOk();
        $this->solicitudConToken($tokenConsulta)->postJson($rutaA, $datos)->assertForbidden();
        $this->assertDatabaseCount('gastos_importacion_preliminares', 0);
        $this->assertDatabaseCount('gasto_importacion_distribuciones_preliminares', 0);
    }

    public function test_gastos_importacion_preliminares_requieren_autenticacion(): void
    {
        $this->getJson('/api/compras/embarques/1/gastos-preliminares')->assertUnauthorized();
        $this->getJson('/api/compras/embarques/1/documentos')->assertUnauthorized();
        $this->postJson('/api/compras/embarques/1/gastos-preliminares', [])->assertUnauthorized();
        $this->postJson('/api/compras/embarques/1/documentos', [])->assertUnauthorized();
        $this->getJson('/api/compras/embarques/1/liquidaciones-preliminares')->assertUnauthorized();
        $this->postJson('/api/compras/embarques/1/liquidaciones-preliminares/simular', [])->assertUnauthorized();
        $this->getJson('/api/compras/embarques/1/gastos-preliminares/1/documentos')->assertUnauthorized();
        $this->postJson('/api/compras/embarques/1/gastos-preliminares/1/documentos', [])->assertUnauthorized();
    }

    public function test_documentos_de_gasto_se_guardan_privados_se_listan_descargan_y_se_deduplican(): void
    {
        Storage::fake('local');
        [$empresa, $usuario, $token] = $this->prepararAdministrador('documentos-gasto-importacion');
        [$orden, , , $almacen] = $this->crearOrdenAprobada($empresa, $usuario, 'DOCUMENTOS-GASTO');
        $recepcion = $this->registrarRecepcionParcial($empresa, $usuario, $orden, $almacen);
        $embarque = $this->crearSeguimiento($token, [$orden->getKey()], 'BL-DOCUMENTOS-GASTO');
        $this->solicitudConToken($token)->postJson("/api/compras/embarques/{$embarque}/recepciones", [
            'clave_idempotencia' => (string) Str::uuid(),
            'recepcion_compra_ids' => [$recepcion->getKey()],
        ])->assertCreated();
        $gasto = $this->solicitudConToken($token)->postJson("/api/compras/embarques/{$embarque}/gastos-preliminares", [
            'clave_idempotencia' => (string) Str::uuid(),
            'concepto' => 'Flete documental',
            'fecha_referencia' => '2026-12-24',
            'moneda' => 'USD',
            'importe_referencial' => '10.00',
        ])->assertCreated()->json('gasto_importacion_preliminar.id');
        $ruta = "/api/compras/embarques/{$embarque}/gastos-preliminares/{$gasto}/documentos";
        $archivo = UploadedFile::fake()->createWithContent('factura-flete.pdf', "%PDF-1.4\ncontenido ficticio\n%%EOF");

        $carga = $this->solicitudConToken($token)->post($ruta, ['archivo' => $archivo])
            ->assertCreated()
            ->assertJsonPath('documento.nombre_original', 'factura-flete.pdf')
            ->assertJsonPath('documento.tipo_mime', 'application/pdf');
        $documentoId = $carga->json('documento.id');
        $this->assertArrayNotHasKey('ruta_privada', $carga->json('documento'));
        $this->assertArrayNotHasKey('sha256', $carga->json('documento'));
        $this->assertCount(1, Storage::disk('local')->allFiles('documentos-importacion'));

        $this->solicitudConToken($token)->getJson($ruta)
            ->assertOk()
            ->assertJsonPath('documentos.total', 1)
            ->assertJsonPath('documentos.data.0.id', $documentoId);
        $this->solicitudConToken($token)->get($ruta."/{$documentoId}/descargar")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
        $rutaPrivada = Storage::disk('local')->allFiles('documentos-importacion')[0];
        $this->assertSame("%PDF-1.4\ncontenido ficticio\n%%EOF", Storage::disk('local')->get($rutaPrivada));

        $repetido = $this->solicitudConToken($token)->post($ruta, [
            'archivo' => UploadedFile::fake()->createWithContent('otro-nombre.pdf', "%PDF-1.4\ncontenido ficticio\n%%EOF"),
        ])->assertOk()->assertJsonPath('repetido', true);
        $this->assertSame($documentoId, $repetido->json('documento.id'));
        $this->assertDatabaseCount('documentos_gastos_importacion_preliminares', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('documentos-importacion'));
    }

    public function test_documentos_de_gasto_aislan_empresas_requieren_permiso_y_rechazan_archivos_fuera_de_lista(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA, $tokenA] = $this->prepararAdministrador('documentos-gasto-tenant-a');
        [$empresaB, $usuarioB, $tokenB] = $this->prepararAdministrador('documentos-gasto-tenant-b');
        [$ordenA, , , $almacenA] = $this->crearOrdenAprobada($empresaA, $usuarioA, 'DOCUMENTOS-TENANT-A');
        [$ordenB, , , $almacenB] = $this->crearOrdenAprobada($empresaB, $usuarioB, 'DOCUMENTOS-TENANT-B');
        $recepcionA = $this->registrarRecepcionParcial($empresaA, $usuarioA, $ordenA, $almacenA);
        $recepcionB = $this->registrarRecepcionParcial($empresaB, $usuarioB, $ordenB, $almacenB);
        $embarqueA = $this->crearSeguimiento($tokenA, [$ordenA->getKey()], 'BL-DOCUMENTOS-TENANT-A');
        $embarqueB = $this->crearSeguimiento($tokenB, [$ordenB->getKey()], 'BL-DOCUMENTOS-TENANT-B');
        foreach ([[$tokenA, $embarqueA, $recepcionA], [$tokenB, $embarqueB, $recepcionB]] as [$token, $embarque, $recepcion]) {
            $this->solicitudConToken($token)->postJson("/api/compras/embarques/{$embarque}/recepciones", [
                'clave_idempotencia' => (string) Str::uuid(), 'recepcion_compra_ids' => [$recepcion->getKey()],
            ])->assertCreated();
        }
        $gastoA = $this->solicitudConToken($tokenA)->postJson("/api/compras/embarques/{$embarqueA}/gastos-preliminares", [
            'clave_idempotencia' => (string) Str::uuid(), 'concepto' => 'Gasto A', 'fecha_referencia' => '2026-12-24', 'moneda' => 'PEN', 'importe_referencial' => '5.00',
        ])->assertCreated()->json('gasto_importacion_preliminar.id');
        $gastoB = $this->solicitudConToken($tokenB)->postJson("/api/compras/embarques/{$embarqueB}/gastos-preliminares", [
            'clave_idempotencia' => (string) Str::uuid(), 'concepto' => 'Gasto B', 'fecha_referencia' => '2026-12-24', 'moneda' => 'PEN', 'importe_referencial' => '5.00',
        ])->assertCreated()->json('gasto_importacion_preliminar.id');
        $rutaA = "/api/compras/embarques/{$embarqueA}/gastos-preliminares/{$gastoA}/documentos";
        $documentoA = $this->solicitudConToken($tokenA)->post($rutaA, [
            'archivo' => UploadedFile::fake()->createWithContent('privado.pdf', "%PDF-1.4\ncontenido\n%%EOF"),
        ])->assertCreated()->json('documento.id');

        $this->solicitudConToken($tokenB)->getJson($rutaA)->assertNotFound();
        $this->solicitudConToken($tokenB)->get($rutaA."/{$documentoA}/descargar")->assertNotFound();
        $this->solicitudConToken($tokenA)->withHeader('Accept', 'application/json')->post($rutaA, [
            'empresa_id' => $empresaB->getKey(), 'archivo' => UploadedFile::fake()->createWithContent('rechazado.pdf', "%PDF-1.4\ncontenido\n%%EOF"),
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($tokenA)->withHeader('Accept', 'application/json')->post($rutaA, [
            'archivo' => UploadedFile::fake()->createWithContent('ejecutable.html', '<script>alert(1)</script>'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['archivo']);
        $this->solicitudConToken($tokenA)->withHeader('Accept', 'application/json')->post($rutaA, [
            'archivo' => UploadedFile::fake()->create('demasiado-grande.pdf', 10241, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['archivo']);
        $lector = $this->tokenConPermisos($empresaA, 'lector-documentos-importacion', ['compras.importaciones.ver']);
        $this->solicitudConToken($lector)->post($rutaA, [
            'archivo' => UploadedFile::fake()->createWithContent('sin-permiso.pdf', "%PDF-1.4\ncontenido\n%%EOF"),
        ])->assertForbidden();
        $this->solicitudConToken($tokenA)->getJson("/api/compras/embarques/{$embarqueA}/gastos-preliminares/{$gastoB}/documentos")->assertNotFound();
        $this->assertDatabaseCount('documentos_gastos_importacion_preliminares', 1);
    }

    public function test_documentos_generales_de_expediente_se_guardan_privados_y_son_inmutables_e_idempotentes(): void
    {
        Storage::fake('local');
        [$empresa, $usuario, $token] = $this->prepararAdministrador('documentos-expediente');
        [$orden] = $this->crearOrdenAprobada($empresa, $usuario, 'DOCUMENTOS-EXPEDIENTE');
        $embarque = $this->crearSeguimiento($token, [$orden->getKey()], 'BL-DOCUMENTOS-EXPEDIENTE');
        $ruta = "/api/compras/embarques/{$embarque}/documentos";
        $contenido = "%PDF-1.4\nlista de empaque ficticia\n%%EOF";

        $carga = $this->solicitudConToken($token)->post($ruta, [
            'tipo_documento' => 'lista_empaque',
            'archivo' => UploadedFile::fake()->createWithContent('packing-list.pdf', $contenido),
        ])->assertCreated()
            ->assertJsonPath('documento.tipo_documento', 'lista_empaque')
            ->assertJsonPath('documento.nombre_original', 'packing-list.pdf')
            ->assertJsonPath('documento.tipo_mime', 'application/pdf');
        $documentoId = $carga->json('documento.id');
        $this->assertArrayNotHasKey('ruta_privada', $carga->json('documento'));
        $this->assertArrayNotHasKey('sha256', $carga->json('documento'));
        $this->assertCount(1, Storage::disk('local')->allFiles('documentos-seguimiento-importacion'));

        $this->solicitudConToken($token)->getJson($ruta)
            ->assertOk()
            ->assertJsonPath('documentos_seguimiento_importacion.total', 1)
            ->assertJsonPath('documentos_seguimiento_importacion.data.0.id', $documentoId);
        $this->solicitudConToken($token)->get("{$ruta}/{$documentoId}/descargar")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
        $archivoPrivado = Storage::disk('local')->allFiles('documentos-seguimiento-importacion')[0];
        $this->assertSame($contenido, Storage::disk('local')->get($archivoPrivado));

        $this->solicitudConToken($token)->post($ruta, [
            'tipo_documento' => 'otro',
            'archivo' => UploadedFile::fake()->createWithContent('duplicado.pdf', $contenido),
        ])->assertOk()->assertJsonPath('repetido', true)->assertJsonPath('documento.id', $documentoId);
        $this->assertDatabaseCount('documentos_seguimientos_importacion', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('documentos-seguimiento-importacion'));
    }

    public function test_documentos_generales_de_expediente_aislan_empresas_y_permisos(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA, $tokenA] = $this->prepararAdministrador('documentos-expediente-a');
        [$empresaB, $usuarioB, $tokenB] = $this->prepararAdministrador('documentos-expediente-b');
        [$ordenA] = $this->crearOrdenAprobada($empresaA, $usuarioA, 'DOCUMENTOS-EXP-A');
        [$ordenB] = $this->crearOrdenAprobada($empresaB, $usuarioB, 'DOCUMENTOS-EXP-B');
        $embarqueA = $this->crearSeguimiento($tokenA, [$ordenA->getKey()], 'BL-DOCUMENTOS-EXP-A');
        $embarqueB = $this->crearSeguimiento($tokenB, [$ordenB->getKey()], 'BL-DOCUMENTOS-EXP-B');
        $rutaA = "/api/compras/embarques/{$embarqueA}/documentos";

        $documentoId = $this->solicitudConToken($tokenA)->post($rutaA, [
            'tipo_documento' => 'conocimiento_embarque',
            'archivo' => UploadedFile::fake()->createWithContent('bl.pdf', "%PDF-1.4\nBL ficticio\n%%EOF"),
        ])->assertCreated()->json('documento.id');
        $this->solicitudConToken($tokenB)->getJson($rutaA)->assertNotFound();
        $this->solicitudConToken($tokenB)->get("{$rutaA}/{$documentoId}/descargar")->assertNotFound();

        $lector = $this->tokenConPermisos($empresaA, 'lector-expediente-documentos', ['compras.importaciones.ver']);
        $this->solicitudConToken($lector)->post($rutaA, [
            'tipo_documento' => 'otro',
            'archivo' => UploadedFile::fake()->createWithContent('sin-permiso.pdf', "%PDF-1.4\nfixture\n%%EOF"),
        ])->assertForbidden();
        $this->solicitudConToken($tokenA)->withHeader('Accept', 'application/json')->post($rutaA, [
            'empresa_id' => $empresaB->getKey(),
            'tipo_documento' => 'otro',
            'archivo' => UploadedFile::fake()->createWithContent('ajeno.pdf', "%PDF-1.4\nfixture\n%%EOF"),
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitudConToken($tokenA)->withHeader('Accept', 'application/json')->post($rutaA, [
            'tipo_documento' => 'comprobante_fiscal_oficial',
            'archivo' => UploadedFile::fake()->createWithContent('tipo-no-permitido.pdf', "%PDF-1.4\nfixture\n%%EOF"),
        ])->assertUnprocessable()->assertJsonValidationErrors(['tipo_documento']);
        $this->solicitudConToken($tokenB)->getJson("/api/compras/embarques/{$embarqueB}/documentos")
            ->assertOk()->assertJsonPath('documentos_seguimiento_importacion.total', 0);
        $this->assertDatabaseCount('documentos_seguimientos_importacion', 1);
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

    private function tokenConPermisos(Empresa $empresa, string $nombreRol, array $nombresPermisos): string
    {
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'consulta', 'activo' => true]);
        $token = $usuario->createToken($nombreRol);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        $registrar = app(PermissionRegistrar::class);
        $anterior = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($empresa->getKey());
        try {
            $rol = Role::query()->firstOrCreate([
                'empresa_id' => $empresa->getKey(),
                'name' => $nombreRol,
                'guard_name' => 'web',
            ]);
            $permisos = collect($nombresPermisos)
                ->map(fn (string $nombre): Permission => Permission::findOrCreate($nombre, 'web'));
            $rol->syncPermissions($permisos);
            $usuario->assignRole($rol);
        } finally {
            $registrar->setPermissionsTeamId($anterior);
        }

        return $token->plainTextToken;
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

    private function crearProductoConUnidad(Empresa $empresa, string $simbolo, string $codigo): Producto
    {
        $unidad = $empresa->unidadesMedida()->create([
            'codigo' => $codigo,
            'descripcion' => 'Unidad '.$simbolo,
            'simbolo' => $simbolo,
            'activo' => true,
        ]);

        return $empresa->productos()->create([
            'unidad_medida_id' => $unidad->getKey(),
            'codigo' => $codigo,
            'nombre' => 'Producto '.$codigo,
            'tipo' => 'producto',
            'precio_venta' => '10.00',
            'controla_existencias' => true,
            'activo' => true,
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
