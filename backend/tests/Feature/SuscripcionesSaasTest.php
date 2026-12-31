<?php

namespace Tests\Feature;

use App\Models\AdministradorPlataforma;
use App\Models\Empresa;
use App\Models\PlanSuscripcion;
use App\Models\User;
use App\Services\ProvisionarAdministradorInicialService;
use App\Services\VerificadorLimitesSuscripcionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SuscripcionesSaasTest extends TestCase
{
    use RefreshDatabase;

    public function test_empresa_nueva_recibe_prueba_configurable_y_el_estado_se_consulta_en_su_contexto(): void
    {
        $empresa = $this->crearEmpresa();
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        $token = $this->tokenEmpresa($usuario, $empresa);

        $prueba = $empresa->suscripciones()->firstOrFail();
        $this->assertSame('prueba', $prueba->estado);
        $this->assertEquals(15, $prueba->fecha_inicio->diffInDays($prueba->fecha_fin));

        $this->withToken($token)->putJson('/api/empresa-activa', ['empresa_id' => $empresa->getKey()])->assertOk();
        $this->withToken($token)->getJson('/api/suscripcion')
            ->assertOk()
            ->assertJsonPath('suscripcion.estado', 'prueba')
            ->assertJsonPath('suscripcion.puede_escribir', true);
    }

    public function test_suscripcion_vencida_conserva_lectura_y_bloquea_escritura_en_backend(): void
    {
        $empresa = $this->crearEmpresa();
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $token = $this->tokenEmpresa($usuario, $empresa);
        $this->withToken($token)->putJson('/api/empresa-activa', ['empresa_id' => $empresa->getKey()])->assertOk();

        $empresa->suscripciones()->firstOrFail()->forceFill(['fecha_fin' => now()->subSecond()])->save();

        $this->withToken($token)->getJson('/api/suscripcion')
            ->assertOk()
            ->assertJsonPath('suscripcion.estado', 'vencida')
            ->assertJsonPath('suscripcion.puede_escribir', false)
            ->assertJsonPath('suscripcion.solo_lectura', true);
        $this->withToken($token)->getJson('/api/terceros')->assertOk();
        $this->withToken($token)->postJson('/api/cotizaciones/previsualizar', [])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/terceros', [])->assertForbidden()
            ->assertJsonPath('message', 'La suscripción no está vigente. La empresa conserva acceso de solo lectura; contacta a la administración de plataforma para renovarla.');
    }

    public function test_sin_suscripcion_no_se_permiten_escrituras_empresariales(): void
    {
        $empresa = $this->crearEmpresa();
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $usuario);
        $token = $this->tokenEmpresa($usuario, $empresa);
        $this->withToken($token)->putJson('/api/empresa-activa', ['empresa_id' => $empresa->getKey()])->assertOk();

        $empresa->suscripciones()->delete();

        $this->withToken($token)->getJson('/api/suscripcion')->assertOk()
            ->assertJsonPath('suscripcion.estado', 'sin_suscripcion')
            ->assertJsonPath('suscripcion.solo_lectura', true);
        $this->withToken($token)->postJson('/api/terceros', [])->assertForbidden();
    }

    public function test_operador_configura_planes_y_prueba_y_activa_renueva_idempotentemente(): void
    {
        $empresa = $this->crearEmpresa();
        $operador = AdministradorPlataforma::query()->create([
            'name' => 'Operador de prueba SaaS',
            'email' => 'saas-operador@example.test',
            'password' => bcrypt('ClaveSeguraDePrueba-2026'),
            'activo' => true,
        ]);
        $respuestaLogin = $this->postJson('/api/plataforma/auth/login', [
            'email' => $operador->email,
            'password' => 'ClaveSeguraDePrueba-2026',
        ])->assertOk();
        $token = $respuestaLogin->json('token');

        $respuestaPlanes = $this->withToken($token)->getJson('/api/plataforma/planes')->assertOk();
        $this->assertMatchesRegularExpression('/"limites":\{\}/', $respuestaPlanes->getContent());

        $planBasico = PlanSuscripcion::query()->where('codigo', 'basico')->firstOrFail();
        $this->withToken($token)->patchJson('/api/plataforma/planes/'.$planBasico->getKey(), [
            'nombre' => $planBasico->nombre,
            'descripcion' => $planBasico->descripcion,
            'precio_mensual' => null,
            'precio_anual' => null,
            'moneda' => $planBasico->moneda,
            'limites' => [],
            'activo' => $planBasico->activo,
            'motivo' => 'Mantener límites abiertos.',
        ])->assertOk();

        $this->withToken($token)->patchJson('/api/plataforma/configuracion-saas', [
            'dias_prueba' => 20,
            'motivo' => 'Ajuste del periodo de prueba.',
        ])->assertOk();
        $nuevaEmpresa = $this->crearEmpresa('20512345679');
        $this->assertEquals(20, $nuevaEmpresa->suscripciones()->firstOrFail()->fecha_inicio->diffInDays($nuevaEmpresa->suscripciones()->firstOrFail()->fecha_fin));

        $plan = PlanSuscripcion::query()->where('codigo', 'profesional')->firstOrFail();
        $this->withToken($token)->patchJson('/api/plataforma/planes/'.$plan->getKey(), [
            'nombre' => 'Profesional',
            'descripcion' => 'Plan de operación comercial.',
            'precio_mensual' => '49.90',
            'precio_anual' => '499.00',
            'moneda' => 'PEN',
            'limites' => [
                'usuarios' => 10, 'sucursales' => 3, 'almacenes' => 2, 'productos' => 100,
                'documentos_mensuales' => 500, 'modulos' => ['usuarios', 'terceros', 'productos'],
            ],
            'activo' => true,
            'motivo' => 'Configuración inicial de precios.',
        ])->assertOk();

        $payload = [
            'plan_id' => $plan->getKey(),
            'periodicidad' => 'mensual',
            'clave_idempotencia' => '9f42a0c2-8e81-4f73-a9fc-302d605f7c11',
            'motivo' => 'Activación manual de prueba.',
        ];
        $primera = $this->withToken($token)->postJson('/api/plataforma/empresas/'.$empresa->getKey().'/suscripciones/activar', $payload)
            ->assertCreated()->json('suscripcion.id');
        $segunda = $this->withToken($token)->postJson('/api/plataforma/empresas/'.$empresa->getKey().'/suscripciones/activar', $payload)
            ->assertCreated()->json('suscripcion.id');
        $this->assertSame($primera, $segunda);
        $this->assertSame(2, $empresa->suscripciones()->count());
        $this->assertSame(['usuarios', 'terceros', 'productos'], $empresa->suscripciones()->latest('id')->firstOrFail()->limites['modulos']);
        $this->assertDatabaseHas('auditorias_suscripcion', ['empresa_id' => $empresa->getKey(), 'accion' => 'activar_suscripcion']);
        $this->withToken($token)->getJson('/api/plataforma/suscripciones?empresa_id='.$empresa->getKey())
            ->assertOk()->assertJsonPath('suscripciones.total', 2);
    }

    public function test_usuario_empresarial_no_puede_administrar_planes_ni_suscripciones(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario, 'sanctum')
            ->getJson('/api/plataforma/planes')
            ->assertForbidden();
    }

    public function test_limites_de_membresias_y_modulos_son_por_empresa_y_se_aplican_en_backend(): void
    {
        $empresaA = $this->crearEmpresa('20512345671');
        $administradorA = User::factory()->create();
        $empresaA->usuarios()->attach($administradorA->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresaA, $administradorA);
        $tokenA = $this->tokenEmpresa($administradorA, $empresaA);
        $this->withToken($tokenA)->putJson('/api/empresa-activa', ['empresa_id' => $empresaA->getKey()])->assertOk();
        $empresaA->suscripciones()->firstOrFail()->forceFill([
            'limites' => [
                'usuarios' => 1, 'sucursales' => 0, 'almacenes' => 0, 'productos' => 0,
                'documentos_mensuales' => 0,
            ],
        ])->save();

        $this->withToken($tokenA)->postJson('/api/usuarios', [])->assertConflict()
            ->assertJsonPath('message', 'Se alcanzó el límite de usuarios del plan. Conserva los datos actuales y solicita una ampliación o renovación.');
        $this->withToken($tokenA)->postJson('/api/sucursales', [])->assertConflict();
        $this->withToken($tokenA)->postJson('/api/almacenes', [])->assertConflict();
        $this->withToken($tokenA)->postJson('/api/productos', [])->assertConflict();
        $this->withToken($tokenA)->postJson('/api/compras', [])->assertConflict();

        $empresaA->suscripciones()->firstOrFail()->forceFill([
            'limites' => [
                'usuarios' => 1, 'sucursales' => 0, 'almacenes' => 0, 'productos' => 0,
                'documentos_mensuales' => 0, 'modulos' => ['usuarios', 'terceros'],
            ],
        ])->save();
        $this->withToken($tokenA)->getJson('/api/productos')->assertForbidden()
            ->assertJsonPath('message', 'El plan de la empresa no incluye el módulo productos.');
        $this->withToken($tokenA)->getJson('/api/terceros')->assertOk();

        $empresaB = $this->crearEmpresa('20512345672');
        $administradorB = User::factory()->create();
        $empresaB->usuarios()->attach($administradorB->getKey(), ['rol' => 'administrador', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresaB, $administradorB);
        $tokenB = $this->tokenEmpresa($administradorB, $empresaB);
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB)->putJson('/api/empresa-activa', ['empresa_id' => $empresaB->getKey()])->assertOk();

        // La empresa B conserva su prueba sin cuotas configuradas; su alta llega a validación normal.
        $this->withToken($tokenB)->postJson('/api/usuarios', [])->assertUnprocessable();
        $this->assertSame(1, $empresaA->empresaUsuarios()->where('activo', true)->count());
        $this->assertSame(1, $empresaB->empresaUsuarios()->where('activo', true)->count());
    }

    public function test_reduccion_del_limite_conserva_membresia_inactiva_y_bloquea_su_reactivacion(): void
    {
        $empresa = $this->crearEmpresa('20512345673');
        $administrador = User::factory()->create();
        $miembro = User::factory()->create();
        $empresa->usuarios()->attach($administrador->getKey(), ['rol' => 'administrador', 'activo' => true]);
        $empresa->usuarios()->attach($miembro->getKey(), ['rol' => 'usuario', 'activo' => true]);
        app(ProvisionarAdministradorInicialService::class)->ejecutar($empresa, $administrador);
        $token = $this->tokenEmpresa($administrador, $empresa);
        $this->withToken($token)->putJson('/api/empresa-activa', ['empresa_id' => $empresa->getKey()])->assertOk();

        $this->withToken($token)
            ->patchJson('/api/usuarios/'.$miembro->getKey().'/membresia', ['activo' => false])
            ->assertOk()
            ->assertJsonPath('membresia.membresia.activa', false);

        $empresa->suscripciones()->firstOrFail()->forceFill([
            'limites' => ['usuarios' => 1],
        ])->save();

        $this->withToken($token)
            ->patchJson('/api/usuarios/'.$miembro->getKey().'/membresia', ['activo' => true])
            ->assertConflict()
            ->assertJsonPath('message', 'Se alcanzó el límite de usuarios del plan. Conserva los datos actuales y solicita una ampliación o renovación.');

        $this->assertDatabaseHas('empresa_usuario', [
            'empresa_id' => $empresa->getKey(),
            'user_id' => $miembro->getKey(),
            'activo' => false,
        ]);
        $this->assertSame(1, $empresa->empresaUsuarios()->where('activo', true)->count());
    }

    public function test_limite_mensual_respeta_el_fin_de_mes_local_al_iniciar_el_horario_de_verano(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-03-15 12:00:00', 'UTC'));
        $empresa = $this->empresaConOrdenCreadaEn('2026-04-01 04:30:00');

        app(VerificadorLimitesSuscripcionService::class)->exigirCapacidad($empresa, 'documentos_mensuales');

        $this->assertSame(1, DB::table('ordenes_compra')->where('empresa_id', $empresa->getKey())->count());
    }

    public function test_limite_mensual_incluye_la_hora_adicional_al_terminar_el_horario_de_verano(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-15 12:00:00', 'UTC'));
        $empresa = $this->empresaConOrdenCreadaEn('2026-12-01 04:30:00');

        $this->expectException(HttpException::class);

        app(VerificadorLimitesSuscripcionService::class)->exigirCapacidad($empresa, 'documentos_mensuales');
    }

    public function test_limite_mensual_incluye_el_ultimo_instante_del_mes_sin_horario_de_verano(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 12:00:00', 'UTC'));
        $empresa = $this->empresaConOrdenCreadaEn('2026-07-01 04:59:59', 'America/Lima');
        $empresa->suscripciones()->firstOrFail()->forceFill([
            'limites' => ['documentos_mensuales' => 1],
        ])->save();

        $this->expectException(HttpException::class);

        app(VerificadorLimitesSuscripcionService::class)->exigirCapacidad($empresa, 'documentos_mensuales');
    }

    public function test_limite_mensual_excluye_el_inicio_del_mes_siguiente_sin_horario_de_verano(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 12:00:00', 'UTC'));
        $empresa = $this->empresaConOrdenCreadaEn('2026-07-01 05:00:00', 'America/Lima');
        $empresa->suscripciones()->firstOrFail()->forceFill([
            'limites' => ['documentos_mensuales' => 1],
        ])->save();

        app(VerificadorLimitesSuscripcionService::class)->exigirCapacidad($empresa, 'documentos_mensuales');

        $this->assertSame(1, DB::table('ordenes_compra')->where('empresa_id', $empresa->getKey())->count());
    }

    public function test_limite_mensual_tolera_tablas_documentales_ausentes_en_esquema_parcial(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-18 12:00:00', 'UTC'));
        $empresa = $this->empresaConOrdenCreadaEn('2026-12-10 12:00:00');
        $empresa->suscripciones()->firstOrFail()->forceFill([
            'limites' => ['documentos_mensuales' => 2],
        ])->save();
        Schema::dropIfExists('ordenes_produccion');

        app(VerificadorLimitesSuscripcionService::class)->exigirCapacidad($empresa, 'documentos_mensuales');

        $this->assertSame(1, DB::table('ordenes_compra')->where('empresa_id', $empresa->getKey())->count());
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function crearEmpresa(string $documento = '20512345678'): Empresa
    {
        return Empresa::query()->create([
            'razon_social' => 'Empresa de suscripciones '.$documento,
            'tipo_documento' => '06',
            'numero_documento' => $documento,
            'codigo_pais' => 'PE',
            'codigo_moneda' => 'PEN',
            'zona_horaria' => 'America/Lima',
            'activo' => true,
        ]);
    }

    private function tokenEmpresa(User $usuario, Empresa $empresa): string
    {
        $token = $usuario->createToken('suscripcion-test');
        PersonalAccessToken::query()->whereKey($token->accessToken->getKey())->update(['empresa_id' => $empresa->getKey()]);

        return $token->plainTextToken;
    }

    private function empresaConOrdenCreadaEn(string $fechaCreacionUtc, string $zonaHoraria = 'America/New_York'): Empresa
    {
        $empresa = $this->crearEmpresa('205'.random_int(10000000, 99999999));
        $empresa->forceFill(['zona_horaria' => $zonaHoraria])->save();
        $usuario = User::factory()->create();
        $empresa->usuarios()->attach($usuario->getKey(), ['rol' => 'administrador', 'activo' => true]);
        $empresa->suscripciones()->firstOrFail()->forceFill([
            'limites' => ['documentos_mensuales' => 1],
        ])->save();

        $proveedor = $empresa->terceros()->create([
            'razon_social' => 'Proveedor de prueba DST',
            'es_proveedor' => true,
            'activo' => true,
        ]);
        $fecha = CarbonImmutable::parse($fechaCreacionUtc, 'UTC');

        DB::table('ordenes_compra')->insert([
            'empresa_id' => $empresa->getKey(),
            'tercero_id' => $proveedor->getKey(),
            'usuario_solicita_id' => $usuario->getKey(),
            'numero' => 'OC-DST-'.$empresa->getKey(),
            'fecha' => $fecha->toDateString(),
            'moneda' => 'PEN',
            'estado' => 'borrador',
            'subtotal' => '0',
            'created_at' => $fecha,
            'updated_at' => $fecha,
        ]);

        return $empresa;
    }
}
