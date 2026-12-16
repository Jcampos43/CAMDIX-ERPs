<?php

namespace Tests\Feature;

use App\Models\AdministradorPlataforma;
use App\Models\AuditoriaPlataforma;
use App\Models\Empresa;
use App\Models\EmpresaUsuario;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class PlataformaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_operador_inicia_sesion_con_pat_de_plataforma_de_ocho_horas_y_cierra_su_sesion(): void
    {
        $operador = $this->crearOperador();

        $respuesta = $this->postJson('/api/plataforma/auth/login', [
            'email' => $operador->email,
            'password' => 'ClaveSeguraDePrueba-2026',
            'device_name' => 'portal-admin',
        ])->assertOk()
            ->assertJsonStructure(['message', 'administrador' => ['id', 'name', 'email'], 'token'])
            ->assertJsonMissingPath('administrador.password');

        $token = $respuesta->json('token');
        $registro = PersonalAccessToken::findToken($token);

        $this->assertNotNull($registro);
        $this->assertNull($registro->empresa_id);
        $this->assertSame('App\\Models\\AdministradorPlataforma', $registro->tokenable_type);
        $this->assertNotNull($registro->expires_at);
        $this->assertTrue($registro->expires_at->greaterThan(now()->addHours(7)));

        $this->withToken($token)->getJson('/api/plataforma/auth/me')
            ->assertOk()
            ->assertJsonPath('administrador.id', $operador->getKey());

        $this->withToken($token)->postJson('/api/plataforma/auth/logout')->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $registro->getKey()]);
    }

    public function test_login_normaliza_el_correo_como_el_provisionamiento_por_consola(): void
    {
        $operador = $this->crearOperador(['email' => 'operador-normalizado@plataforma.test']);

        $this->postJson('/api/plataforma/auth/login', [
            'email' => mb_strtoupper($operador->email),
            'password' => 'ClaveSeguraDePrueba-2026',
        ])->assertOk()
            ->assertJsonPath('administrador.email', $operador->email)
            ->assertJsonStructure(['token']);
    }

    public function test_pat_existente_deja_de_autorizar_al_operador_despues_de_desactivarlo(): void
    {
        $operador = $this->crearOperador();
        $token = $operador->createToken('sesion previa', ['*'], now()->addHours(8));
        $otraSesion = $operador->createToken('otra sesion', ['*'], now()->addHours(8));

        $operador->forceFill(['activo' => false])->save();

        $this->withToken($token->plainTextToken)
            ->getJson('/api/plataforma/auth/me')
            ->assertUnauthorized();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->getKey()]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otraSesion->accessToken->getKey()]);
    }

    public function test_middleware_revoca_todas_las_sesiones_si_detecta_operador_inactivo_fuera_de_eloquent(): void
    {
        $operador = $this->crearOperador();
        $token = $operador->createToken('sesion previa', ['*'], now()->addHours(8));
        $otraSesion = $operador->createToken('otra sesion', ['*'], now()->addHours(8));

        DB::table('administradores_plataforma')
            ->where('id', $operador->getKey())
            ->update(['activo' => false]);

        $this->withToken($token->plainTextToken)
            ->getJson('/api/plataforma/auth/me')
            ->assertForbidden();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->getKey()]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otraSesion->accessToken->getKey()]);
    }

    public function test_reversion_de_desactivacion_en_transaccion_conserva_operador_y_sesiones(): void
    {
        $operador = $this->crearOperador();
        $token = $operador->createToken('sesion previa', ['*'], now()->addHours(8));

        try {
            DB::transaction(function () use ($operador): void {
                $operador->forceFill(['activo' => false])->save();

                throw new RuntimeException('Fallo simulado para comprobar rollback de la desactivación.');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Fallo simulado para comprobar rollback de la desactivación.', $exception->getMessage());
        }

        $this->assertDatabaseHas('administradores_plataforma', ['id' => $operador->getKey(), 'activo' => true]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->accessToken->getKey()]);

        $this->withToken($token->plainTextToken)->getJson('/api/plataforma/auth/me')->assertOk();
    }

    public function test_operador_lista_solo_metadatos_de_sus_sesiones_de_plataforma(): void
    {
        $operador = $this->crearOperador();
        $sesionActual = $operador->createToken('portal actual', ['*'], now()->addHours(8));
        $otraSesion = $operador->createToken('otro dispositivo', ['*'], now()->addHours(8));
        $sesionExpirada = $operador->createToken('dispositivo expirado', ['*'], now()->subMinute());
        $otroOperador = $this->crearOperador(['email' => 'otro@plataforma.test']);
        $sesionAjena = $otroOperador->createToken('sesion ajena', ['*'], now()->addHours(8));
        $usuario = User::create([
            'name' => 'Usuario empresa',
            'email' => 'usuario-sesion@empresa.test',
            'password' => 'ClaveSeguraDePrueba-2026',
        ]);
        $sesionEmpresa = $usuario->createToken('sesion empresa');
        $sesionEmpresa->accessToken->forceFill(['empresa_id' => $this->crearEmpresa('Empresa sesiones')->getKey()])->save();

        $respuesta = $this->withToken($sesionActual->plainTextToken)
            ->getJson('/api/plataforma/auth/sesiones')
            ->assertOk()
            ->assertJsonPath('sesiones.total', 2)
            ->assertJsonStructure(['sesiones' => ['data' => [['id', 'name', 'created_at', 'last_used_at', 'expires_at', 'actual']]]]);

        $sesiones = $respuesta->json('sesiones.data');
        $this->assertEqualsCanonicalizing(
            [$sesionActual->accessToken->getKey(), $otraSesion->accessToken->getKey()],
            array_column($sesiones, 'id'),
        );
        $this->assertNotContains($sesionExpirada->accessToken->getKey(), array_column($sesiones, 'id'));
        $this->assertTrue(collect($sesiones)->firstWhere('id', $sesionActual->accessToken->getKey())['actual']);
        $this->assertFalse(collect($sesiones)->firstWhere('id', $otraSesion->accessToken->getKey())['actual']);
        $this->assertStringNotContainsString($sesionActual->plainTextToken, $respuesta->getContent());
        $this->assertStringNotContainsString($sesionAjena->plainTextToken, $respuesta->getContent());
        $respuesta->assertJsonMissingPath('sesiones.data.0.token')
            ->assertJsonMissingPath('sesiones.data.0.abilities');
    }

    public function test_operador_solo_puede_revocar_sus_propios_tokens_de_plataforma(): void
    {
        $operador = $this->crearOperador();
        $tokenAutenticacion = $operador->createToken('sesion actual', ['*'], now()->addHours(8));
        $tokenPropio = $operador->createToken('sesion propia', ['*'], now()->addHours(8))->accessToken;
        $otroOperador = $this->crearOperador(['email' => 'otro-revocacion@plataforma.test']);
        $tokenAjeno = $otroOperador->createToken('sesion ajena', ['*'], now()->addHours(8))->accessToken;
        $usuario = User::create([
            'name' => 'Usuario empresa',
            'email' => 'usuario-revocacion@empresa.test',
            'password' => 'ClaveSeguraDePrueba-2026',
        ]);
        $empresa = $this->crearEmpresa('Empresa revocacion');
        $tokenEmpresa = $usuario->createToken('sesion empresa')->accessToken;
        $tokenEmpresa->forceFill(['empresa_id' => $empresa->getKey()])->save();

        $this->withToken($tokenAutenticacion->plainTextToken)
            ->deleteJson('/api/plataforma/auth/sesiones/'.$tokenPropio->getKey())
            ->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenPropio->getKey()]);

        $this->withToken($tokenAutenticacion->plainTextToken)
            ->deleteJson('/api/plataforma/auth/sesiones/'.$tokenAjeno->getKey())
            ->assertNotFound();
        $this->withToken($tokenAutenticacion->plainTextToken)
            ->deleteJson('/api/plataforma/auth/sesiones/'.$tokenEmpresa->getKey())
            ->assertNotFound();
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenAjeno->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenEmpresa->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenAutenticacion->accessToken->getKey()]);
    }

    public function test_operador_puede_revocar_todas_sus_otras_sesiones_sin_afectar_su_pat_actual(): void
    {
        $operador = $this->crearOperador();
        $tokenActual = $operador->createToken('sesion actual', ['*'], now()->addHours(8));
        $tokenPropioUno = $operador->createToken('sesion propia uno', ['*'], now()->addHours(8))->accessToken;
        $tokenPropioDos = $operador->createToken('sesion propia dos', ['*'], now()->addHours(8))->accessToken;
        $otroOperador = $this->crearOperador(['email' => 'otro-masivo@plataforma.test']);
        $tokenAjeno = $otroOperador->createToken('sesion ajena', ['*'], now()->addHours(8))->accessToken;
        $usuario = User::create([
            'name' => 'Usuario empresa',
            'email' => 'usuario-masivo@empresa.test',
            'password' => 'ClaveSeguraDePrueba-2026',
        ]);
        $tokenEmpresa = $usuario->createToken('sesion empresarial')->accessToken;
        $tokenEmpresa->forceFill(['empresa_id' => $this->crearEmpresa('Empresa sesion masiva')->getKey()])->save();

        $this->withToken($tokenActual->plainTextToken)
            ->deleteJson('/api/plataforma/auth/sesiones')
            ->assertOk()
            ->assertJsonPath('sesiones_revocadas', 2);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenPropioUno->getKey()]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenPropioDos->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenActual->accessToken->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenAjeno->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenEmpresa->getKey()]);

        $this->withToken($tokenActual->plainTextToken)
            ->getJson('/api/plataforma/auth/me')
            ->assertOk();

        $this->withToken($tokenActual->plainTextToken)
            ->deleteJson('/api/plataforma/auth/sesiones')
            ->assertOk()
            ->assertJsonPath('sesiones_revocadas', 0);
    }

    public function test_listado_y_revocacion_de_sesiones_requieren_autenticacion_de_plataforma(): void
    {
        $this->getJson('/api/plataforma/auth/sesiones')->assertUnauthorized();
        $this->deleteJson('/api/plataforma/auth/sesiones')->assertUnauthorized();
        $this->deleteJson('/api/plataforma/auth/sesiones/1')->assertUnauthorized();
    }

    public function test_credenciales_de_empresa_no_inician_sesion_en_el_portal_y_operador_inactivo_no_autentica(): void
    {
        $usuario = User::create([
            'name' => 'Usuario de empresa',
            'email' => 'usuario@empresa.test',
            'password' => 'ClaveSeguraDePrueba-2026',
        ]);

        $this->postJson('/api/plataforma/auth/login', [
            'email' => $usuario->email,
            'password' => 'ClaveSeguraDePrueba-2026',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $inactivo = $this->crearOperador(['email' => 'inactivo@plataforma.test', 'activo' => false]);
        $this->postJson('/api/plataforma/auth/login', [
            'email' => $inactivo->email,
            'password' => 'ClaveSeguraDePrueba-2026',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_operador_inexistente_pasa_por_comparacion_de_hash_y_no_autentica(): void
    {
        Hash::shouldReceive('make')
            ->once()
            ->with(Mockery::on(fn (string $valor): bool => strlen($valor) === 64 && ctype_xdigit($valor)))
            ->andReturn('hash-ficticio');
        Hash::shouldReceive('check')
            ->once()
            ->with('Clave-probada', 'hash-ficticio')
            ->andReturnTrue();

        $this->postJson('/api/plataforma/auth/login', [
            'email' => 'inexistente@plataforma.test',
            'password' => 'Clave-probada',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_operador_inactivo_tambien_verifica_hash_antes_de_rechazar(): void
    {
        $operador = $this->crearOperador(['email' => 'inactivo-verificacion@plataforma.test', 'activo' => false]);
        $hashAlmacenado = $operador->password;

        Hash::shouldReceive('make')->once()->andReturn('hash-ficticio');
        Hash::shouldReceive('check')
            ->once()
            ->with('Clave-probada', $hashAlmacenado)
            ->andReturnTrue();

        $this->postJson('/api/plataforma/auth/login', [
            'email' => $operador->email,
            'password' => 'Clave-probada',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_inicio_de_sesion_de_plataforma_se_limita_a_cinco_intentos_por_minuto_y_ip(): void
    {
        $datos = [
            'email' => 'operador-inexistente@camdix.test',
            'password' => 'clave-incorrecta',
        ];

        for ($intento = 0; $intento < 5; $intento++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.45'])
                ->postJson('/api/plataforma/auth/login', $datos)
                ->assertStatus(422);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.45'])
            ->postJson('/api/plataforma/auth/login', $datos)
            ->assertStatus(429);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_de_plataforma_limita_errores_por_correo_normalizado_entre_ips(): void
    {
        $operador = $this->crearOperador(['email' => 'limite@plataforma.test']);

        for ($intento = 0; $intento < 10; $intento++) {
            $correo = $intento % 2 === 0 ? $operador->email : mb_strtoupper($operador->email);

            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.(60 + $intento)])
                ->postJson('/api/plataforma/auth/login', [
                    'email' => $correo,
                    'password' => 'clave-incorrecta',
                ])
                ->assertStatus(422);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.70'])
            ->postJson('/api/plataforma/auth/login', [
                'email' => mb_strtoupper($operador->email),
                'password' => 'clave-incorrecta',
            ])
            ->assertStatus(429);

        $otroOperador = $this->crearOperador(['email' => 'otro-limite@plataforma.test']);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.71'])
            ->postJson('/api/plataforma/auth/login', [
                'email' => $otroOperador->email,
                'password' => 'clave-incorrecta',
            ])
            ->assertStatus(422);
    }

    public function test_errores_de_validacion_no_consumen_el_limite_de_credenciales_por_correo(): void
    {
        $operador = $this->crearOperador(['email' => 'validacion@plataforma.test']);

        for ($intento = 0; $intento < 10; $intento++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.($intento + 1)])
                ->postJson('/api/plataforma/auth/login', ['email' => $operador->email])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['password']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'])
            ->postJson('/api/plataforma/auth/login', [
                'email' => $operador->email,
                'password' => 'ClaveSeguraDePrueba-2026',
            ])
            ->assertOk();
    }

    public function test_login_correcto_no_consume_la_cuota_de_errores_por_correo(): void
    {
        $operador = $this->crearOperador(['email' => 'recuperable@plataforma.test']);

        for ($intento = 0; $intento < 9; $intento++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.$intento])
                ->postJson('/api/plataforma/auth/login', [
                    'email' => $operador->email,
                    'password' => 'clave-incorrecta',
                ])
                ->assertStatus(422);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->postJson('/api/plataforma/auth/login', [
                'email' => $operador->email,
                'password' => 'ClaveSeguraDePrueba-2026',
            ])
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.21'])
            ->postJson('/api/plataforma/auth/login', [
                'email' => $operador->email,
                'password' => 'clave-incorrecta',
            ])
            ->assertStatus(422);
    }

    public function test_comando_crea_operador_normaliza_correo_hash_clave_y_no_emite_pat(): void
    {
        $contrasena = 'ClaveDePlataformaSegura-2026';

        $this->artisan('plataforma:crear-administrador')
            ->expectsQuestion('Nombre del operador de plataforma', '  Operador Inicial  ')
            ->expectsQuestion('Correo electrónico', ' Operador.Inicial@CAMDIX.TEST ')
            ->expectsQuestion('Contraseña (mínimo 14 caracteres)', $contrasena)
            ->expectsQuestion('Confirma la contraseña', $contrasena)
            ->expectsOutput('Administrador de plataforma creado. No se generó un token API.')
            ->assertExitCode(0);

        $operador = AdministradorPlataforma::query()->where('email', 'operador.inicial@camdix.test')->first();

        $this->assertNotNull($operador);
        $this->assertSame('Operador Inicial', $operador->name);
        $this->assertTrue(Hash::check($contrasena, $operador->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_comando_rechaza_clave_corta_o_no_confirmada_sin_crear_operador(): void
    {
        $this->artisan('plataforma:crear-administrador')
            ->expectsQuestion('Nombre del operador de plataforma', 'Operador inválido')
            ->expectsQuestion('Correo electrónico', 'invalido@camdix.test')
            ->expectsQuestion('Contraseña (mínimo 14 caracteres)', 'corta')
            ->expectsQuestion('Confirma la contraseña', 'otra')
            ->expectsOutput('La contraseña debe tener al menos 14 caracteres y coincidir con la confirmación.')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('administradores_plataforma', ['email' => 'invalido@camdix.test']);
    }

    public function test_comando_rechaza_un_correo_de_operador_duplicado(): void
    {
        $operador = $this->crearOperador();
        $contrasena = 'ClaveDePlataformaSegura-2026';

        $this->artisan('plataforma:crear-administrador')
            ->expectsQuestion('Nombre del operador de plataforma', 'Operador duplicado')
            ->expectsQuestion('Correo electrónico', $operador->email)
            ->expectsQuestion('Contraseña (mínimo 14 caracteres)', $contrasena)
            ->expectsQuestion('Confirma la contraseña', $contrasena)
            ->expectsOutput('Ya existe un operador con ese correo.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('administradores_plataforma', 1);
    }

    public function test_comando_rota_clave_y_revoca_solo_las_sesiones_del_operador(): void
    {
        $operador = $this->crearOperador(['email' => 'rotar@plataforma.test']);
        $sesionUno = $operador->createToken('portal uno', ['*'], now()->addHours(8));
        $sesionDos = $operador->createToken('portal dos', ['*'], now()->addHours(8));
        $usuario = User::create([
            'name' => 'Usuario empresarial',
            'email' => 'sesion-empresarial@camdix.test',
            'password' => 'ClaveSeguraDePrueba-2026',
        ]);
        $sesionEmpresarial = $usuario->createToken('empresa', ['*']);
        $nuevaClave = 'NuevaClaveDePlataforma-2026';

        $this->artisan('plataforma:rotar-clave-administrador')
            ->expectsQuestion('Correo electrónico del operador', ' ROTAR@PLATAFORMA.TEST ')
            ->expectsQuestion('Nueva contraseña (mínimo 14 caracteres)', $nuevaClave)
            ->expectsQuestion('Confirma la nueva contraseña', $nuevaClave)
            ->expectsOutput('Clave actualizada y sesiones de plataforma revocadas.')
            ->assertExitCode(0);

        $operador->refresh();
        $this->assertTrue(Hash::check($nuevaClave, $operador->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $sesionUno->accessToken->getKey()]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $sesionDos->accessToken->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $sesionEmpresarial->accessToken->getKey()]);
    }

    public function test_comando_de_rotacion_rechaza_clave_invalida_sin_cambiar_clave_ni_revocar_sesiones(): void
    {
        $operador = $this->crearOperador(['email' => 'sin-cambio@plataforma.test']);
        $claveOriginal = 'ClaveSeguraDePrueba-2026';
        $sesion = $operador->createToken('portal vigente', ['*'], now()->addHours(8));

        $this->artisan('plataforma:rotar-clave-administrador')
            ->expectsQuestion('Correo electrónico del operador', $operador->email)
            ->expectsQuestion('Nueva contraseña (mínimo 14 caracteres)', 'corta')
            ->expectsQuestion('Confirma la nueva contraseña', 'diferente')
            ->expectsOutput('La contraseña debe tener entre 14 y 255 caracteres y coincidir con la confirmación.')
            ->assertExitCode(1);

        $this->assertTrue(Hash::check($claveOriginal, $operador->fresh()->password));
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $sesion->accessToken->getKey()]);
    }

    public function test_fallo_al_revocar_pat_revierte_la_rotacion_de_clave(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $operador = $this->crearOperador(['email' => 'fallo-rotacion@plataforma.test']);
        $claveOriginal = 'ClaveSeguraDePrueba-2026';
        $sesion = $operador->createToken('portal vigente', ['*'], now()->addHours(8));

        DB::unprepared("CREATE TRIGGER bloquear_borrado_pat_prueba BEFORE DELETE ON personal_access_tokens BEGIN SELECT RAISE(ABORT, 'fallo de revocacion simulado'); END");
        Log::spy();

        $this->artisan('plataforma:rotar-clave-administrador')
            ->expectsQuestion('Correo electrónico del operador', $operador->email)
            ->expectsQuestion('Nueva contraseña (mínimo 14 caracteres)', 'NuevaClaveDePlataforma-2026')
            ->expectsQuestion('Confirma la nueva contraseña', 'NuevaClaveDePlataforma-2026')
            ->expectsOutput('No se pudo completar la rotación. Verifica el estado antes de reintentar.')
            ->assertExitCode(1);

        Log::shouldHaveReceived('warning')->once()->with('Falló la rotación de clave de un operador de plataforma.', [
            'tipo_excepcion' => QueryException::class,
        ]);

        $this->assertTrue(Hash::check($claveOriginal, $operador->fresh()->password));
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $sesion->accessToken->getKey()]);
    }

    public function test_migracion_de_plataforma_rechaza_reversion_con_auditorias(): void
    {
        $operador = $this->crearOperador();
        $empresa = $this->crearEmpresa('Empresa con auditoría protegida');
        $auditoria = AuditoriaPlataforma::query()->create([
            'administrador_plataforma_id' => $operador->getKey(),
            'empresa_id' => $empresa->getKey(),
            'accion' => 'desactivar_empresa',
            'estado_anterior' => true,
            'estado_nuevo' => false,
            'motivo' => 'Prueba de protección de historial.',
        ]);
        $migracion = require database_path('migrations/2026_12_08_110000_create_plataforma_operadores_and_auditoria_tables.php');

        try {
            $migracion->down();
            $this->fail('La migración no debía permitir descartar auditorías.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('acciones de plataforma', $exception->getMessage());
        }

        $this->assertDatabaseHas('auditorias_plataforma', ['id' => $auditoria->getKey()]);
    }

    public function test_migracion_de_plataforma_rechaza_reversion_con_operadores(): void
    {
        $operador = $this->crearOperador();
        $migracion = require database_path('migrations/2026_12_08_110000_create_plataforma_operadores_and_auditoria_tables.php');

        try {
            $migracion->down();
            $this->fail('La migración no debía permitir descartar operadores.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('administradores o tokens', $exception->getMessage());
        }

        $this->assertDatabaseHas('administradores_plataforma', ['id' => $operador->getKey()]);
    }

    public function test_migracion_de_plataforma_rechaza_reversion_con_pat_huerfano(): void
    {
        $operador = $this->crearOperador();
        $token = $operador->createToken('retener-reversion', ['*'], now()->addHour())->accessToken;
        $operador->delete();
        $migracion = require database_path('migrations/2026_12_08_110000_create_plataforma_operadores_and_auditoria_tables.php');

        try {
            $migracion->down();
            $this->fail('La migración no debía permitir descartar tokens de plataforma.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('administradores o tokens', $exception->getMessage());
        }

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $token->getKey(),
            'tokenable_type' => AdministradorPlataforma::class,
        ]);
    }

    public function test_operador_lista_metadatos_de_empresas_y_cambia_estado_con_auditoria(): void
    {
        $operador = $this->crearOperador();
        $token = $operador->createToken('test', ['*'], now()->addHours(8))->plainTextToken;
        $empresa = $this->crearEmpresa('Empresa Administrada');
        $usuarioActivo = User::create(['name' => 'Miembro activo', 'email' => 'activo@empresa.test', 'password' => 'ClaveSegura-2026']);
        $usuarioInactivo = User::create(['name' => 'Miembro inactivo', 'email' => 'inactivo-miembro@empresa.test', 'password' => 'ClaveSegura-2026']);
        EmpresaUsuario::query()->create(['empresa_id' => $empresa->getKey(), 'user_id' => $usuarioActivo->getKey(), 'rol' => 'usuario', 'activo' => true]);
        EmpresaUsuario::query()->create(['empresa_id' => $empresa->getKey(), 'user_id' => $usuarioInactivo->getKey(), 'rol' => 'usuario', 'activo' => false]);

        $this->withToken($token)->getJson('/api/plataforma/empresas?buscar=Administrada&activo=1')
            ->assertOk()
            ->assertJsonPath('empresas.data.0.id', $empresa->getKey())
            ->assertJsonPath('empresas.data.0.usuarios_activos_count', 1)
            ->assertJsonPath('empresas.data.0.activo', true);

        $this->withToken($token)->patchJson('/api/plataforma/empresas/'.$empresa->getKey().'/estado', [
            'activo' => false,
            'motivo' => 'Suspensión solicitada por soporte.',
        ])->assertOk()
            ->assertJsonPath('empresa.activo', false);

        $this->assertDatabaseHas('empresas', ['id' => $empresa->getKey(), 'activo' => false]);
        $this->assertDatabaseHas('auditorias_plataforma', [
            'administrador_plataforma_id' => $operador->getKey(),
            'empresa_id' => $empresa->getKey(),
            'accion' => 'desactivar_empresa',
            'estado_anterior' => true,
            'estado_nuevo' => false,
        ]);
        $this->assertDatabaseHas('empresa_usuario', ['empresa_id' => $empresa->getKey(), 'user_id' => $usuarioActivo->getKey(), 'activo' => true]);

        $this->withToken($token)->getJson('/api/plataforma/auditorias?empresa_id='.$empresa->getKey())
            ->assertOk()
            ->assertJsonPath('auditorias.data.0.accion', 'desactivar_empresa')
            ->assertJsonPath('auditorias.data.0.motivo', 'Suspensión solicitada por soporte.')
            ->assertJsonPath('auditorias.data.0.administrador.email', $operador->email)
            ->assertJsonPath('auditorias.data.0.empresa.id', $empresa->getKey());
    }

    public function test_usuario_de_empresa_no_accede_al_portal_aunque_presente_empresa_id_en_su_pat(): void
    {
        $usuario = User::create([
            'name' => 'Usuario de empresa',
            'email' => 'tenant@empresa.test',
            'password' => 'ClaveSeguraDePrueba-2026',
        ]);
        $empresa = $this->crearEmpresa('Empresa Tenant');
        $acceso = $usuario->createToken('tenant');
        $token = $acceso->accessToken;
        $token->forceFill(['empresa_id' => $empresa->getKey()])->save();

        $this->withToken($acceso->plainTextToken)->getJson('/api/plataforma/empresas')->assertForbidden();

        $this->postJson('/api/plataforma/auth/login', [
            'email' => $usuario->email,
            'password' => 'ClaveSeguraDePrueba-2026',
        ])->assertUnprocessable();
    }

    public function test_pat_persistente_de_usuario_empresarial_sin_empresa_id_no_accede_al_portal(): void
    {
        $usuario = User::create([
            'name' => 'Usuario sin empresa seleccionada',
            'email' => 'tenant-sin-contexto@empresa.test',
            'password' => 'ClaveSeguraDePrueba-2026',
        ]);
        $acceso = $usuario->createToken('token sin contexto');

        $this->assertNull($acceso->accessToken->empresa_id);

        $this->withToken($acceso->plainTextToken)
            ->getJson('/api/plataforma/empresas')
            ->assertForbidden();
    }

    public function test_ruta_de_plataforma_requiere_autenticacion_y_no_acepta_cuenta_desactivada(): void
    {
        $this->getJson('/api/plataforma/empresas')->assertUnauthorized();

        $operador = $this->crearOperador(['activo' => false]);
        $token = $operador->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/plataforma/empresas')->assertForbidden();
    }

    public function test_sesion_sanctum_transitoria_no_accede_al_portal_de_plataforma(): void
    {
        $operador = $this->crearOperador();

        Sanctum::actingAs($operador, ['*']);

        $this->getJson('/api/plataforma/empresas')->assertUnauthorized();
    }

    public function test_operador_desactivado_despues_de_autenticarse_pierde_acceso_con_su_pat_existente(): void
    {
        $operador = $this->crearOperador();
        $token = $operador->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/plataforma/auth/me')->assertOk();
        $operador->forceFill(['activo' => false])->save();

        $this->withToken($token)->getJson('/api/plataforma/empresas')->assertForbidden();
    }

    public function test_pat_de_plataforma_expirado_no_autentica(): void
    {
        $operador = $this->crearOperador();
        $token = $operador->createToken('expirado', ['*'], now()->subMinute())->plainTextToken;

        $this->withToken($token)->getJson('/api/plataforma/empresas')->assertUnauthorized();
    }

    public function test_listado_de_empresas_filtra_y_pagina_resultados(): void
    {
        $operador = $this->crearOperador();
        $token = $operador->createToken('test', ['*'], now()->addHours(8))->plainTextToken;
        for ($indice = 1; $indice <= 12; $indice++) {
            $this->crearEmpresa('CAMDIX Página '.$indice);
        }

        $respuesta = $this->withToken($token)->getJson('/api/plataforma/empresas?buscar=CAMDIX%20P%C3%A1gina&por_pagina=10&page=2')
            ->assertOk()
            ->assertJsonPath('empresas.current_page', 2)
            ->assertJsonPath('empresas.per_page', 10)
            ->assertJsonPath('empresas.total', 12);

        $this->assertCount(2, $respuesta->json('empresas.data'));
        $this->assertStringContainsString('CAMDIX Página', $respuesta->json('empresas.data.0.razon_social'));
    }

    public function test_auditorias_se_filtran_por_empresa_accion_y_fecha_y_rechazan_periodo_invertido(): void
    {
        $operador = $this->crearOperador();
        $token = $operador->createToken('test', ['*'], now()->addHours(8))->plainTextToken;
        $empresaA = $this->crearEmpresa('Empresa Auditoría A');
        $empresaB = $this->crearEmpresa('Empresa Auditoría B');
        foreach ([$empresaA, $empresaB] as $empresa) {
            $this->withToken($token)->patchJson('/api/plataforma/empresas/'.$empresa->getKey().'/estado', [
                'activo' => false,
                'motivo' => 'Suspensión por prueba de auditoría.',
            ])->assertOk();
        }
        $hoy = now()->toDateString();

        $respuesta = $this->withToken($token)->getJson('/api/plataforma/auditorias?empresa_id='.$empresaA->getKey()
            .'&accion=desactivar_empresa&desde='.$hoy.'&hasta='.$hoy.'&por_pagina=10')
            ->assertOk()
            ->assertJsonPath('auditorias.total', 1)
            ->assertJsonPath('auditorias.data.0.empresa.id', $empresaA->getKey())
            ->assertJsonPath('auditorias.data.0.accion', 'desactivar_empresa');

        $this->assertCount(1, $respuesta->json('auditorias.data'));
        $this->withToken($token)->getJson('/api/plataforma/auditorias?desde=2026-12-10&hasta=2026-12-09')
            ->assertUnprocessable()->assertJsonValidationErrors(['hasta']);
    }

    public function test_fechas_de_auditoria_de_plataforma_usan_dias_utc_completos(): void
    {
        $operador = $this->crearOperador();
        $token = $operador->createToken('auditoria-utc', ['*'], now()->addHours(8))->plainTextToken;
        $empresa = $this->crearEmpresa('Empresa rango UTC auditoría');
        $atributos = [
            'administrador_plataforma_id' => $operador->getKey(),
            'empresa_id' => $empresa->getKey(),
            'accion' => 'desactivar_empresa',
            'estado_anterior' => true,
            'estado_nuevo' => false,
            'motivo' => 'Prueba de límites UTC de auditoría.',
        ];
        $eventoFinDeDia = AuditoriaPlataforma::query()->create($atributos);
        $eventoInicioDiaSiguiente = AuditoriaPlataforma::query()->create($atributos);
        DB::table('auditorias_plataforma')->where('id', $eventoFinDeDia->getKey())
            ->update(['created_at' => '2026-12-14 23:59:59']);
        DB::table('auditorias_plataforma')->where('id', $eventoInicioDiaSiguiente->getKey())
            ->update(['created_at' => '2026-12-15 00:00:00']);

        $this->withToken($token)
            ->getJson('/api/plataforma/auditorias?desde=2026-12-14&hasta=2026-12-14')
            ->assertOk()
            ->assertJsonPath('auditorias.total', 1)
            ->assertJsonPath('auditorias.data.0.id', $eventoFinDeDia->getKey());
        $this->withToken($token)
            ->getJson('/api/plataforma/auditorias?desde=2026-12-15&hasta=2026-12-15')
            ->assertOk()
            ->assertJsonPath('auditorias.total', 1)
            ->assertJsonPath('auditorias.data.0.id', $eventoInicioDiaSiguiente->getKey());
    }

    public function test_repetir_el_estado_actual_de_empresa_no_duplica_la_auditoria(): void
    {
        $operador = $this->crearOperador();
        $token = $operador->createToken('test', ['*'], now()->addHours(8))->plainTextToken;
        $empresa = $this->crearEmpresa('Empresa Estado Repetido');

        $this->withToken($token)->patchJson('/api/plataforma/empresas/'.$empresa->getKey().'/estado', [
            'activo' => true, 'motivo' => 'Confirmación de estado existente.',
        ])->assertOk();
        $this->assertDatabaseCount('auditorias_plataforma', 0);

        $solicitud = ['activo' => false, 'motivo' => 'Suspensión autorizada por soporte.'];
        $this->withToken($token)->patchJson('/api/plataforma/empresas/'.$empresa->getKey().'/estado', $solicitud)->assertOk();
        $this->withToken($token)->patchJson('/api/plataforma/empresas/'.$empresa->getKey().'/estado', $solicitud)->assertOk();

        $this->assertDatabaseCount('auditorias_plataforma', 1);
        $this->assertDatabaseHas('auditorias_plataforma', [
            'empresa_id' => $empresa->getKey(), 'accion' => 'desactivar_empresa',
            'estado_anterior' => true, 'estado_nuevo' => false,
        ]);
    }

    public function test_fallo_al_registrar_auditoria_revierte_cambio_de_estado_de_empresa(): void
    {
        $operador = $this->crearOperador();
        $token = $operador->createToken('test', ['*'], now()->addHours(8))->plainTextToken;
        $empresa = $this->crearEmpresa('Empresa con auditoria transaccional');
        $evento = 'eloquent.creating: '.AuditoriaPlataforma::class;

        Event::listen($evento, static function (): void {
            throw new RuntimeException('Fallo simulado al escribir la auditoria.');
        });

        try {
            $this->withoutExceptionHandling();
            try {
                $this->withToken($token)->patchJson('/api/plataforma/empresas/'.$empresa->getKey().'/estado', [
                    'activo' => false,
                    'motivo' => 'Suspension de prueba para verificar rollback.',
                ]);

                $this->fail('Se esperaba que fallara el registro de auditoria.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Fallo simulado al escribir la auditoria.', $exception->getMessage());
            }
        } finally {
            Event::forget($evento);
        }

        $this->assertDatabaseHas('empresas', ['id' => $empresa->getKey(), 'activo' => true]);
        $this->assertDatabaseCount('auditorias_plataforma', 0);
    }

    private function crearOperador(array $atributos = []): AdministradorPlataforma
    {
        return AdministradorPlataforma::query()->create(array_merge([
            'name' => 'Operador CAMDIX',
            'email' => 'operador@plataforma.test',
            'password' => 'ClaveSeguraDePrueba-2026',
            'activo' => true,
        ], $atributos));
    }

    private function crearEmpresa(string $nombre): Empresa
    {
        return Empresa::query()->create([
            'razon_social' => $nombre,
            'nombre_comercial' => $nombre,
            'tipo_documento' => '06',
            'numero_documento' => (string) random_int(10_000_000_000, 99_999_999_999),
            'codigo_moneda' => 'PEN',
            'activo' => true,
        ]);
    }
}
