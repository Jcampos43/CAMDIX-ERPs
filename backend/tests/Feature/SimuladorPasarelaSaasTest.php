<?php

namespace Tests\Feature;

use App\Contracts\PasarelaSaasPruebaAdapter;
use App\Models\AdministradorPlataforma;
use App\Models\Empresa;
use App\Models\PlanSuscripcion;
use App\Models\SuscripcionEmpresa;
use App\Services\SuscripcionSaasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class SimuladorPasarelaSaasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'saas_simulador.habilitado' => true,
            'saas_simulador.clave_firma' => 'clave-ficticia-solo-pruebas-erp-2026-4f95144a',
            'saas_simulador.empresas_permitidas' => [],
        ]);
        Route::prefix('api')->group(static function (): void {
            (require base_path('routes/saas_pasarela_prueba.php'))();
        });
    }

    public function test_simulador_esta_deshabilitado_por_defecto_y_tambien_fuera_de_local_testing(): void
    {
        $operador = $this->crearOperador();
        $token = $this->token($operador);
        $empresa = $this->crearEmpresa();
        $datos = $this->datosRenovacion($empresa);

        config(['saas_simulador.habilitado' => false]);
        $this->withToken($token)->getJson('/api/plataforma/pasarela-prueba/estado')
            ->assertOk()
            ->assertJsonPath('simulador.habilitado', false)
            ->assertJsonPath('simulador.sin_cobros', true);
        $this->withToken($token)->postJson('/api/plataforma/pasarela-prueba/simular', $datos)->assertNotFound();

        config(['saas_simulador.habilitado' => true, 'saas_simulador.empresas_permitidas' => []]);
        $this->app['env'] = 'testing';
        $this->withToken($token)->getJson('/api/plataforma/pasarela-prueba/estado')
            ->assertOk()
            ->assertJsonPath('simulador.habilitado', false);
        $this->withToken($token)->postJson('/api/plataforma/pasarela-prueba/simular', $datos)->assertNotFound();

        config([
            'saas_simulador.empresas_permitidas' => [$empresa->getKey()],
            'database.connections.'.config('database.default').'.database' => 'camdix_erp',
        ]);
        $this->withToken($token)->getJson('/api/plataforma/pasarela-prueba/estado')
            ->assertOk()
            ->assertJsonPath('simulador.habilitado', false);
        $this->withToken($token)->postJson('/api/plataforma/pasarela-prueba/simular', $datos)->assertNotFound();

        config(['saas_simulador.habilitado' => true]);
        $this->app['env'] = 'production';
        $this->withToken($token)->postJson('/api/plataforma/pasarela-prueba/simular', $datos)->assertNotFound();

        $this->assertDatabaseCount('eventos_pasarela_saas_prueba', 0);
        $this->assertDatabaseCount('suscripciones_empresa', 1);
    }

    public function test_webhook_rechaza_firma_invalida_sin_mutar_suscripcion_ni_eventos(): void
    {
        $operador = $this->crearOperador();
        $empresa = $this->crearEmpresa();
        $contenido = json_encode($this->datosRenovacion($empresa), JSON_THROW_ON_ERROR);
        $token = $this->token($operador);

        $this->withToken($token)
            ->call('POST', '/api/plataforma/pasarela-prueba/webhook', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$token,
                'HTTP_X_SAAS_PRUEBA_FIRMA' => str_repeat('0', 64),
            ], $contenido)
            ->assertUnauthorized();

        $this->assertDatabaseCount('eventos_pasarela_saas_prueba', 0);
        $this->assertDatabaseCount('suscripciones_empresa', 1);
    }

    public function test_webhook_procesa_un_mensaje_hmac_valido_sin_devolver_la_firma(): void
    {
        $operador = $this->crearOperador();
        $empresa = $this->crearEmpresa();
        $datos = $this->datosRenovacion($empresa);
        $mensaje = [
            'proveedor' => 'simulador_local',
            'evento_id' => $datos['evento_id'],
            'tipo_evento' => $datos['tipo_evento'],
            'empresa_id' => $datos['empresa_id'],
            'plan_id' => $datos['plan_id'],
            'periodicidad' => $datos['periodicidad'],
        ];
        $adapter = app(PasarelaSaasPruebaAdapter::class);
        $contenido = $adapter->serializar($mensaje);
        $firma = $adapter->firmar($contenido);
        $token = $this->token($operador);

        $respuesta = $this->withToken($token)
            ->call('POST', '/api/plataforma/pasarela-prueba/webhook', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$token,
                'HTTP_X_SAAS_PRUEBA_FIRMA' => $firma,
            ], $contenido)
            ->assertCreated()
            ->assertJsonPath('evento.simulacion', true);

        $this->assertStringNotContainsString($firma, $respuesta->getContent());
        $this->assertDatabaseCount('eventos_pasarela_saas_prueba', 1);
        $this->assertDatabaseCount('suscripciones_empresa', 2);
    }

    public function test_renovacion_simulada_es_idempotente_y_el_evento_guarda_solo_resultado_seguro(): void
    {
        $operador = $this->crearOperador();
        $empresa = $this->crearEmpresa();
        $datos = $this->datosRenovacion($empresa);
        $token = $this->token($operador);

        $primera = $this->withToken($token)->postJson('/api/plataforma/pasarela-prueba/simular', $datos)
            ->assertCreated()
            ->assertJsonPath('evento.simulacion', true)
            ->assertJsonPath('evento.repetido', false)
            ->json('evento.suscripcion.id');
        $segunda = $this->withToken($token)->postJson('/api/plataforma/pasarela-prueba/simular', $datos)
            ->assertOk()
            ->assertJsonPath('evento.repetido', true)
            ->json('evento.suscripcion.id');

        $this->assertSame($primera, $segunda);
        $this->assertDatabaseCount('suscripciones_empresa', 2);
        $this->assertDatabaseCount('eventos_pasarela_saas_prueba', 1);
        $this->assertDatabaseHas('auditorias_suscripcion', [
            'empresa_id' => $empresa->getKey(),
            'accion' => 'renovar_suscripcion',
        ]);
        $this->assertStringNotContainsString('clave-ficticia-solo-pruebas', json_encode(
            $this->getJson('/api/plataforma/pasarela-prueba/eventos?empresa_id='.$empresa->getKey())->assertOk()->json(),
            JSON_THROW_ON_ERROR,
        ));
    }

    public function test_replay_con_otro_payload_devuelve_conflicto_sin_una_segunda_renovacion(): void
    {
        $operador = $this->crearOperador();
        $empresa = $this->crearEmpresa();
        $datos = $this->datosRenovacion($empresa);
        $token = $this->token($operador);
        $this->withToken($token)->postJson('/api/plataforma/pasarela-prueba/simular', $datos)->assertCreated();
        $datos['periodicidad'] = 'anual';

        $this->withToken($token)->postJson('/api/plataforma/pasarela-prueba/simular', $datos)
            ->assertConflict()
            ->assertJsonPath('message', 'El identificador del evento ya fue usado con otro contenido.');

        $this->assertDatabaseCount('suscripciones_empresa', 2);
        $this->assertDatabaseCount('eventos_pasarela_saas_prueba', 1);
    }

    public function test_cancelacion_al_fin_de_periodo_conserva_escritura_hasta_fecha_fin_y_luego_pasa_a_solo_lectura(): void
    {
        $operador = $this->crearOperador();
        $empresa = $this->crearEmpresa();
        $suscripcion = $this->crearSuscripcion($empresa, now()->addDays(5));
        $this->permitirEmpresa($empresa);
        $datos = [
            'evento_id' => '1580419d-f4e0-4cd0-918f-93c14ff6f818',
            'tipo_evento' => 'suscripcion.cancelada',
            'empresa_id' => $empresa->getKey(),
            'suscripcion_empresa_id' => $suscripcion->getKey(),
            'modo_cancelacion' => 'fin_periodo',
        ];

        $this->withToken($this->token($operador))->postJson('/api/plataforma/pasarela-prueba/simular', $datos)
            ->assertCreated()
            ->assertJsonPath('evento.suscripcion.estado', 'cancelacion_pendiente');
        $this->assertTrue(app(SuscripcionSaasService::class)->estado($empresa->fresh())['puede_escribir']);
        $this->assertDatabaseHas('auditorias_suscripcion', ['accion' => 'simular_cancelacion_fin_periodo']);

        $this->travelTo($suscripcion->fecha_fin);
        $estado = app(SuscripcionSaasService::class)->estado($empresa->fresh());
        $this->assertFalse($estado['puede_escribir']);
        $this->assertSame('cancelada', $estado['estado']);
        $this->assertDatabaseHas('suscripciones_empresa', [
            'id' => $suscripcion->getKey(),
            'estado' => 'cancelacion_pendiente',
            'fecha_fin' => $suscripcion->fecha_fin->format('Y-m-d H:i:s'),
        ]);
    }

    public function test_cancelacion_inmediata_es_explicita_bloquea_escrituras_y_conserva_la_suscripcion(): void
    {
        $operador = $this->crearOperador();
        $empresa = $this->crearEmpresa();
        $finOriginal = now()->addDays(10)->startOfSecond();
        $suscripcion = $this->crearSuscripcion($empresa, $finOriginal);
        $this->permitirEmpresa($empresa);

        $this->withToken($this->token($operador))->postJson('/api/plataforma/pasarela-prueba/simular', [
            'evento_id' => '0ee5198b-87c4-405f-a5e2-6f4afce0780b',
            'tipo_evento' => 'suscripcion.cancelada',
            'empresa_id' => $empresa->getKey(),
            'suscripcion_empresa_id' => $suscripcion->getKey(),
            'modo_cancelacion' => 'inmediata',
        ])->assertCreated()->assertJsonPath('evento.suscripcion.estado', 'cancelada');

        $this->assertFalse(app(SuscripcionSaasService::class)->estado($empresa->fresh())['puede_escribir']);
        $this->assertSame(2, $empresa->suscripciones()->count());
        $this->assertSame('inmediata', $suscripcion->fresh()->cancelacion_modo);
        $this->assertTrue($suscripcion->fresh()->fecha_fin->equalTo($finOriginal));
        $this->assertDatabaseHas('auditorias_suscripcion', ['accion' => 'simular_cancelacion_inmediata']);
    }

    public function test_no_puede_cancelar_suscripcion_de_otra_empresa_y_no_registra_evento(): void
    {
        $operador = $this->crearOperador();
        $empresaA = $this->crearEmpresa();
        $empresaB = $this->crearEmpresa();
        $suscripcionB = $this->crearSuscripcion($empresaB, now()->addDays(5));
        $this->permitirEmpresa($empresaA);

        $this->withToken($this->token($operador))->postJson('/api/plataforma/pasarela-prueba/simular', [
            'evento_id' => '71ec07ab-d242-4413-a854-badd8103277a',
            'tipo_evento' => 'suscripcion.cancelada',
            'empresa_id' => $empresaA->getKey(),
            'suscripcion_empresa_id' => $suscripcionB->getKey(),
            'modo_cancelacion' => 'fin_periodo',
        ])->assertNotFound();

        $this->assertSame('activa', $suscripcionB->fresh()->estado);
        $this->assertDatabaseCount('eventos_pasarela_saas_prueba', 0);
    }

    private function crearOperador(): AdministradorPlataforma
    {
        return AdministradorPlataforma::query()->create([
            'name' => 'Operador simulador local',
            'email' => 'saas-sandbox-'.fake()->unique()->safeEmail(),
            'password' => bcrypt('Clave-ficticia-del-simulador-2026'),
            'activo' => true,
        ]);
    }

    private function token(AdministradorPlataforma $operador): string
    {
        $creado = $operador->createToken('simulador-saas-test');
        PersonalAccessToken::query()->whereKey($creado->accessToken->getKey())->update(['empresa_id' => null]);

        return $creado->plainTextToken;
    }

    private function crearEmpresa(): Empresa
    {
        $documento = (string) random_int(20000000000, 20999999999);

        return Empresa::query()->create([
            'razon_social' => 'Empresa simulador '.$documento,
            'tipo_documento' => '06',
            'numero_documento' => $documento,
            'codigo_pais' => 'PE',
            'codigo_moneda' => 'PEN',
            'zona_horaria' => 'America/Lima',
            'activo' => true,
        ]);
    }

    /** @return array<string, mixed> */
    private function datosRenovacion(Empresa $empresa): array
    {
        $this->permitirEmpresa($empresa);
        $plan = PlanSuscripcion::query()->where('codigo', 'profesional')->firstOrFail();
        $plan->forceFill(['precio_mensual' => '49.90', 'activo' => true])->save();

        return [
            'evento_id' => 'd58c3550-e83f-41c4-87c5-8e351de8705e',
            'tipo_evento' => 'suscripcion.renovada',
            'empresa_id' => $empresa->getKey(),
            'plan_id' => $plan->getKey(),
            'periodicidad' => 'mensual',
        ];
    }

    private function crearSuscripcion(Empresa $empresa, mixed $fechaFin): SuscripcionEmpresa
    {
        return $empresa->suscripciones()->create([
            'tipo' => 'plan',
            'estado' => 'activa',
            'plan_nombre' => 'Profesional ficticio',
            'periodicidad' => 'mensual',
            'precio' => '49.90',
            'moneda' => 'PEN',
            'limites' => ['usuarios' => 5],
            'fecha_inicio' => now()->startOfSecond(),
            'fecha_fin' => $fechaFin,
        ]);
    }

    private function permitirEmpresa(Empresa $empresa): void
    {
        config(['saas_simulador.empresas_permitidas' => [$empresa->getKey()]]);
    }
}
