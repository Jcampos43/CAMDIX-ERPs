<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\TipoCambioOficial;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TiposCambioApiTest extends TestCase
{
    use RefreshDatabase;

    private PermissionRegistrar $registrar;

    private int $documento = 93371000000;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-28 12:00:00');
        $this->registrar = app(PermissionRegistrar::class);
        $this->registrar->setPermissionsTeamId(null);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->registrar->setPermissionsTeamId(null);
        parent::tearDown();
    }

    public function test_consulta_automatica_guarda_la_publicacion_oficial_y_reutiliza_la_fecha_almacenada(): void
    {
        [, , $token] = $this->prepararAdministrador();
        $llamadas = 0;
        Http::fake(function () use (&$llamadas) {
            $llamadas++;

            return Http::response($this->respuestaBcrp([
                ['name' => '24.Dic.26', 'values' => ['3.410', '3.420']],
                ['name' => '26.Dic.26', 'values' => ['3.415', '3.425']],
            ]));
        });

        $this->solicitudConToken($token)->getJson('/api/tipos-cambio?fecha=2026-12-26&desde=2026-12-01&hasta=2026-12-28')
            ->assertOk()
            ->assertJsonPath('consulta.estado', 'publicada')
            ->assertJsonPath('consulta.fecha_publicada', '2026-12-26')
            ->assertJsonPath('consulta.tasa_compra', '3.4150000000')
            ->assertJsonPath('consulta.tasa_venta', '3.4250000000')
            ->assertJsonPath('consulta.fuente', 'BCRPData-SBS')
            ->assertJsonPath('historial.data.0.serie_compra', 'PD04639PD')
            ->assertJsonPath('historial.data.0.serie_venta', 'PD04640PD');

        $this->solicitudConToken($token)->getJson('/api/tipos-cambio?fecha=2026-12-26&desde=2026-12-01&hasta=2026-12-28')
            ->assertOk()
            ->assertJsonPath('consulta.tasa_venta', '3.4250000000');

        $this->assertSame(1, $llamadas);
        $this->assertDatabaseCount('tipos_cambio_oficiales', 2);
    }

    public function test_fecha_sin_publicacion_se_distingue_y_muestra_la_tasa_anterior_con_su_fecha_real(): void
    {
        [, , $token] = $this->prepararAdministrador();
        Http::fake([
            'https://estadisticas.bcrp.gob.pe/estadisticas/series/api/PD04639PD-PD04640PD/json/*' => Http::response($this->respuestaBcrp([
                ['name' => '24.Dic.26', 'values' => ['3.410', '3.420']],
                ['name' => '25.Dic.26', 'values' => ['n.d.', 'n.d.']],
                ['name' => '26.Dic.26', 'values' => ['3.415', '3.425']],
                ['name' => '28.Dic.26', 'values' => ['n.d.', 'n.d.']],
            ])),
        ]);

        $this->solicitudConToken($token)->getJson('/api/tipos-cambio?fecha=2026-12-28&desde=2026-12-01&hasta=2026-12-28')
            ->assertOk()
            ->assertJsonPath('consulta.estado', 'sin_publicacion')
            ->assertJsonPath('consulta.tasa_venta', null)
            ->assertJsonPath('consulta.fecha_publicada', null)
            ->assertJsonPath('consulta.publicacion_anterior.fecha', '2026-12-26')
            ->assertJsonPath('consulta.publicacion_anterior.tasa_venta', '3.4250000000');

        $this->assertDatabaseCount('tipos_cambio_oficiales', 2);
    }

    public function test_asocia_compra_y_venta_por_nombre_cuando_bcrpdata_entrega_venta_primero(): void
    {
        [, , $token] = $this->prepararAdministrador();
        Http::fake([
            'https://estadisticas.bcrp.gob.pe/estadisticas/series/api/PD04639PD-PD04640PD/json/*' => Http::response([
                'config' => ['title' => 'Tipo de cambio', 'series' => [
                    ['name' => 'Tipo de cambio - TC Sistema bancario SBS (S/ por US$) - Venta', 'dec' => '3'],
                    ['name' => 'Tipo de cambio - TC Sistema bancario SBS (S/ por US$) - Compra', 'dec' => '3'],
                ]],
                'periods' => [['name' => '26.Dic.26', 'values' => ['3.425', '3.415']]],
            ]),
        ]);

        $this->solicitudConToken($token)->getJson('/api/tipos-cambio?fecha=2026-12-26')
            ->assertOk()
            ->assertJsonPath('consulta.tasa_compra', '3.4150000000')
            ->assertJsonPath('consulta.tasa_venta', '3.4250000000');
    }

    public function test_falla_de_conexion_no_reutiliza_una_tasa_anterior_como_si_estuviera_vigente(): void
    {
        [, , $token] = $this->prepararAdministrador();
        TipoCambioOficial::query()->create([
            'fecha' => '2026-12-24',
            'moneda_origen' => 'USD',
            'moneda_destino' => 'PEN',
            'tasa_compra' => '3.4100000000',
            'tasa_venta' => '3.4200000000',
            'fuente' => 'BCRPData-SBS',
            'url_fuente' => 'https://estadisticas.bcrp.gob.pe/estadisticas/series/api/PD04639PD-PD04640PD/json',
            'serie_compra' => 'PD04639PD',
            'serie_venta' => 'PD04640PD',
            'fecha_actualizacion' => now(),
        ]);
        Http::fake([
            'https://estadisticas.bcrp.gob.pe/estadisticas/series/api/PD04639PD-PD04640PD/json/*' => Http::response('', 503),
        ]);

        $this->solicitudConToken($token)->getJson('/api/tipos-cambio?fecha=2026-12-28')
            ->assertStatus(503)
            ->assertJsonPath('code', 'fuente_tipo_cambio_no_disponible');
    }

    public function test_actualizacion_manual_solo_sincroniza_desde_la_fuente_y_rechaza_tasas_del_cliente(): void
    {
        [, , $token] = $this->prepararAdministrador();
        Http::fake([
            'https://estadisticas.bcrp.gob.pe/estadisticas/series/api/PD04639PD-PD04640PD/json/*' => Http::response($this->respuestaBcrp([
                ['name' => '24.Dic.26', 'values' => ['3.410', '3.420']],
                ['name' => '26.Dic.26', 'values' => ['3.415', '3.425']],
            ])),
        ]);

        $this->solicitudConToken($token)->postJson('/api/tipos-cambio/actualizar', [
            'anio' => 2026,
            'mes' => 12,
        ])->assertOk()
            ->assertJsonPath('actualizacion.fuente', 'BCRPData-SBS')
            ->assertJsonPath('actualizacion.filas_publicadas', 2);

        $this->solicitudConToken($token)->postJson('/api/tipos-cambio/actualizar', [
            'anio' => 2026,
            'mes' => 12,
        ])->assertOk();

        $this->solicitudConToken($token)->postJson('/api/tipos-cambio/actualizar', [
            'anio' => 2026,
            'mes' => 12,
            'tasa_compra' => '1.0000000000',
            'tasa_venta' => '1.0000000000',
        ])->assertUnprocessable()->assertJsonValidationErrors(['tasa_compra', 'tasa_venta']);

        $this->assertDatabaseCount('tipos_cambio_oficiales', 2);
    }

    public function test_comando_automatico_sincroniza_el_periodo_actual_con_el_servicio_compartido(): void
    {
        Http::fake([
            'https://estadisticas.bcrp.gob.pe/estadisticas/series/api/PD04639PD-PD04640PD/json/*' => Http::response($this->respuestaBcrp([
                ['name' => '26.Dic.26', 'values' => ['3.415', '3.425']],
            ])),
        ]);

        $this->artisan('camdix:tipos-cambio:actualizar')
            ->expectsOutputToContain('Historial de tipos de cambio sincronizado desde BCRPData.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('tipos_cambio_oficiales', [
            'fecha' => '2026-12-26',
            'tasa_venta' => '3.4250000000',
        ]);
    }

    public function test_endpoints_exigen_autenticacion_contexto_y_permisos_de_configuracion(): void
    {
        $this->getJson('/api/tipos-cambio?fecha=2026-12-26')->assertUnauthorized();
        $usuario = User::factory()->create();
        $tokenSinEmpresa = $usuario->createToken('sin-contexto')->plainTextToken;
        $this->solicitudConToken($tokenSinEmpresa)->getJson('/api/tipos-cambio?fecha=2026-12-26')->assertStatus(409);

        [, $empresa] = $this->prepararAdministrador();
        $consulta = User::factory()->create();
        $empresa->usuarios()->attach($consulta->getKey(), ['rol' => 'usuario', 'activo' => true]);
        $tokenConsulta = $this->crearToken($consulta, $empresa);

        $this->solicitudConToken($tokenConsulta)->getJson('/api/tipos-cambio?fecha=2026-12-26')->assertForbidden();
        $this->solicitudConToken($tokenConsulta)->postJson('/api/tipos-cambio/actualizar', ['anio' => 2026, 'mes' => 12])->assertForbidden();

        $comprador = User::factory()->create();
        $empresa->usuarios()->attach($comprador->getKey(), ['rol' => 'usuario', 'activo' => true]);
        $permisoCompras = Permission::findOrCreate('compras.facturas.ver', 'web');
        $rolCompras = Role::query()->create([
            'empresa_id' => $empresa->getKey(),
            'name' => 'consulta facturas tipo cambio',
            'guard_name' => 'web',
        ]);
        $rolCompras->givePermissionTo($permisoCompras);
        $this->registrar->setPermissionsTeamId($empresa->getKey());
        try {
            $comprador->assignRole($rolCompras);
        } finally {
            $this->registrar->setPermissionsTeamId(null);
        }
        $tokenCompras = $this->crearToken($comprador, $empresa);
        Http::fake([
            'https://estadisticas.bcrp.gob.pe/estadisticas/series/api/PD04639PD-PD04640PD/json/*' => Http::response($this->respuestaBcrp([
                ['name' => '26.Dic.26', 'values' => ['3.415', '3.425']],
            ])),
        ]);
        $this->solicitudConToken($tokenCompras)->getJson('/api/tipos-cambio?fecha=2026-12-26')
            ->assertOk()
            ->assertJsonPath('consulta.tasa_venta', '3.4250000000');
    }

    public function test_endpoints_informan_si_falta_el_esquema_sin_exponer_sql_ni_detalles_de_la_base(): void
    {
        [, , $token] = $this->prepararAdministrador();
        Schema::dropIfExists('tipos_cambio_oficiales');

        $this->solicitudConToken($token)->getJson('/api/tipos-cambio?fecha=2026-12-26')
            ->assertStatus(503)
            ->assertJsonPath('code', 'tipo_cambio_esquema_no_disponible')
            ->assertJsonMissingPath('exception')
            ->assertJsonMissingPath('sql');

        $this->solicitudConToken($token)->postJson('/api/tipos-cambio/actualizar', [
            'anio' => 2026,
            'mes' => 12,
        ])->assertStatus(503)->assertJsonPath('code', 'tipo_cambio_esquema_no_disponible');

        $respuesta = $this->solicitudConToken($token)->getJson('/api/tipos-cambio?fecha=2026-12-26');
        $this->assertStringNotContainsString('SQLSTATE', $respuesta->getContent());
        $this->assertStringNotContainsString('select * from', strtolower($respuesta->getContent()));
        $this->assertStringNotContainsString('camdix_erp_demo', strtolower($respuesta->getContent()));
    }

    /** @param list<array{name: string, values: list<string>}> $periodos
     * @return array<string, mixed>
     */
    private function respuestaBcrp(array $periodos): array
    {
        return [
            'config' => ['title' => 'Tipo de cambio', 'series' => [
                ['name' => 'Tipo de cambio - TC Sistema bancario SBS (S/ por US$) - Compra', 'dec' => '3'],
                ['name' => 'Tipo de cambio - TC Sistema bancario SBS (S/ por US$) - Venta', 'dec' => '3'],
            ]],
            'periods' => $periodos,
        ];
    }

    private function prepararAdministrador(): array
    {
        $usuario = User::factory()->create();
        $empresa = Empresa::create([
            'razon_social' => 'Empresa Tipo Cambio '.$this->documento,
            'numero_documento' => (string) $this->documento++,
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);

        return [$usuario, $empresa, $this->crearToken($usuario, $empresa)];
    }

    private function crearToken(User $usuario, Empresa $empresa): string
    {
        $token = $usuario->createToken('tipo-cambio');
        $token->accessToken->forceFill(['empresa_id' => $empresa->getKey()])->save();

        return $token->plainTextToken;
    }

    private function solicitudConToken(string $token): self
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }
}
