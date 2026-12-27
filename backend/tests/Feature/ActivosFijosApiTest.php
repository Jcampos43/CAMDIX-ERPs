<?php

namespace Tests\Feature;

use App\Models\ActivoFijo;
use App\Models\Empresa;
use App\Models\MovimientoActivoFijo;
use App\Models\PoliticaDepreciacionActivo;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ActivosFijosApiTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    private int $secuenciaDocumento = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registrar = app(PermissionRegistrar::class);
        $this->registrar->setPermissionsTeamId(null);
        Route::prefix('api')->group(static function (): void {
            (require base_path('routes/activos_fijos.php'))();
        });
    }

    protected function tearDown(): void
    {
        $this->registrar->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_administrador_puede_registrar_listar_y_consultar_un_activo_de_su_empresa(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();

        $respuesta = $this->solicitud($token)->postJson('/api/activos-fijos', $this->datosActivo('EQ-001'))
            ->assertCreated()
            ->assertJsonPath('activo_fijo.codigo', 'EQ-001')
            ->assertJsonPath('activo_fijo.estado', 'activo')
            ->assertJsonMissingPath('activo_fijo.empresa_id');

        $id = $respuesta->json('activo_fijo.id');
        $this->solicitud($token)->getJson('/api/activos-fijos?buscar=EQ-001')
            ->assertOk()->assertJsonPath('activos_fijos.data.0.id', $id);
        $this->solicitud($token)->getJson('/api/activos-fijos/'.$id)
            ->assertOk()->assertJsonPath('activo_fijo.id', $id)
            ->assertJsonPath('activo_fijo.politica_depreciacion.metodo', 'lineal')
            ->assertJsonMissingPath('activo_fijo.empresa_id');

        $this->assertDatabaseHas('activos_fijos', ['id' => $id, 'empresa_id' => $empresa->id, 'codigo' => 'EQ-001']);
        $this->assertDatabaseHas('movimientos_activos_fijos', ['activo_fijo_id' => $id, 'tipo' => 'alta']);
    }

    public function test_activos_y_ubicaciones_estan_aislados_por_empresa_y_empresa_id_no_es_aceptado(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        $activoB = $this->crearActivo($empresaB, 'EQ-B');
        $almacenB = $empresaB->almacenes()->create(['codigo' => 'B-01', 'nombre' => 'Almacén B', 'activo' => true]);

        $this->solicitud($tokenA)->getJson('/api/activos-fijos/'.$activoB->id)->assertNotFound();
        $this->solicitud($tokenA)->postJson('/api/activos-fijos', $this->datosActivo('EQ-A', [
            'empresa_id' => $empresaB->id,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->solicitud($tokenA)->postJson('/api/activos-fijos', $this->datosActivo('EQ-A', [
            'almacen_id' => $almacenB->id,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['almacen_id']);
        $this->solicitud($tokenA)->getJson('/api/activos-fijos/ubicaciones')->assertOk()
            ->assertJsonMissing(['id' => $almacenB->id, 'nombre' => 'Almacén B']);

        $this->solicitud($tokenB)->getJson('/api/activos-fijos')->assertOk()
            ->assertJsonPath('activos_fijos.data.0.id', $activoB->id);
    }

    public function test_transferencia_baja_y_reversion_conservan_historial_y_aceptan_reintento_idempotente(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        $activo = $this->crearActivo($empresa, 'EQ-TR');
        $almacen = $empresa->almacenes()->create(['codigo' => 'DEST', 'nombre' => 'Destino', 'activo' => true]);
        $transferencia = [
            'almacen_destino_id' => $almacen->id, 'fecha' => '2026-12-01', 'motivo' => 'Traslado interno',
            'clave_idempotencia' => 'transf-eq-tr-1',
        ];

        $this->solicitud($token)->postJson('/api/activos-fijos/'.$activo->id.'/transferencias', $transferencia)
            ->assertCreated()->assertJsonPath('movimiento.tipo', 'transferencia');
        $this->solicitud($token)->postJson('/api/activos-fijos/'.$activo->id.'/transferencias', $transferencia)
            ->assertOk()->assertJsonPath('repetido', true);
        $this->assertDatabaseCount('movimientos_activos_fijos', 2);

        $baja = ['fecha' => '2026-12-02', 'motivo' => 'Equipo fuera de servicio', 'clave_idempotencia' => 'baja-eq-tr-1'];
        $this->solicitud($token)->postJson('/api/activos-fijos/'.$activo->id.'/bajas', $baja)
            ->assertCreated()->assertJsonPath('activo.estado', 'dado_baja');
        $this->solicitud($token)->postJson('/api/activos-fijos/'.$activo->id.'/bajas/revertir', [
            'fecha' => '2026-12-03', 'motivo' => 'Se verificó su recuperación', 'clave_idempotencia' => 'revertir-eq-tr-1',
        ])->assertCreated()->assertJsonPath('activo.estado', 'activo');

        $this->assertDatabaseCount('movimientos_activos_fijos', 4);
        $this->assertDatabaseHas('movimientos_activos_fijos', ['tipo' => 'reversion_baja', 'movimiento_origen_id' => 3]);
        $this->assertDatabaseHas('activos_fijos', ['id' => $activo->id, 'estado' => 'activo', 'almacen_id' => $almacen->id]);
        $this->assertDatabaseMissing('movimientos_activos_fijos', ['tipo' => 'eliminacion']);
    }

    public function test_simulacion_lineal_es_decimal_versionada_y_no_escribe_depreciacion(): void
    {
        [, , $token] = $this->prepararAdministrador();
        $respuesta = $this->solicitud($token)->postJson('/api/activos-fijos', $this->datosActivo('EQ-DEP', [
            'fecha_adquisicion' => '2025-01-15', 'valor_adquisicion' => '1200.00',
            'vida_util_meses' => 12, 'valor_residual' => '0.00',
        ]))->assertCreated();
        $activoId = (int) $respuesta->json('activo_fijo.id');
        $politicaId = (int) $respuesta->json('activo_fijo.politica_depreciacion.id');

        $this->solicitud($token)->getJson('/api/activos-fijos/'.$activoId.'/depreciacion/simulacion?politica_id='.$politicaId.'&fecha_corte=2025-03-31')
            ->assertOk()->assertJsonPath('simulacion.depreciacion_acumulada_preliminar', '200.00')
            ->assertJsonPath('simulacion.valor_libros_preliminar', '1000.00')
            ->assertJsonCount(2, 'simulacion.periodos');

        $this->assertDatabaseCount('politicas_depreciacion_activos', 1);
        $this->assertDatabaseCount('movimientos_activos_fijos', 1);
        $this->assertDatabaseMissing('movimientos_activos_fijos', ['tipo' => 'depreciacion']);
    }

    public function test_simulacion_por_porcentaje_de_saldo_es_configurable_versionada_y_no_escribe_depreciacion(): void
    {
        [, , $token] = $this->prepararAdministrador();
        $respuesta = $this->solicitud($token)->postJson('/api/activos-fijos', $this->datosActivo('EQ-SALDO', [
            'fecha_adquisicion' => '2025-01-15', 'valor_adquisicion' => '1200.00',
            'vida_util_meses' => 12, 'valor_residual' => '0.00',
            'metodo_depreciacion' => 'saldo_decreciente', 'tasa_periodica_porcentaje' => '10.00',
        ]))->assertCreated()
            ->assertJsonPath('activo_fijo.politica_depreciacion.metodo', 'saldo_decreciente')
            ->assertJsonPath('activo_fijo.politica_depreciacion.tasa_periodica_porcentaje', '10.00');
        $activoId = (int) $respuesta->json('activo_fijo.id');
        $politicaId = (int) $respuesta->json('activo_fijo.politica_depreciacion.id');

        $this->solicitud($token)->getJson('/api/activos-fijos/'.$activoId.'/depreciacion/simulacion?politica_id='.$politicaId.'&fecha_corte=2025-03-31')
            ->assertOk()->assertJsonPath('simulacion.base_depreciable_preliminar', '1200.00')
            ->assertJsonPath('simulacion.depreciacion_acumulada_preliminar', '228.00')
            ->assertJsonPath('simulacion.valor_libros_preliminar', '972.00')
            ->assertJsonPath('simulacion.periodos.0.depreciacion_preliminar', '120.00')
            ->assertJsonPath('simulacion.periodos.1.depreciacion_preliminar', '108.00');

        $this->assertDatabaseCount('politicas_depreciacion_activos', 1);
        $this->assertDatabaseCount('movimientos_activos_fijos', 1);
        $this->assertDatabaseMissing('movimientos_activos_fijos', ['tipo' => 'depreciacion']);
    }

    public function test_simulacion_de_portafolio_separa_empresas_y_pagina_sin_registrar_depreciacion(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        $primerActivo = $this->solicitud($tokenA)->postJson('/api/activos-fijos', $this->datosActivo('EQ-PORT-A1', [
            'fecha_adquisicion' => '2025-01-15', 'valor_adquisicion' => '1200.00',
        ]))->assertCreated();
        $this->solicitud($tokenA)->postJson('/api/activos-fijos/'.$primerActivo->json('activo_fijo.id').'/politicas-depreciacion', [
            'metodo_depreciacion' => 'saldo_decreciente', 'vida_util_meses' => 12,
            'tasa_periodica_porcentaje' => '10.00', 'valor_residual' => '0.00',
            'inicio_periodo' => 'mes_siguiente', 'vigente_desde' => '2025-04-01',
        ])->assertCreated();
        $this->solicitud($tokenA)->postJson('/api/activos-fijos', $this->datosActivo('EQ-PORT-A2', [
            'fecha_adquisicion' => '2025-01-15', 'valor_adquisicion' => '600.00',
            'metodo_depreciacion' => 'sin_depreciacion', 'vida_util_meses' => 0,
        ]))->assertCreated();
        $this->solicitud($tokenB)->postJson('/api/activos-fijos', $this->datosActivo('EQ-PORT-B', [
            'fecha_adquisicion' => '2025-01-15', 'valor_adquisicion' => '900.00',
        ]))->assertCreated();

        $primeraPagina = $this->solicitud($tokenA)
            ->getJson('/api/activos-fijos/depreciacion/simulacion?fecha_corte=2025-03-31&por_pagina=1')
            ->assertOk()
            ->assertJsonPath('simulaciones.total', 2)
            ->assertJsonPath('simulaciones.data.0.activo.codigo', 'EQ-PORT-A1')
            ->assertJsonPath('simulaciones.data.0.simulacion.politica.version', 1)
            ->assertJsonPath('simulaciones.data.0.simulacion.depreciacion_acumulada_preliminar', '200.00');

        $this->assertStringNotContainsString('EQ-PORT-B', json_encode($primeraPagina->json(), JSON_THROW_ON_ERROR));
        $this->solicitud($tokenA)
            ->getJson('/api/activos-fijos/depreciacion/simulacion?fecha_corte=2025-03-31&por_pagina=1&page=2')
            ->assertOk()->assertJsonPath('simulaciones.data.0.activo.codigo', 'EQ-PORT-A2')
            ->assertJsonPath('simulaciones.data.0.simulacion.depreciacion_acumulada_preliminar', '0.00');

        $this->solicitud($tokenA)
            ->getJson('/api/activos-fijos/depreciacion/simulacion?fecha_corte=2025-03-31&empresa_id='.$empresaB->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        Auth::forgetGuards();
        $this->flushHeaders();
        $this->getJson('/api/activos-fijos/depreciacion/simulacion?fecha_corte=2025-03-31')->assertUnauthorized();
        $this->assertDatabaseCount('activos_fijos', 3);
        $this->assertDatabaseCount('politicas_depreciacion_activos', 4);
        $this->assertDatabaseCount('movimientos_activos_fijos', 3);
        $this->assertDatabaseHas('activos_fijos', ['empresa_id' => $empresaA->id, 'codigo' => 'EQ-PORT-A1']);
    }

    public function test_exportacion_csv_del_portafolio_recorre_todas_las_paginas_y_respeta_el_tenant(): void
    {
        [, $empresaA, $tokenA] = $this->prepararAdministrador();
        [, $empresaB, $tokenB] = $this->prepararAdministrador();
        $activoA1 = $this->crearActivo($empresaA, 'EQ-CSV-A1');
        $this->crearActivo($empresaA, 'EQ-CSV-A2');
        $this->crearActivo($empresaB, 'EQ-CSV-B');
        $activoA1->update(['nombre' => ' =HYPERLINK("https://example.invalid")']);

        $csv = $this->solicitud($tokenA)
            ->get('/api/activos-fijos/depreciacion/simulacion/exportar?fecha_corte=2026-12-31&por_pagina=1')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->streamedContent();

        $this->assertStringContainsString("\xEF\xBB\xBFfecha_corte,codigo_activo,activo,moneda", $csv);
        $this->assertStringContainsString('EQ-CSV-A1', $csv);
        $this->assertStringContainsString('EQ-CSV-A2', $csv);
        $this->assertStringNotContainsString('EQ-CSV-B', $csv);
        $this->assertStringContainsString("' =HYPERLINK", $csv);
        $this->assertSame(3, count(array_filter(explode("\n", trim($csv))))); // Header and both company A assets.

        $this->solicitud($tokenB)
            ->getJson('/api/activos-fijos/depreciacion/simulacion/exportar?fecha_corte=2026-12-31&empresa_id='.$empresaA->id)
            ->assertUnprocessable()->assertJsonValidationErrors(['empresa_id']);
        $this->assertDatabaseCount('movimientos_activos_fijos', 3);
        $this->assertDatabaseMissing('movimientos_activos_fijos', ['tipo' => 'depreciacion']);
    }

    public function test_exportacion_de_simulacion_exige_permiso_de_simular_y_exportar(): void
    {
        [, $empresa] = $this->prepararAdministrador();
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $this->registrar->setPermissionsTeamId($empresa->id);
        try {
            $rol = Role::findOrCreate('activos-simular-sin-exportar', 'web');
            $rol->givePermissionTo(Permission::findOrCreate('activos_fijos.simular_depreciacion', 'web'));
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }
        $token = $this->crearToken($usuario, $empresa, 'solo-simula');

        $this->solicitud($token)
            ->get('/api/activos-fijos/depreciacion/simulacion/exportar?fecha_corte=2026-12-31')
            ->assertForbidden();
    }

    public function test_simulacion_por_porcentaje_de_saldo_rechaza_tasa_ausente_fuera_de_rango_o_con_precision_excesiva(): void
    {
        [, , $token] = $this->prepararAdministrador();
        $casos = [
            ['codigo' => 'EQ-TASA-1', 'tasa' => null],
            ['codigo' => 'EQ-TASA-2', 'tasa' => '0.00'],
            ['codigo' => 'EQ-TASA-3', 'tasa' => '100.01'],
            ['codigo' => 'EQ-TASA-4', 'tasa' => '10.123'],
        ];

        foreach ($casos as $caso) {
            $datos = $this->datosActivo($caso['codigo'], [
                'metodo_depreciacion' => 'saldo_decreciente',
                'tasa_periodica_porcentaje' => $caso['tasa'],
            ]);
            if ($caso['tasa'] === null) {
                unset($datos['tasa_periodica_porcentaje']);
            }

            $this->solicitud($token)->postJson('/api/activos-fijos', $datos)
                ->assertUnprocessable()->assertJsonValidationErrors(['tasa_periodica_porcentaje']);
        }

        $this->assertDatabaseCount('activos_fijos', 0);
        $this->assertDatabaseCount('politicas_depreciacion_activos', 0);
        $this->assertDatabaseCount('movimientos_activos_fijos', 0);
    }

    public function test_politica_por_porcentaje_se_guarda_como_nueva_version_y_respeta_el_valor_residual(): void
    {
        [, , $token] = $this->prepararAdministrador();
        $respuesta = $this->solicitud($token)->postJson('/api/activos-fijos', $this->datosActivo('EQ-VERSION', [
            'fecha_adquisicion' => '2025-01-15', 'valor_adquisicion' => '1200.00',
        ]))->assertCreated();
        $activoId = (int) $respuesta->json('activo_fijo.id');

        $version = $this->solicitud($token)->postJson('/api/activos-fijos/'.$activoId.'/politicas-depreciacion', [
            'metodo_depreciacion' => 'saldo_decreciente', 'vida_util_meses' => 12,
            'tasa_periodica_porcentaje' => '10.00', 'valor_residual' => '120.00',
            'inicio_periodo' => 'mes_siguiente', 'vigente_desde' => '2025-01-15',
        ])->assertCreated()->assertJsonPath('politica_depreciacion.version', 2)
            ->assertJsonPath('politica_depreciacion.metodo', 'saldo_decreciente')
            ->assertJsonPath('politica_depreciacion.tasa_periodica_porcentaje', '10.00');

        $this->solicitud($token)->getJson('/api/activos-fijos/'.$activoId.'/depreciacion/simulacion?politica_id='.$version->json('politica_depreciacion.id').'&fecha_corte=2025-03-31')
            ->assertOk()->assertJsonPath('simulacion.base_depreciable_preliminar', '1080.00')
            ->assertJsonPath('simulacion.depreciacion_acumulada_preliminar', '205.20')
            ->assertJsonPath('simulacion.valor_libros_preliminar', '994.80')
            ->assertJsonPath('simulacion.periodos.0.depreciacion_preliminar', '108.00')
            ->assertJsonPath('simulacion.periodos.1.depreciacion_preliminar', '97.20');

        $this->assertDatabaseCount('politicas_depreciacion_activos', 2);
        $this->assertDatabaseCount('movimientos_activos_fijos', 1);
    }

    public function test_activos_fijos_requieren_que_el_plan_habilite_contabilidad(): void
    {
        [, $empresa, $token] = $this->prepararAdministrador();
        $suscripcion = $empresa->suscripciones()->orderByDesc('id')->firstOrFail();
        $suscripcion->forceFill(['limites' => ['modulos' => ['productos']]])->save();

        $this->solicitud($token)->getJson('/api/activos-fijos')->assertForbidden();
        $this->solicitud($token)->getJson('/api/activos-fijos/depreciacion/simulacion?fecha_corte=2026-12-31')->assertForbidden();
    }

    public function test_usuario_sin_permiso_o_sin_token_no_puede_operar_activos_fijos(): void
    {
        [, $empresa] = $this->prepararAdministrador();
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'usuario', 'activo' => true]);
        $token = $this->crearToken($usuario, $empresa, 'sin-permiso');

        $this->solicitud($token)->getJson('/api/activos-fijos')->assertForbidden();
        Auth::forgetGuards();
        $this->withToken('token-invalido')->getJson('/api/activos-fijos')->assertUnauthorized();
    }

    /** @return array{User, Empresa, string} */
    private function prepararAdministrador(): array
    {
        $documento = '92'.str_pad((string) ++$this->secuenciaDocumento, 9, '0', STR_PAD_LEFT);
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa Activos '.$documento,
            'numero_documento' => $documento,
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->id, ['rol' => 'administrador', 'activo' => true]);
        $rol = app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $this->registrar->setPermissionsTeamId($empresa->id);
        try {
            foreach ([
                'activos_fijos.ver', 'activos_fijos.crear', 'activos_fijos.editar',
                'activos_fijos.transferir', 'activos_fijos.dar_baja',
                'activos_fijos.gestionar_depreciacion', 'activos_fijos.simular_depreciacion',
                'reportes.exportar',
            ] as $nombre) {
                $rol->givePermissionTo(Permission::findOrCreate($nombre, 'web'));
            }
            $usuario->assignRole($rol);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
            $usuario->unsetRelation('roles')->unsetRelation('permissions');
        }

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa, 'admin-'.$documento)];
    }

    private function crearActivo(Empresa $empresa, string $codigo): ActivoFijo
    {
        return $empresa->getConnection()->transaction(function () use ($empresa, $codigo): ActivoFijo {
            $activo = ActivoFijo::query()->create([
                'empresa_id' => $empresa->id, 'codigo' => $codigo, 'nombre' => 'Equipo '.$codigo,
                'categoria' => 'Equipo', 'fecha_adquisicion' => '2026-01-01', 'moneda' => 'PEN',
                'valor_adquisicion' => '1000.00', 'estado' => 'activo',
            ]);
            PoliticaDepreciacionActivo::query()->create([
                'empresa_id' => $empresa->id, 'activo_fijo_id' => $activo->id, 'version' => 1,
                'metodo' => 'sin_depreciacion', 'vida_util_meses' => 0, 'valor_residual' => '0.00',
                'inicio_periodo' => 'mes_adquisicion', 'vigente_desde' => '2026-01-01',
                'usuario_id' => $empresa->usuarios()->firstOrFail()->id,
            ]);
            MovimientoActivoFijo::query()->create([
                'empresa_id' => $empresa->id, 'activo_fijo_id' => $activo->id,
                'tipo' => 'alta', 'fecha' => '2026-01-01', 'motivo' => 'Alta para fixture de prueba',
                'usuario_id' => $empresa->usuarios()->firstOrFail()->id,
            ]);

            return $activo;
        });
    }

    private function datosActivo(string $codigo, array $reemplazos = []): array
    {
        return array_replace([
            'codigo' => $codigo, 'nombre' => 'Equipo '.$codigo, 'categoria' => 'Equipos',
            'fecha_adquisicion' => '2026-01-15', 'moneda' => 'PEN', 'valor_adquisicion' => '1200.00',
            'metodo_depreciacion' => 'lineal', 'vida_util_meses' => 12, 'valor_residual' => '0.00',
            'inicio_periodo' => 'mes_siguiente',
        ], $reemplazos);
    }

    private function crearToken(User $usuario, Empresa $empresa, string $nombre): string
    {
        $token = $usuario->createToken($nombre);
        $token->accessToken->forceFill(['empresa_id' => $empresa->id])->save();

        return $token->plainTextToken;
    }

    private function solicitud(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
