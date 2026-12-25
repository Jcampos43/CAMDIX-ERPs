<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\ReglaIntegracionContablePreliminar;
use App\Models\User;
use App\Services\ProvisionarRolesInicialesService;
use App\Services\SuscripcionSaasService;
use App\Services\VerificadorLimitesSuscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ContabilidadPreliminarApiTest extends TestCase
{
    use RefreshDatabase;

    private int $documento = 20990000400;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        if (! Route::has('contabilidad.cuentas.index')) {
            Route::prefix('api')->group(require base_path('routes/contabilidad_borradores.php'));
        }
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_administra_catalogo_periodos_y_guarda_comprobante_preliminar_idempotente(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $cuentaDebe = $this->solicitud($token)->postJson('/api/contabilidad/cuentas', [
            'codigo' => ' 1.01 ', 'nombre' => 'Caja operativa', 'descripcion' => 'Cuenta de pruebas',
        ])->assertCreated()->assertJsonPath('cuenta_contable.codigo', '1.01')->json('cuenta_contable.id');
        $cuentaHaber = $this->solicitud($token)->postJson('/api/contabilidad/cuentas', [
            'codigo' => '4.01', 'nombre' => 'Ingreso de referencia',
        ])->assertCreated()->json('cuenta_contable.id');

        $periodo = $this->solicitud($token)->postJson('/api/contabilidad/periodos', ['anio' => 2026, 'mes' => 12])
            ->assertCreated()->assertJsonPath('periodo_contable.fecha_inicio', '2026-12-01')
            ->assertJsonPath('periodo_contable.fecha_fin', '2026-12-31')->json('periodo_contable.id');
        $this->solicitud($token)->postJson('/api/contabilidad/periodos', ['anio' => 2026, 'mes' => 12])
            ->assertUnprocessable()->assertJsonValidationErrors(['mes']);

        $payload = [
            'fecha' => '2026-12-23', 'codigo_moneda' => 'PEN', 'glosa' => 'Borrador de prueba',
            'clave_idempotencia' => 'conta-borrador-001',
            'lineas' => [
                ['cuenta_contable_id' => $cuentaDebe, 'glosa' => 'Debe', 'debe' => '10.01', 'haber' => '0'],
                ['cuenta_contable_id' => $cuentaHaber, 'glosa' => 'Haber', 'debe' => '0', 'haber' => '10.00'],
            ],
        ];
        $primero = $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/comprobantes-borrador", $payload)
            ->assertCreated()->assertJsonPath('comprobante_contable_borrador.estado', 'borrador')
            ->assertJsonPath('comprobante_contable_borrador.total_debe', '10.01')
            ->assertJsonPath('comprobante_contable_borrador.total_haber', '10.00')
            ->assertJsonPath('comprobante_contable_borrador.descuadre', '0.01')
            ->assertJsonPath('comprobante_contable_borrador.cuadrado', false)
            ->assertJsonPath('comprobante_contable_borrador.lineas.0.cuenta.codigo', '1.01')
            ->json('comprobante_contable_borrador.id');
        $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/comprobantes-borrador", $payload)
            ->assertOk()->assertJsonPath('repetida', true)->assertJsonPath('comprobante_contable_borrador.id', $primero);
        $this->solicitud($token)->getJson('/api/contabilidad/comprobantes-borrador?periodo_contable_id='.$periodo)
            ->assertOk()->assertJsonCount(1, 'comprobantes_contables_borrador.data');

        $this->assertDatabaseHas('comprobantes_contables_borrador', [
            'empresa_id' => $empresa->getKey(), 'id' => $primero, 'estado' => 'borrador', 'codigo_moneda' => 'PEN',
        ]);
        $this->assertDatabaseCount('comprobante_contable_borrador_lineas', 2);
    }

    public function test_administra_centros_de_costo_por_empresa_y_rechaza_codigos_duplicados(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();

        $centroId = $this->solicitud($token)->postJson('/api/contabilidad/centros-costo', [
            'codigo' => ' area-01 ', 'nombre' => 'Operaciones', 'descripcion' => 'Centro preliminar',
        ])->assertCreated()->assertJsonPath('centro_costo_preliminar.codigo', 'AREA-01')
            ->assertJsonPath('centro_costo_preliminar.activo', true)
            ->json('centro_costo_preliminar.id');

        $this->solicitud($token)->postJson('/api/contabilidad/centros-costo', [
            'codigo' => 'area-01', 'nombre' => 'Código repetido',
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigo']);
        $this->solicitud($token)->postJson('/api/contabilidad/centros-costo', [
            'empresa_id' => $empresa->getKey(), 'codigo' => 'AREA-02', 'nombre' => 'Contexto del cliente',
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);

        $this->solicitud($token)->getJson('/api/contabilidad/centros-costo')->assertOk()
            ->assertJsonCount(1, 'centros_costo_preliminares');
        $this->solicitud($token)->patchJson('/api/contabilidad/centros-costo/'.$centroId, [
            'nombre' => 'Operaciones actualizadas', 'descripcion' => null, 'activo' => false,
        ])->assertOk()->assertJsonPath('centro_costo_preliminar.nombre', 'Operaciones actualizadas')
            ->assertJsonPath('centro_costo_preliminar.descripcion', null)
            ->assertJsonPath('centro_costo_preliminar.activo', false);
        $this->solicitud($token)->getJson('/api/contabilidad/centros-costo')->assertOk()
            ->assertJsonCount(0, 'centros_costo_preliminares');
        $this->solicitud($token)->getJson('/api/contabilidad/centros-costo?incluir_inactivos=1')->assertOk()
            ->assertJsonCount(1, 'centros_costo_preliminares');
        $this->solicitud($token)->patchJson('/api/contabilidad/centros-costo/'.$centroId, [
            'codigo' => 'CAMBIO-CODIGO', 'nombre' => 'No debe cambiar',
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigo']);

        $this->assertDatabaseHas('centros_costo_preliminares', [
            'id' => $centroId, 'empresa_id' => $empresa->getKey(), 'codigo' => 'AREA-01', 'activo' => false,
        ]);
    }

    public function test_linea_de_borrador_usa_centro_activo_de_empresa_actual_y_guarda_snapshot(): void
    {
        [$empresaA, $tokenA] = $this->prepararAdministrador();
        [$empresaB, $tokenB] = $this->prepararAdministrador();
        $centroA = $this->solicitud($tokenA)->postJson('/api/contabilidad/centros-costo', [
            'codigo' => 'VENTAS', 'nombre' => 'Ventas A',
        ])->assertCreated()->json('centro_costo_preliminar.id');
        $centroInactivoA = $this->solicitud($tokenA)->postJson('/api/contabilidad/centros-costo', [
            'codigo' => 'INACTIVO', 'nombre' => 'Centro inactivo',
        ])->assertCreated()->json('centro_costo_preliminar.id');
        $this->solicitud($tokenA)->patchJson('/api/contabilidad/centros-costo/'.$centroInactivoA, [
            'nombre' => 'Centro inactivo', 'activo' => false,
        ])->assertOk();
        $centroB = $this->solicitud($tokenB)->postJson('/api/contabilidad/centros-costo', [
            'codigo' => 'VENTAS', 'nombre' => 'Ventas B',
        ])->assertCreated()->json('centro_costo_preliminar.id');

        $cuentaA = $this->crearCuenta($tokenA, 'CC-D-1', 'Debe A');
        $cuentaHaberA = $this->crearCuenta($tokenA, 'CC-H-1', 'Haber A');
        $periodoA = $this->crearPeriodo($tokenA);
        $base = [
            'fecha' => '2026-12-23', 'codigo_moneda' => 'PEN', 'glosa' => 'Borrador con centro',
            'clave_idempotencia' => 'centro-costo-borrador',
            'lineas' => [
                ['cuenta_contable_id' => $cuentaA, 'debe' => '8.00', 'haber' => '0'],
                ['cuenta_contable_id' => $cuentaHaberA, 'debe' => '0', 'haber' => '8.00'],
            ],
        ];

        $ajeno = $base;
        $ajeno['clave_idempotencia'] = 'centro-ajeno';
        $ajeno['lineas'][0]['centro_costo_id'] = $centroB;
        $this->solicitud($tokenA)->postJson("/api/contabilidad/periodos/{$periodoA}/comprobantes-borrador", $ajeno)
            ->assertUnprocessable()->assertJsonValidationErrors(['lineas']);

        $inactivo = $base;
        $inactivo['clave_idempotencia'] = 'centro-inactivo';
        $inactivo['lineas'][0]['centro_costo_id'] = $centroInactivoA;
        $this->solicitud($tokenA)->postJson("/api/contabilidad/periodos/{$periodoA}/comprobantes-borrador", $inactivo)
            ->assertUnprocessable()->assertJsonValidationErrors(['lineas']);

        $base['lineas'][0]['centro_costo_id'] = $centroA;
        $comprobanteId = $this->solicitud($tokenA)->postJson("/api/contabilidad/periodos/{$periodoA}/comprobantes-borrador", $base)
            ->assertCreated()->assertJsonPath('comprobante_contable_borrador.estado', 'borrador')
            ->assertJsonPath('comprobante_contable_borrador.lineas.0.centro_costo.codigo', 'VENTAS')
            ->assertJsonPath('comprobante_contable_borrador.lineas.0.centro_costo.nombre', 'Ventas A')
            ->json('comprobante_contable_borrador.id');
        $this->assertDatabaseHas('comprobante_contable_borrador_lineas', [
            'empresa_id' => $empresaA->getKey(), 'centro_costo_id' => $centroA,
            'centro_costo_codigo' => 'VENTAS', 'centro_costo_nombre' => 'Ventas A',
        ]);

        $sinCentro = $base;
        $sinCentro['clave_idempotencia'] = 'centro-opcional';
        unset($sinCentro['lineas'][0]['centro_costo_id']);
        $this->solicitud($tokenA)->postJson("/api/contabilidad/periodos/{$periodoA}/comprobantes-borrador", $sinCentro)
            ->assertCreated()->assertJsonPath('comprobante_contable_borrador.lineas.0.centro_costo_id', null);
        $this->solicitud($tokenA)->getJson('/api/contabilidad/comprobantes-borrador/'.$comprobanteId)->assertOk()
            ->assertJsonPath('comprobante_contable_borrador.lineas.0.centro_costo.codigo', 'VENTAS');

        $usuarioBorrador = User::factory()->create();
        $empresaA->usuarios()->attach($usuarioBorrador->getKey(), ['rol' => 'lector', 'activo' => true]);
        $rolBorrador = Role::query()->create([
            'name' => 'preparador-borradores-'.$empresaA->getKey(), 'guard_name' => 'web', 'empresa_id' => $empresaA->getKey(),
        ]);
        $permisoBorrador = Permission::query()->where('name', 'contabilidad.comprobantes.borrador.crear')->where('guard_name', 'web')->firstOrFail();
        $rolBorrador->givePermissionTo($permisoBorrador);
        app(PermissionRegistrar::class)->setPermissionsTeamId($empresaA->getKey());
        $usuarioBorrador->assignRole($rolBorrador);
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $tokenBorrador = $this->token($usuarioBorrador, $empresaA, 'borrador-sin-centros');
        $sinPermisoCentro = $base;
        $sinPermisoCentro['clave_idempotencia'] = 'centro-sin-permiso';
        $this->solicitud($tokenBorrador)->postJson("/api/contabilidad/periodos/{$periodoA}/comprobantes-borrador", $sinPermisoCentro)
            ->assertForbidden();

        $this->assertDatabaseMissing('comprobante_contable_borrador_lineas', [
            'empresa_id' => $empresaA->getKey(), 'centro_costo_id' => $centroB,
        ]);
        $this->assertDatabaseHas('centros_costo_preliminares', ['id' => $centroB, 'empresa_id' => $empresaB->getKey()]);
        $this->assertDatabaseCount('comprobantes_contables_borrador', 2);
    }

    public function test_permisos_de_centros_se_provisionan_por_capacidad_y_sin_plataforma(): void
    {
        [$empresa] = $this->prepararAdministrador();
        $migracion = require database_path('migrations/2026_12_24_221100_grant_centros_costo_preliminares_permissions.php');
        $migracion->up();
        $migracion->up();

        foreach (['administrador', 'gerente', 'contabilidad'] as $codigo) {
            $rol = Role::query()->where('empresa_id', $empresa->getKey())->where('codigo_sistema', $codigo)->firstOrFail();
            $this->assertTrue($rol->permissions()->where('name', 'contabilidad.centros_costo.ver')->exists());
            $this->assertTrue($rol->permissions()->where('name', 'contabilidad.centros_costo.gestionar')->exists());
            $this->assertFalse($rol->permissions()->where('name', 'like', 'plataforma.%')->exists());
        }
        $supervisor = Role::query()->where('empresa_id', $empresa->getKey())->where('codigo_sistema', 'supervisor')->firstOrFail();
        $this->assertTrue($supervisor->permissions()->where('name', 'contabilidad.centros_costo.ver')->exists());
        $this->assertFalse($supervisor->permissions()->where('name', 'contabilidad.centros_costo.gestionar')->exists());
    }

    public function test_balanza_preliminar_agrega_borradores_por_cuenta_y_moneda_sin_publicar_saldos(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $cuentaPen = $this->crearCuenta($token, 'BALPEN-9001', '=Cuenta de referencia');
        $periodo = $this->crearPeriodo($token);
        $this->crearBorrador($token, $periodo, $cuentaPen, 'bal-pen-001', '10.01', '10.00');
        $cuentaUsd = $this->crearCuenta($token, 'BALUSD-9002', 'Cuenta USD');
        $this->crearBorrador($token, $periodo, $cuentaUsd, 'bal-usd-001', '5.25', '5.25', 'USD');

        $reporte = $this->solicitud($token)->getJson('/api/contabilidad/reportes/balanza-preliminar?periodo_contable_id='.$periodo)
            ->assertOk()->assertJsonPath('balanza_preliminar.solo_borradores', true)
            ->assertJsonPath('balanza_preliminar.oficial', false)
            ->assertJsonPath('balanza_preliminar.periodo.id', $periodo)
            ->json('balanza_preliminar');
        $monedas = collect($reporte['monedas'])->keyBy('codigo_moneda');
        $this->assertSame('10.01', $monedas['PEN']['total_debe']);
        $this->assertSame('10.00', $monedas['PEN']['total_haber']);
        $this->assertSame('0.01', $monedas['PEN']['descuadre']);
        $this->assertFalse($monedas['PEN']['cuadrada']);
        $this->assertSame('5.25', $monedas['USD']['total_debe']);
        $this->assertSame('5.25', $monedas['USD']['total_haber']);
        $this->assertTrue($monedas['USD']['cuadrada']);
        $this->assertSame('=Cuenta de referencia', $monedas['PEN']['cuentas'][0]['nombre']);
        $this->assertDatabaseHas('comprobantes_contables_borrador', ['empresa_id' => $empresa->getKey(), 'periodo_contable_id' => $periodo, 'estado' => 'borrador']);

        $csv = $this->solicitud($token)->get('/api/contabilidad/reportes/balanza-preliminar/exportar?periodo_contable_id='.$periodo)
            ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();
        $this->assertStringContainsString("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=Cuenta de referencia", $csv);
        $this->assertStringContainsString('PEN', $csv);
        $this->assertStringContainsString('USD', $csv);
    }

    public function test_presentacion_financiera_agrupa_solo_borradores_por_configuracion_y_moneda(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $cuentaDebePen = $this->crearCuenta($token, 'PRES-D-PEN', 'Cuenta débito PEN');
        $cuentaHaberPen = $this->crearCuenta($token, 'PRES-H-PEN', 'Cuenta crédito PEN');
        $cuentaDebeUsd = $this->crearCuenta($token, 'PRES-D-USD', 'Cuenta débito USD');
        $cuentaHaberUsd = $this->crearCuenta($token, 'PRES-H-USD', 'Cuenta crédito USD');
        $periodo = $this->crearPeriodo($token);
        foreach ([
            ['key' => 'presentacion-pen-1', 'currency' => 'PEN', 'debit' => $cuentaDebePen, 'credit' => $cuentaHaberPen, 'amount' => '10.25'],
            ['key' => 'presentacion-pen-2', 'currency' => 'PEN', 'debit' => $cuentaDebePen, 'credit' => $cuentaHaberPen, 'amount' => '2.25'],
            ['key' => 'presentacion-usd-1', 'currency' => 'USD', 'debit' => $cuentaDebeUsd, 'credit' => $cuentaHaberUsd, 'amount' => '5.50'],
        ] as $line) {
            $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/comprobantes-borrador", [
                'fecha' => '2026-12-23', 'codigo_moneda' => $line['currency'], 'glosa' => 'Escenario preliminar '.$line['key'],
                'clave_idempotencia' => $line['key'], 'lineas' => [
                    ['cuenta_contable_id' => $line['debit'], 'debe' => $line['amount'], 'haber' => '0'],
                    ['cuenta_contable_id' => $line['credit'], 'debe' => '0', 'haber' => $line['amount']],
                ],
            ])->assertCreated();
        }

        $payload = [
            'clave_idempotencia' => 'presentacion-v1',
            'grupos' => [
                ['codigo' => 'oper', 'nombre' => 'Operación', 'descripcion' => 'Grupo configurado para la empresa.', 'orden' => 10, 'cuenta_ids' => [$cuentaDebePen]],
                ['codigo' => 'ingresos', 'nombre' => 'Ingresos de referencia', 'descripcion' => null, 'orden' => 20, 'cuenta_ids' => [$cuentaHaberPen]],
            ],
        ];
        $presentacion = $this->solicitud($token)->postJson('/api/contabilidad/presentacion-financiera-preliminar', $payload)
            ->assertCreated()->assertJsonPath('presentacion_financiera_preliminar.version', 1)
            ->assertJsonPath('presentacion_financiera_preliminar.configuracion.grupos.0.codigo', 'OPER')
            ->assertJsonPath('presentacion_financiera_preliminar.publicable', false)
            ->json('presentacion_financiera_preliminar');
        $this->solicitud($token)->postJson('/api/contabilidad/presentacion-financiera-preliminar', $payload)
            ->assertOk()->assertJsonPath('repetida', true)
            ->assertJsonPath('presentacion_financiera_preliminar.id', $presentacion['id']);

        $respuesta = $this->solicitud($token)->getJson('/api/contabilidad/reportes/presentacion-financiera-preliminar?periodo_contable_id='.$periodo)
            ->assertOk()->assertJsonPath('presentacion_financiera_preliminar.oficial', false)
            ->assertJsonPath('presentacion_financiera_preliminar.publicable', false)
            ->assertJsonPath('presentacion_financiera_preliminar.asiento_generado', false)
            ->assertJsonPath('presentacion_financiera_preliminar.saldos_modificados', false)
            ->assertJsonPath('presentacion_financiera_preliminar.inventario_modificado', false)
            ->json('presentacion_financiera_preliminar');
        $monedas = collect($respuesta['monedas'])->keyBy('codigo_moneda');
        $pen = $monedas['PEN'];
        $seccionesPen = collect($pen['secciones'])->keyBy('codigo');
        $this->assertSame('12.50', $seccionesPen['OPER']['cuentas'][0]['debe']);
        $this->assertSame('0.00', $seccionesPen['OPER']['cuentas'][0]['haber']);
        $this->assertSame('12.50', $seccionesPen['INGRESOS']['cuentas'][0]['haber']);
        $this->assertSame('12.50', $pen['total_debe']);
        $this->assertSame('12.50', $pen['total_haber']);
        $this->assertSame([], $pen['sin_clasificar']);
        $this->assertSame('5.50', $monedas['USD']['total_debe']);
        $this->assertSame('5.50', $monedas['USD']['total_haber']);
        $this->assertCount(2, $monedas['USD']['sin_clasificar']);
        $this->assertArrayNotHasKey('saldo_neto', $pen['secciones'][0]['cuentas'][0]);
        $this->assertDatabaseHas('presentaciones_financieras_preliminares', [
            'id' => $presentacion['id'], 'empresa_id' => $empresa->getKey(), 'version' => 1,
        ]);
        $this->assertDatabaseCount('presentaciones_financieras_preliminares', 1);
        $this->assertDatabaseCount('comprobantes_contables_borrador', 3);
    }

    public function test_presentacion_financiera_rechaza_cuentas_ajenas_y_mantiene_configuraciones_por_empresa(): void
    {
        [$empresaA, $tokenA] = $this->prepararAdministrador();
        [$empresaB, $tokenB] = $this->prepararAdministrador();
        $cuentaA = $this->crearCuenta($tokenA, 'PRESA-1', 'Cuenta empresa A');
        $cuentaB = $this->crearCuenta($tokenB, 'PRESB-1', 'Cuenta empresa B');
        $periodoA = $this->crearPeriodo($tokenA);
        $periodoB = $this->crearPeriodo($tokenB);
        $payloadA = ['clave_idempotencia' => 'presentacion-empresa-a', 'grupos' => [
            ['codigo' => 'A', 'nombre' => 'Sección A', 'orden' => 10, 'cuenta_ids' => [$cuentaA]],
        ]];
        $this->solicitud($tokenA)->postJson('/api/contabilidad/presentacion-financiera-preliminar', $payloadA)->assertCreated();
        $payloadB = ['clave_idempotencia' => 'presentacion-empresa-b', 'grupos' => [
            ['codigo' => 'B', 'nombre' => 'Sección B privada', 'orden' => 10, 'cuenta_ids' => [$cuentaB]],
        ]];
        $this->solicitud($tokenB)->postJson('/api/contabilidad/presentacion-financiera-preliminar', $payloadB)->assertCreated();

        $this->solicitud($tokenA)->getJson('/api/contabilidad/presentacion-financiera-preliminar')
            ->assertOk()->assertJsonPath('presentacion_financiera_preliminar.configuracion.grupos.0.codigo', 'A')
            ->assertJsonMissing(['nombre' => 'Sección B privada']);
        $this->solicitud($tokenA)->postJson('/api/contabilidad/presentacion-financiera-preliminar', [
            'clave_idempotencia' => 'presentacion-ajena', 'grupos' => [
                ['codigo' => 'AJENA', 'nombre' => 'No permitida', 'orden' => 10, 'cuenta_ids' => [$cuentaB]],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['grupos']);
        $this->solicitud($tokenA)->getJson('/api/contabilidad/reportes/presentacion-financiera-preliminar?periodo_contable_id='.$periodoB)->assertNotFound();
        $this->solicitud($tokenA)->getJson('/api/contabilidad/reportes/presentacion-financiera-preliminar?periodo_contable_id='.$periodoA)->assertOk()
            ->assertJsonMissing(['codigo' => 'PRESB-1']);

        $this->assertDatabaseCount('presentaciones_financieras_preliminares', 2);
        $this->assertDatabaseHas('presentaciones_financieras_preliminares', ['empresa_id' => $empresaA->getKey(), 'version' => 1]);
        $this->assertDatabaseHas('presentaciones_financieras_preliminares', ['empresa_id' => $empresaB->getKey(), 'version' => 1]);
    }

    public function test_presentacion_financiera_rechaza_mapeos_duplicados_campos_de_publicacion_y_usuarios_sin_permiso(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $cuenta = $this->crearCuenta($token, 'PRES-VALIDA', 'Cuenta disponible');
        $base = ['clave_idempotencia' => 'presentacion-invalida', 'grupos' => [
            ['codigo' => 'DUP', 'nombre' => 'Primera', 'orden' => 10, 'cuenta_ids' => [$cuenta]],
            ['codigo' => 'DUP', 'nombre' => 'Segunda', 'orden' => 20, 'cuenta_ids' => [$cuenta]],
        ]];
        $this->solicitud($token)->postJson('/api/contabilidad/presentacion-financiera-preliminar', $base)
            ->assertUnprocessable()->assertJsonValidationErrors(['grupos.1.codigo']);
        $base['grupos'][1]['codigo'] = 'OTRO';
        $this->solicitud($token)->postJson('/api/contabilidad/presentacion-financiera-preliminar', $base)
            ->assertUnprocessable()->assertJsonValidationErrors(['grupos']);
        $base['grupos'][1]['cuenta_ids'] = [$cuenta + 90000];
        $this->solicitud($token)->postJson('/api/contabilidad/presentacion-financiera-preliminar', $base)
            ->assertUnprocessable()->assertJsonValidationErrors(['grupos']);
        $base['grupos'][1]['cuenta_ids'] = [$cuenta];
        $base['publicar'] = true;
        $this->solicitud($token)->postJson('/api/contabilidad/presentacion-financiera-preliminar', $base)
            ->assertUnprocessable()->assertJsonValidationErrors(['publicar']);

        $miembro = User::factory()->create();
        $empresa->usuarios()->attach($miembro->getKey(), ['rol' => 'lector', 'activo' => true]);
        $tokenLector = $this->token($miembro, $empresa, 'lector-presentacion');
        $this->solicitud($tokenLector)->getJson('/api/contabilidad/presentacion-financiera-preliminar')->assertForbidden();
        $this->solicitud($tokenLector)->postJson('/api/contabilidad/presentacion-financiera-preliminar', $base)->assertForbidden();
        $this->assertDatabaseCount('presentaciones_financieras_preliminares', 0);
    }

    public function test_gestor_de_cuentas_puede_cargar_configuracion_y_buscar_cuentas_sin_permiso_de_lectura_de_reportes(): void
    {
        [$empresa, $tokenAdministrador] = $this->prepararAdministrador();
        $cuenta = $this->crearCuenta($tokenAdministrador, 'GESTOR-001', 'Cuenta editable');
        $periodo = $this->crearPeriodo($tokenAdministrador);
        [, $tokenGestor] = $this->crearUsuarioConPermisos($empresa, 'gestor-cuentas-sin-lectura', ['contabilidad.cuentas.gestionar']);
        $this->solicitud($tokenGestor)->getJson('/api/contabilidad/presentacion-financiera-preliminar')->assertOk();
        $this->solicitud($tokenGestor)->getJson('/api/contabilidad/presentacion-financiera-preliminar/cuentas?buscar=GESTOR-001')
            ->assertOk()->assertJsonPath('cuentas_contables.data.0.id', $cuenta);
        $this->solicitud($tokenGestor)->getJson('/api/contabilidad/cuentas?buscar=GESTOR-001')->assertForbidden();
        $this->solicitud($tokenGestor)->postJson('/api/contabilidad/presentacion-financiera-preliminar', [
            'clave_idempotencia' => 'gestor-configura-sin-lectura',
            'grupos' => [['codigo' => 'EDITABLE', 'nombre' => 'Sección editable', 'orden' => 10, 'cuenta_ids' => [$cuenta]]],
        ])->assertCreated();
        $this->solicitud($tokenGestor)->getJson('/api/contabilidad/reportes/presentacion-financiera-preliminar?periodo_contable_id='.$periodo)
            ->assertForbidden();
    }

    public function test_exporta_presentacion_csv_con_permisos_aislamiento_y_neutralizacion_de_formulas(): void
    {
        [$empresaA, $tokenA] = $this->prepararAdministrador();
        [$empresaB, $tokenB] = $this->prepararAdministrador();
        $cuentaA = $this->crearCuenta($tokenA, 'EXPORT-A-01', '=Account formula');
        $periodoA = $this->crearPeriodo($tokenA);
        $this->crearBorrador($tokenA, $periodoA, $cuentaA, 'presentacion-export-a', '15.00', '15.00');
        $this->solicitud($tokenA)->postJson('/api/contabilidad/presentacion-financiera-preliminar', [
            'clave_idempotencia' => 'presentacion-export-config-a',
            'grupos' => [['codigo' => 'REF', 'nombre' => '=Section formula', 'orden' => 10, 'cuenta_ids' => [$cuentaA]]],
        ])->assertCreated();

        $csv = $this->solicitud($tokenA)->get('/api/contabilidad/reportes/presentacion-financiera-preliminar/exportar?periodo_contable_id='.$periodoA)
            ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();
        $this->assertStringContainsString("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=Section formula", $csv);
        $this->assertStringContainsString("'=Account formula", $csv);
        $this->assertStringContainsString('15.00', $csv);
        $this->assertStringNotContainsString('=Section formula', str_replace("'=Section formula", '', $csv));

        [, $tokenSoloLectura] = $this->crearUsuarioConPermisos($empresaA, 'lector-sin-exportacion', ['contabilidad.comprobantes.ver']);
        $this->solicitud($tokenSoloLectura)->get('/api/contabilidad/reportes/presentacion-financiera-preliminar/exportar?periodo_contable_id='.$periodoA)->assertForbidden();
        [, $tokenSoloExportacion] = $this->crearUsuarioConPermisos($empresaA, 'exportador-sin-lectura', ['reportes.exportar']);
        $this->solicitud($tokenSoloExportacion)->get('/api/contabilidad/reportes/presentacion-financiera-preliminar/exportar?periodo_contable_id='.$periodoA)->assertForbidden();

        $cuentaB = $this->crearCuenta($tokenB, 'EXPORT-B-01', 'Cuenta privada empresa B');
        $periodoB = $this->crearPeriodo($tokenB);
        $this->crearBorrador($tokenB, $periodoB, $cuentaB, 'presentacion-export-b', '99.00', '99.00');
        $this->solicitud($tokenA)->get('/api/contabilidad/reportes/presentacion-financiera-preliminar/exportar?periodo_contable_id='.$periodoB)->assertNotFound();
        $this->assertDatabaseHas('cuentas_contables', ['id' => $cuentaB, 'empresa_id' => $empresaB->getKey()]);
    }

    public function test_reglas_de_integracion_se_guardan_solo_para_revision_y_protegen_sus_cuentas(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $debe = $this->crearCuenta($token, 'RINT-D-01', 'Cuenta preliminar debe');
        $haber = $this->crearCuenta($token, 'RINT-H-01', 'Cuenta preliminar haber');
        $respuesta = $this->solicitud($token)->postJson('/api/contabilidad/reglas-integracion', [
            'codigo' => ' ventas_documento ', 'nombre' => 'Venta confirmada',
            'descripcion' => 'Referencia pendiente de política profesional.',
            'modulo_origen' => 'ventas', 'evento_origen' => 'documento.confirmado',
            'cuenta_debe_id' => $debe, 'cuenta_haber_id' => $haber,
        ])->assertCreated()
            ->assertJsonPath('regla_integracion_contable_preliminar.codigo', 'VENTAS_DOCUMENTO')
            ->assertJsonPath('regla_integracion_contable_preliminar.estado_revision', 'pendiente_validacion_profesional')
            ->assertJsonPath('regla_integracion_contable_preliminar.activada', false)
            ->assertJsonPath('regla_integracion_contable_preliminar.cuenta_debe.id', $debe)
            ->assertJsonPath('regla_integracion_contable_preliminar.cuenta_haber.id', $haber);
        $reglaId = $respuesta->json('regla_integracion_contable_preliminar.id');
        $this->solicitud($token)->postJson('/api/contabilidad/reglas-integracion', [
            'codigo' => 'ventas_documento', 'nombre' => 'Código duplicado', 'modulo_origen' => 'ventas', 'evento_origen' => 'documento.confirmado',
            'cuenta_debe_id' => $debe, 'cuenta_haber_id' => $haber,
        ])->assertUnprocessable()->assertJsonValidationErrors(['codigo']);

        $this->solicitud($token)->putJson('/api/contabilidad/reglas-integracion/'.$reglaId, [
            'nombre' => 'Venta confirmada revisable', 'descripcion' => null,
            'modulo_origen' => 'ventas', 'evento_origen' => 'documento.confirmado',
            'cuenta_debe_id' => $debe, 'cuenta_haber_id' => $haber,
        ])->assertOk()->assertJsonPath('regla_integracion_contable_preliminar.nombre', 'Venta confirmada revisable')
            ->assertJsonPath('regla_integracion_contable_preliminar.estado_revision', 'pendiente_validacion_profesional');

        $this->solicitud($token)->putJson('/api/contabilidad/reglas-integracion/'.$reglaId, [
            'nombre' => 'Intento de activación', 'modulo_origen' => 'ventas', 'evento_origen' => 'documento.confirmado',
            'cuenta_debe_id' => $debe, 'cuenta_haber_id' => $haber, 'activar' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['activar']);
        $this->solicitud($token)->patchJson('/api/contabilidad/cuentas/'.$debe, ['nombre' => 'Cuenta suspendida', 'activo' => false])
            ->assertUnprocessable()->assertJsonValidationErrors(['activo']);

        $this->assertDatabaseHas('reglas_integracion_contable_preliminares', [
            'id' => $reglaId, 'empresa_id' => $empresa->getKey(), 'estado_revision' => 'pendiente_validacion_profesional',
        ]);
        $this->assertGreaterThan(0, (int) ReglaIntegracionContablePreliminar::query()->whereKey($reglaId)->value('usuario_actualiza_id'));
        $this->assertDatabaseCount('comprobantes_contables_borrador', 0);
        $this->assertDatabaseHas('cuentas_contables', ['id' => $debe, 'empresa_id' => $empresa->getKey(), 'activo' => true]);
        $this->solicitud($token)->getJson('/api/contabilidad/reglas-integracion')->assertOk()
            ->assertJsonPath('reglas_integracion_contable_preliminares.data.0.activada', false);
    }

    public function test_reglas_integracion_aislan_empresas_cuentas_y_codigos_por_tenant(): void
    {
        [$empresaA, $tokenA] = $this->prepararAdministrador();
        [$empresaB, $tokenB] = $this->prepararAdministrador();
        $debeA = $this->crearCuenta($tokenA, 'RINT-A-D', 'Debe A');
        $haberA = $this->crearCuenta($tokenA, 'RINT-A-H', 'Haber A');
        $debeB = $this->crearCuenta($tokenB, 'RINT-B-D', 'Debe B');
        $haberB = $this->crearCuenta($tokenB, 'RINT-B-H', 'Haber B');
        $reglaB = $this->solicitud($tokenB)->postJson('/api/contabilidad/reglas-integracion', [
            'codigo' => 'MISMO-CODIGO', 'nombre' => 'Regla B', 'modulo_origen' => 'compras', 'evento_origen' => 'factura.confirmada',
            'cuenta_debe_id' => $debeB, 'cuenta_haber_id' => $haberB,
        ])->assertCreated()->json('regla_integracion_contable_preliminar.id');

        $this->solicitud($tokenA)->getJson('/api/contabilidad/reglas-integracion/'.$reglaB)->assertNotFound();
        $this->solicitud($tokenA)->postJson('/api/contabilidad/reglas-integracion', [
            'codigo' => 'MISMO-CODIGO', 'nombre' => 'Regla A', 'modulo_origen' => 'compras', 'evento_origen' => 'factura.confirmada',
            'cuenta_debe_id' => $debeB, 'cuenta_haber_id' => $haberA,
        ])->assertUnprocessable()->assertJsonValidationErrors(['cuenta_debe_id']);
        $reglaA = $this->solicitud($tokenA)->postJson('/api/contabilidad/reglas-integracion', [
            'codigo' => 'MISMO-CODIGO', 'nombre' => 'Regla A', 'modulo_origen' => 'compras', 'evento_origen' => 'factura.confirmada',
            'cuenta_debe_id' => $debeA, 'cuenta_haber_id' => $haberA,
        ])->assertCreated()->json('regla_integracion_contable_preliminar.id');
        $this->assertNotSame($reglaA, $reglaB);

        $miembro = User::factory()->create();
        $empresaA->usuarios()->attach($miembro->getKey(), ['rol' => 'lector', 'activo' => true]);
        $tokenMiembro = $this->token($miembro, $empresaA, 'miembro-sin-contabilidad');
        $this->solicitud($tokenMiembro)->getJson('/api/contabilidad/reglas-integracion')->assertForbidden();
        $this->solicitud($tokenMiembro)->postJson('/api/contabilidad/reglas-integracion', [
            'codigo' => 'SIN-PERMISO', 'nombre' => 'No autorizado', 'modulo_origen' => 'compras', 'evento_origen' => 'factura.confirmada',
            'cuenta_debe_id' => $debeA, 'cuenta_haber_id' => $haberA,
        ])->assertForbidden();
        $this->assertDatabaseCount('reglas_integracion_contable_preliminares', 2);
        $this->assertDatabaseHas('reglas_integracion_contable_preliminares', ['id' => $reglaA, 'empresa_id' => $empresaA->getKey()]);
        $this->assertDatabaseHas('reglas_integracion_contable_preliminares', ['id' => $reglaB, 'empresa_id' => $empresaB->getKey()]);
    }

    public function test_reglas_rechazan_campos_de_contexto_estado_y_cuentas_duplicadas(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $cuenta = $this->crearCuenta($token, 'RINT-IGUAL', 'Cuenta única');
        $otra = Empresa::query()->create([
            'razon_social' => 'Empresa aislada de reglas '.$this->documento,
            'tipo_documento' => '06', 'numero_documento' => (string) $this->documento++,
            'codigo_pais' => 'PE', 'codigo_moneda' => 'PEN', 'zona_horaria' => 'America/Lima', 'activo' => true,
        ]);
        $this->solicitud($token)->postJson('/api/contabilidad/reglas-integracion', [
            'empresa_id' => $otra->getKey(), 'codigo' => 'NO-VALIDA', 'nombre' => 'Regla inválida',
            'modulo_origen' => 'ventas', 'evento_origen' => 'documento.confirmado',
            'cuenta_debe_id' => $cuenta, 'cuenta_haber_id' => $cuenta,
            'estado_revision' => 'aprobada', 'activar' => true, 'generar_voucher' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id', 'estado_revision', 'activar', 'generar_voucher']);
        $this->solicitud($token)->postJson('/api/contabilidad/reglas-integracion', [
            'codigo' => 'CUENTAS-IGUALES', 'nombre' => 'Regla inválida', 'modulo_origen' => 'ventas', 'evento_origen' => 'documento.confirmado',
            'cuenta_debe_id' => $cuenta, 'cuenta_haber_id' => $cuenta,
        ])->assertUnprocessable()->assertJsonValidationErrors(['cuenta_haber_id']);
        $this->assertDatabaseCount('reglas_integracion_contable_preliminares', 0);
        $this->assertDatabaseHas('empresas', ['id' => $otra->getKey()]);
        $this->assertDatabaseHas('empresas', ['id' => $empresa->getKey()]);
    }

    public function test_migracion_de_permisos_de_reglas_es_idempotente_y_respeta_capacidades_de_rol(): void
    {
        [$empresa] = $this->prepararAdministrador();
        $migracion = require database_path('migrations/2026_12_23_121000_grant_reglas_integracion_contable_permissions.php');
        $migracion->up();
        $migracion->up();

        foreach (['administrador', 'gerente', 'contabilidad'] as $codigo) {
            $rol = Role::query()->where('empresa_id', $empresa->getKey())->where('codigo_sistema', $codigo)->firstOrFail();
            $this->assertTrue($rol->permissions()->where('name', 'contabilidad.reglas_integracion.ver')->exists());
            $this->assertTrue($rol->permissions()->where('name', 'contabilidad.reglas_integracion.gestionar')->exists());
        }
        $supervisor = Role::query()->where('empresa_id', $empresa->getKey())->where('codigo_sistema', 'supervisor')->firstOrFail();
        $this->assertTrue($supervisor->permissions()->where('name', 'contabilidad.reglas_integracion.ver')->exists());
        $this->assertFalse($supervisor->permissions()->where('name', 'contabilidad.reglas_integracion.gestionar')->exists());
        $this->assertSame(1, $supervisor->permissions()->where('name', 'contabilidad.reglas_integracion.ver')->count());
    }

    public function test_balanza_preliminar_rechaza_periodo_de_otra_empresa_y_requiere_permiso(): void
    {
        [$empresaA, $tokenA] = $this->prepararAdministrador();
        [$empresaB, $tokenB] = $this->prepararAdministrador();
        $periodoB = $this->crearPeriodo($tokenB);

        $this->solicitud($tokenA)->getJson('/api/contabilidad/reportes/balanza-preliminar?periodo_contable_id='.$periodoB)->assertNotFound();
        $this->solicitud($tokenA)->getJson('/api/contabilidad/reportes/balanza-preliminar')->assertUnprocessable()->assertJsonValidationErrors(['periodo_contable_id']);

        $usuario = User::factory()->create();
        $empresaA->usuarios()->attach($usuario->getKey(), ['rol' => 'lector', 'activo' => true]);
        $tokenLector = $this->token($usuario, $empresaA, 'lector-balanza');
        $this->solicitud($tokenLector)->getJson('/api/contabilidad/reportes/balanza-preliminar?periodo_contable_id='.$periodoB)->assertForbidden();
        Auth::forgetGuards();
        $this->flushHeaders()->getJson('/api/contabilidad/reportes/balanza-preliminar?periodo_contable_id='.$periodoB)->assertUnauthorized();
        $this->assertSame(2, Empresa::query()->count());
    }

    public function test_no_cruza_empresas_ni_acepta_contexto_o_publicacion_del_cliente(): void
    {
        [$empresaA, $tokenA] = $this->prepararAdministrador();
        [$empresaB, $tokenB] = $this->prepararAdministrador();
        $cuentaA = $this->crearCuenta($tokenA, 'A100', 'Cuenta A');
        $cuentaB = $this->crearCuenta($tokenB, 'B100', 'Cuenta B');
        $periodoA = $this->crearPeriodo($tokenA);
        $periodoB = $this->crearPeriodo($tokenB);

        $borradorB = $this->crearBorrador($tokenB, $periodoB, $cuentaB, 'aislado-B', '5.00', '5.00');
        $this->solicitud($tokenA)->getJson('/api/contabilidad/cuentas?empresa_id='.$empresaB->getKey())
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitud($tokenA)->getJson('/api/contabilidad/comprobantes-borrador/'.$borradorB)->assertNotFound();
        $this->solicitud($tokenA)->postJson("/api/contabilidad/periodos/{$periodoA}/comprobantes-borrador", [
            'empresa_id' => $empresaB->getKey(), 'publicar' => true, 'fecha' => '2026-12-23', 'codigo_moneda' => 'PEN',
            'glosa' => 'Intento ajeno', 'clave_idempotencia' => 'cross-company',
            'lineas' => [
                ['cuenta_contable_id' => $cuentaA, 'debe' => '1', 'haber' => '0'],
                ['cuenta_contable_id' => $cuentaB, 'debe' => '0', 'haber' => '1'],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['empresa_id', 'publicar']);
        $this->solicitud($tokenA)->postJson("/api/contabilidad/periodos/{$periodoA}/comprobantes-borrador", [
            'fecha' => '2026-12-23', 'codigo_moneda' => 'PEN', 'glosa' => 'Referencia de otra empresa',
            'clave_idempotencia' => 'cross-account', 'lineas' => [
                ['cuenta_contable_id' => $cuentaB, 'debe' => '1', 'haber' => '0'],
                ['cuenta_contable_id' => $cuentaA, 'debe' => '0', 'haber' => '1'],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['lineas']);

        $this->assertDatabaseHas('comprobantes_contables_borrador', ['id' => $borradorB, 'empresa_id' => $empresaB->getKey()]);
        $this->assertDatabaseMissing('comprobantes_contables_borrador', ['empresa_id' => $empresaA->getKey(), 'clave_idempotencia' => 'cross-account']);
    }

    public function test_periodo_cerrado_rechaza_nuevos_borradores_y_fechas_fuera_de_periodo(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $cuentaDebe = $this->crearCuenta($token, 'D100', 'Debe');
        $cuentaHaber = $this->crearCuenta($token, 'H100', 'Haber');
        $periodo = $this->crearPeriodo($token);
        $payload = [
            'fecha' => '2027-01-01', 'codigo_moneda' => 'PEN', 'glosa' => 'Fecha fuera de periodo',
            'clave_idempotencia' => 'fecha-fuera-periodo', 'lineas' => [
                ['cuenta_contable_id' => $cuentaDebe, 'debe' => '1', 'haber' => '0'],
                ['cuenta_contable_id' => $cuentaHaber, 'debe' => '0', 'haber' => '1'],
            ],
        ];
        $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/comprobantes-borrador", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['fecha']);
        $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/cerrar")->assertOk()
            ->assertJsonPath('periodo_contable.estado', 'cerrado');
        $payload['fecha'] = '2026-12-15';
        $payload['clave_idempotencia'] = 'periodo-cerrado';
        $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/comprobantes-borrador", $payload)
            ->assertStatus(409);
        $this->assertDatabaseHas('periodos_contables', ['empresa_id' => $empresa->getKey(), 'id' => $periodo, 'estado' => 'cerrado']);
        $this->assertDatabaseCount('comprobantes_contables_borrador', 0);
    }

    public function test_linea_debe_tener_exactamente_un_lado_positivo_y_se_rechaza_usuario_sin_permiso(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $debe = $this->crearCuenta($token, 'E100', 'Debe');
        $haber = $this->crearCuenta($token, 'E200', 'Haber');
        $periodo = $this->crearPeriodo($token);
        $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/comprobantes-borrador", [
            'fecha' => '2026-12-01', 'codigo_moneda' => 'PEN', 'glosa' => 'Lados inválidos', 'clave_idempotencia' => 'lado-invalido',
            'lineas' => [
                ['cuenta_contable_id' => $debe, 'debe' => '1', 'haber' => '1'],
                ['cuenta_contable_id' => $haber, 'debe' => '0', 'haber' => '0'],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['lineas.0', 'lineas.1']);

        $miembro = User::factory()->create();
        $empresa->usuarios()->attach($miembro->getKey(), ['rol' => 'lector', 'activo' => true]);
        $tokenMiembro = $this->token($miembro, $empresa, 'lector');
        $this->solicitud($tokenMiembro)->getJson('/api/contabilidad/cuentas')->assertForbidden();
        $this->solicitud($tokenMiembro)->postJson('/api/contabilidad/cuentas', ['codigo' => 'Z', 'nombre' => 'No autorizado'])->assertForbidden();
        Auth::forgetGuards();
        $this->withToken('token-invalido')->getJson('/api/contabilidad/periodos')->assertUnauthorized();
        $this->assertDatabaseCount('comprobantes_contables_borrador', 0);
    }

    public function test_plan_sin_modulo_contabilidad_bloquea_lecturas_y_la_configuracion_admite_el_modulo(): void
    {
        [$empresa, $token] = $this->prepararAdministrador();
        $suscripcion = $empresa->suscripciones()->orderByDesc('id')->first();
        $suscripcion ??= $empresa->suscripciones()->make([
            'tipo' => 'plan', 'estado' => 'activa', 'plan_nombre' => 'Plan de prueba',
            'periodicidad' => 'mensual', 'precio' => '0.00', 'moneda' => 'PEN',
        ]);
        $suscripcion->forceFill([
            'estado' => 'activa', 'plan_nombre' => 'Plan de prueba', 'limites' => ['modulos' => ['productos']],
            'fecha_inicio' => now()->subDay(), 'fecha_fin' => now()->addMonth(),
        ])->save();

        $verificador = app(VerificadorLimitesSuscripcionService::class);
        $this->assertSame(['productos'], $empresa->fresh()->suscripciones()->firstOrFail()->limites['modulos']);
        $this->assertSame(['productos'], app(SuscripcionSaasService::class)->estado($empresa->fresh())['limites']['modulos']);
        $this->assertContains('contabilidad', $verificador->modulos());
        $this->assertSame('api/contabilidad/cuentas', Request::create('/api/contabilidad/cuentas', 'GET')->path());
        $this->expectException(HttpException::class);
        $verificador->verificarModulo($empresa->fresh(), Request::create('/api/contabilidad/cuentas', 'GET'));
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa contable preliminar '.$this->documento,
            'tipo_documento' => '06', 'numero_documento' => (string) $this->documento++,
            'codigo_pais' => 'PE', 'codigo_moneda' => 'PEN', 'zona_horaria' => 'America/Lima', 'activo' => true,
        ]);
        $usuario->empresas()->attach($empresa->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarRolesInicialesService::class)->paraEmpresaNueva($empresa, $usuario);

        return [$empresa, $this->token($usuario, $empresa, 'administrador')];
    }

    /** @param list<string> $nombresPermisos @return array{User,string} */
    private function crearUsuarioConPermisos(Empresa $empresa, string $nombreRol, array $nombresPermisos): array
    {
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'lector', 'activo' => true]);
        $rol = Role::query()->create([
            'name' => $nombreRol.'-'.$empresa->getKey(),
            'guard_name' => 'web',
            'empresa_id' => $empresa->getKey(),
        ]);
        $permisos = Permission::query()->where('guard_name', 'web')->whereIn('name', $nombresPermisos)->get();
        $this->assertCount(count($nombresPermisos), $permisos);
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($empresa->getKey());
        try {
            $rol->givePermissionTo($permisos);
            $usuario->assignRole($rol);
        } finally {
            $registrar->setPermissionsTeamId(null);
        }

        return [$usuario, $this->token($usuario, $empresa, $nombreRol)];
    }

    private function token(User $usuario, Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken($nombre);
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return $token->plainTextToken;
    }

    private function crearCuenta(string $token, string $codigo, string $nombre): int
    {
        return $this->solicitud($token)->postJson('/api/contabilidad/cuentas', ['codigo' => $codigo, 'nombre' => $nombre])
            ->assertCreated()->json('cuenta_contable.id');
    }

    private function crearPeriodo(string $token): int
    {
        return $this->solicitud($token)->postJson('/api/contabilidad/periodos', ['anio' => 2026, 'mes' => 12])
            ->assertCreated()->json('periodo_contable.id');
    }

    private function crearBorrador(string $token, int $periodo, int $debe, string $key, string $importeDebe, string $importeHaber, string $moneda = 'PEN'): int
    {
        $codigoHaber = 'H'.strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $key));
        $haber = $this->crearCuenta($token, $codigoHaber, 'Haber');

        return $this->solicitud($token)->postJson("/api/contabilidad/periodos/{$periodo}/comprobantes-borrador", [
            'fecha' => '2026-12-23', 'codigo_moneda' => $moneda, 'glosa' => 'Borrador '.$key, 'clave_idempotencia' => $key,
            'lineas' => [
                ['cuenta_contable_id' => $debe, 'debe' => $importeDebe, 'haber' => '0'],
                ['cuenta_contable_id' => $haber, 'debe' => '0', 'haber' => $importeHaber],
            ],
        ])->assertCreated()->json('comprobante_contable_borrador.id');
    }

    private function solicitud(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
