<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Registrar un usuario correctamente.
     */
    public function test_user_can_register(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Usuario CAMDIX',
            'email' => 'usuario@camdix.test',
            'password' => 'Camdix12345',
            'password_confirmation' => 'Camdix12345',
            'device_name' => 'test-device',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'message',
                'user' => [
                    'id',
                    'name',
                    'email',
                ],
                'token',
            ]);

        $this->assertDatabaseHas('users', [
            'email' => 'usuario@camdix.test',
        ]);

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    /**
     * No permitir registrar correos duplicados.
     */
    public function test_user_cannot_register_with_duplicate_email(): void
    {
        User::create([
            'name' => 'Usuario existente',
            'email' => 'usuario@camdix.test',
            'password' => 'Camdix12345',
        ]);

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Otro usuario',
            'email' => 'usuario@camdix.test',
            'password' => 'Camdix12345',
            'password_confirmation' => 'Camdix12345',
        ]);

        $response->assertStatus(422);

        $this->assertDatabaseCount('users', 1);
    }

    /**
     * Iniciar sesión con credenciales correctas.
     */
    public function test_user_can_login(): void
    {
        User::create([
            'name' => 'Usuario CAMDIX',
            'email' => 'usuario@camdix.test',
            'password' => 'Camdix12345',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'usuario@camdix.test',
            'password' => 'Camdix12345',
            'device_name' => 'test-device',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'message',
                'user',
                'token',
            ]);

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    /**
     * Rechazar credenciales incorrectas.
     */
    public function test_user_cannot_login_with_invalid_password(): void
    {
        User::create([
            'name' => 'Usuario CAMDIX',
            'email' => 'usuario@camdix.test',
            'password' => 'Camdix12345',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'usuario@camdix.test',
            'password' => 'Incorrecta123',
        ]);

        $response->assertStatus(422);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_missing_user_login_uses_dummy_hash_and_cannot_authenticate(): void
    {
        Hash::shouldReceive('make')
            ->once()
            ->with(Mockery::on(fn (string $valor): bool => strlen($valor) === 64 && ctype_xdigit($valor)))
            ->andReturn('hash-ficticio');
        Hash::shouldReceive('check')
            ->once()
            ->with('Clave-probada', 'hash-ficticio')
            ->andReturnTrue();

        $this->postJson('/api/auth/login', [
            'email' => 'inexistente@camdix.test',
            'password' => 'Clave-probada',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_is_limited_to_five_attempts_per_minute_per_ip(): void
    {
        $payload = [
            'email' => 'usuario@camdix.test',
            'password' => 'incorrecta',
        ];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
                ->postJson('/api/auth/login', $payload)
                ->assertStatus(422);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
            ->postJson('/api/auth/login', $payload)
            ->assertStatus(429);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_limits_failed_credentials_per_normalized_email_across_ips(): void
    {
        User::create([
            'name' => 'Usuario limitado',
            'email' => 'limite@camdix.test',
            'password' => 'Camdix12345',
        ]);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $email = $attempt % 2 === 0 ? 'limite@camdix.test' : 'LIMITE@CAMDIX.TEST';

            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.(30 + $attempt)])
                ->postJson('/api/auth/login', [
                    'email' => $email,
                    'password' => 'incorrecta',
                ])
                ->assertStatus(422);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.50'])
            ->postJson('/api/auth/login', [
                'email' => 'LIMITE@CAMDIX.TEST',
                'password' => 'Camdix12345',
            ])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_validation_errors_do_not_consume_email_attempt_limit(): void
    {
        User::create([
            'name' => 'Usuario validado',
            'email' => 'validacion@camdix.test',
            'password' => 'Camdix12345',
        ]);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.(10 + $attempt)])
                ->postJson('/api/auth/login', ['email' => 'validacion@camdix.test'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['password']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.30'])
            ->postJson('/api/auth/login', [
                'email' => 'validacion@camdix.test',
                'password' => 'Camdix12345',
            ])
            ->assertOk();
    }

    public function test_successful_login_does_not_consume_email_failure_limit(): void
    {
        User::create([
            'name' => 'Usuario recuperable',
            'email' => 'recuperable@camdix.test',
            'password' => 'Camdix12345',
        ]);

        for ($attempt = 0; $attempt < 9; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.(30 + $attempt)])
                ->postJson('/api/auth/login', [
                    'email' => 'recuperable@camdix.test',
                    'password' => 'incorrecta',
                ])
                ->assertStatus(422);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])
            ->postJson('/api/auth/login', [
                'email' => 'recuperable@camdix.test',
                'password' => 'Camdix12345',
            ])
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.51'])
            ->postJson('/api/auth/login', [
                'email' => 'recuperable@camdix.test',
                'password' => 'incorrecta',
            ])
            ->assertStatus(422);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.52'])
            ->postJson('/api/auth/login', [
                'email' => 'recuperable@camdix.test',
                'password' => 'incorrecta',
            ])
            ->assertStatus(429);
    }

    public function test_registration_is_limited_to_five_attempts_per_minute_per_ip(): void
    {
        $payload = [
            'name' => 'Usuario de prueba',
            'email' => 'registro@camdix.test',
            'password' => 'corta',
            'password_confirmation' => 'corta',
        ];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
                ->postJson('/api/auth/register', $payload)
                ->assertStatus(422);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
            ->postJson('/api/auth/register', $payload)
            ->assertStatus(429);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_and_registration_use_separate_rate_limit_buckets(): void
    {
        $ip = '192.0.2.12';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson('/api/auth/login', [
                    'email' => 'usuario@camdix.test',
                    'password' => 'incorrecta',
                ])
                ->assertStatus(422);
        }

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/auth/register', [
                'name' => 'Usuario de prueba',
                'email' => 'registro@camdix.test',
                'password' => 'corta',
                'password_confirmation' => 'corta',
            ])
            ->assertStatus(422);
    }

    /**
     * Consultar los datos del usuario autenticado.
     */
    public function test_user_can_access_me_with_valid_token(): void
    {
        $user = User::create([
            'name' => 'Usuario CAMDIX',
            'email' => 'usuario@camdix.test',
            'password' => 'Camdix12345',
        ]);

        $token = $user->createToken('test-device')->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/api/auth/me');

        $response->assertOk()
            ->assertJsonPath('user.email', 'usuario@camdix.test');
    }

    /**
     * Rechazar consultas sin autenticación.
     */
    public function test_user_cannot_access_me_without_token(): void
    {
        $response = $this->getJson('/api/auth/me');

        $response->assertUnauthorized();
    }

    /**
     * Cerrar sesión y revocar el token utilizado.
     */
    public function test_user_can_logout_and_revoke_token(): void
    {
        $user = User::create([
            'name' => 'Usuario CAMDIX',
            'email' => 'usuario@camdix.test',
            'password' => 'Camdix12345',
        ]);

        $token = $user->createToken('test-device');

        $response = $this->withToken($token->plainTextToken)
            ->postJson('/api/auth/logout');

        $response->assertOk()
            ->assertJson([
                'message' => 'Sesión cerrada correctamente.',
            ]);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $token->accessToken->id,
        ]);
    }

    public function test_user_can_list_only_its_unexpired_api_sessions_without_secret_fields(): void
    {
        $usuario = User::create([
            'name' => 'Usuario sesiones',
            'email' => 'sesiones@camdix.test',
            'password' => 'Camdix12345',
        ]);
        $otroUsuario = User::create([
            'name' => 'Otro usuario',
            'email' => 'otro-sesiones@camdix.test',
            'password' => 'Camdix12345',
        ]);

        $tokenActual = $usuario->createToken('navegador actual');
        $otraSesion = $usuario->createToken('otro dispositivo');
        $sesionExpirada = $usuario->createToken('sesion expirada', ['*'], now()->subMinute());
        $tokenAjeno = $otroUsuario->createToken('sesion ajena');

        $respuesta = $this->withToken($tokenActual->plainTextToken)
            ->getJson('/api/auth/sesiones');

        $respuesta->assertOk()
            ->assertJsonCount(2, 'sesiones.data')
            ->assertJsonStructure([
                'sesiones' => [
                    'data' => [['id', 'name', 'created_at', 'last_used_at', 'expires_at', 'actual']],
                    'current_page',
                    'per_page',
                    'total',
                ],
            ])
            ->assertJsonMissingPath('sesiones.data.0.token')
            ->assertJsonMissingPath('sesiones.data.0.abilities');

        $sesiones = collect($respuesta->json('sesiones.data'))->keyBy('id');
        $this->assertTrue($sesiones->has($tokenActual->accessToken->getKey()));
        $this->assertTrue($sesiones->get($tokenActual->accessToken->getKey())['actual']);
        $this->assertTrue($sesiones->has($otraSesion->accessToken->getKey()));
        $this->assertFalse($sesiones->has($sesionExpirada->accessToken->getKey()));
        $this->assertFalse($sesiones->has($tokenAjeno->accessToken->getKey()));
    }

    public function test_session_management_requires_a_persistent_api_token(): void
    {
        $usuario = User::create([
            'name' => 'Usuario SPA',
            'email' => 'spa@camdix.test',
            'password' => 'Camdix12345',
        ]);

        Sanctum::actingAs($usuario);

        $this->getJson('/api/auth/sesiones')->assertStatus(409);
        $this->deleteJson('/api/auth/sesiones')->assertStatus(409);
        $this->deleteJson('/api/auth/sesiones/1')->assertStatus(409);
        $this->putJson('/api/auth/password', [
            'contrasena_actual' => 'Camdix12345',
            'contrasena_nueva' => 'OtraClaveSegura2026!',
            'contrasena_nueva_confirmation' => 'OtraClaveSegura2026!',
        ])->assertStatus(409);
    }

    public function test_user_can_revoke_only_another_session_belonging_to_its_account(): void
    {
        $usuario = User::create([
            'name' => 'Usuario actual',
            'email' => 'actual@camdix.test',
            'password' => 'Camdix12345',
        ]);
        $otroUsuario = User::create([
            'name' => 'Usuario ajeno',
            'email' => 'ajeno@camdix.test',
            'password' => 'Camdix12345',
        ]);

        $tokenActual = $usuario->createToken('actual');
        $sesionPropia = $usuario->createToken('revocar');
        $sesionAjena = $otroUsuario->createToken('ajena');

        $this->withToken($tokenActual->plainTextToken)
            ->deleteJson('/api/auth/sesiones/'.$sesionPropia->accessToken->getKey())
            ->assertOk()
            ->assertJsonPath('message', 'Sesión revocada correctamente.');

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $sesionPropia->accessToken->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenActual->accessToken->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $sesionAjena->accessToken->getKey()]);

        $this->withToken($tokenActual->plainTextToken)
            ->deleteJson('/api/auth/sesiones/'.$sesionAjena->accessToken->getKey())
            ->assertNotFound();

        $this->withToken($tokenActual->plainTextToken)
            ->deleteJson('/api/auth/sesiones/'.$tokenActual->accessToken->getKey())
            ->assertStatus(409);

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenActual->accessToken->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $sesionAjena->accessToken->getKey()]);
    }

    public function test_user_can_revoke_all_other_sessions_without_revoking_the_current_or_another_users(): void
    {
        $usuario = User::create([
            'name' => 'Usuario para cierre global',
            'email' => 'cierre-global@camdix.test',
            'password' => 'Camdix12345',
        ]);
        $otroUsuario = User::create([
            'name' => 'Usuario ajeno',
            'email' => 'otro-cierre-global@camdix.test',
            'password' => 'Camdix12345',
        ]);

        $tokenActual = $usuario->createToken('actual');
        $sesionUno = $usuario->createToken('uno');
        $sesionDos = $usuario->createToken('dos');
        $sesionAjena = $otroUsuario->createToken('ajena');

        $this->withToken($tokenActual->plainTextToken)
            ->deleteJson('/api/auth/sesiones')
            ->assertOk()
            ->assertJsonPath('sesiones_revocadas', 2);

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenActual->accessToken->getKey()]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $sesionUno->accessToken->getKey()]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $sesionDos->accessToken->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $sesionAjena->accessToken->getKey()]);
    }

    public function test_password_change_requires_the_correct_current_password_and_keeps_sessions_when_rejected(): void
    {
        $usuario = User::create([
            'name' => 'Usuario clave incorrecta',
            'email' => 'clave-incorrecta@camdix.test',
            'password' => 'ClaveOriginal123',
        ]);
        $tokenActual = $usuario->createToken('actual');
        $otraSesion = $usuario->createToken('otra');

        $this->withToken($tokenActual->plainTextToken)
            ->putJson('/api/auth/password', [
                'contrasena_actual' => 'No es la clave',
                'contrasena_nueva' => 'OtraClaveSegura2026!',
                'contrasena_nueva_confirmation' => 'OtraClaveSegura2026!',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contrasena_actual']);

        $usuario->refresh();
        $this->assertTrue(Hash::check('ClaveOriginal123', $usuario->password));
        $this->assertFalse(Hash::check('OtraClaveSegura2026!', $usuario->password));
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenActual->accessToken->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $otraSesion->accessToken->getKey()]);
    }

    public function test_password_change_attempts_are_limited_per_account_across_client_ips(): void
    {
        $usuario = User::create([
            'name' => 'Usuario con límite de cambio de clave',
            'email' => 'limite-cambio-clave@camdix.test',
            'password' => 'ClaveOriginal123',
        ]);
        $token = $usuario->createToken('cambio-clave-uno');
        $otroTokenDeLaMismaCuenta = $usuario->createToken('cambio-clave-dos');
        $otraCuenta = User::create([
            'name' => 'Otra cuenta no limitada',
            'email' => 'otra-cuenta-limite-clave@camdix.test',
            'password' => 'ClaveOriginal123',
        ]);
        $tokenDeOtraCuenta = $otraCuenta->createToken('otra-cuenta');

        for ($intento = 1; $intento <= 5; $intento++) {
            $this->app['auth']->forgetGuards();
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$intento])
                ->withToken($token->plainTextToken)
                ->putJson('/api/auth/password', [
                    'contrasena_actual' => 'Clave incorrecta '.$intento,
                    'contrasena_nueva' => 'OtraClaveSegura2026!',
                    'contrasena_nueva_confirmation' => 'OtraClaveSegura2026!',
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['contrasena_actual']);
        }

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenDeOtraCuenta->plainTextToken)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $otraCuenta->getKey());

        $this->app['auth']->forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->withToken($tokenDeOtraCuenta->plainTextToken)
            ->putJson('/api/auth/password', [
                'contrasena_actual' => 'Clave incorrecta de otra cuenta',
                'contrasena_nueva' => 'OtraClaveSegura2026!',
                'contrasena_nueva_confirmation' => 'OtraClaveSegura2026!',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contrasena_actual']);

        $this->app['auth']->forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
            ->withToken($otroTokenDeLaMismaCuenta->plainTextToken)
            ->putJson('/api/auth/password', [
                'contrasena_actual' => 'Clave incorrecta final',
                'contrasena_nueva' => 'OtraClaveSegura2026!',
                'contrasena_nueva_confirmation' => 'OtraClaveSegura2026!',
            ])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $usuario->refresh();
        $this->assertTrue(Hash::check('ClaveOriginal123', $usuario->password));
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->accessToken->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $otroTokenDeLaMismaCuenta->accessToken->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenDeOtraCuenta->accessToken->getKey()]);
    }

    public function test_password_change_updates_the_password_and_revokes_only_other_sessions(): void
    {
        $usuario = User::create([
            'name' => 'Usuario cambia clave',
            'email' => 'cambio-clave@camdix.test',
            'password' => 'ClaveOriginal123',
        ]);
        $otroUsuario = User::create([
            'name' => 'Usuario ajeno',
            'email' => 'ajeno-cambio-clave@camdix.test',
            'password' => 'OtraClaveOriginal123',
        ]);
        $tokenActual = $usuario->createToken('actual');
        $otraSesion = $usuario->createToken('otra');
        $sesionAjena = $otroUsuario->createToken('ajena');

        $this->withToken($tokenActual->plainTextToken)
            ->putJson('/api/auth/password', [
                'contrasena_actual' => 'ClaveOriginal123',
                'contrasena_nueva' => 'OtraClaveSegura2026!',
                'contrasena_nueva_confirmation' => 'OtraClaveSegura2026!',
            ])
            ->assertOk()
            ->assertJsonPath('sesiones_revocadas', 1);

        $usuario->refresh();
        $this->assertTrue(Hash::check('OtraClaveSegura2026!', $usuario->password));
        $this->assertFalse(Hash::check('ClaveOriginal123', $usuario->password));
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenActual->accessToken->getKey()]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otraSesion->accessToken->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $sesionAjena->accessToken->getKey()]);

        $this->withToken($tokenActual->plainTextToken)
            ->getJson('/api/auth/me')
            ->assertOk();
    }

    public function test_password_change_rolls_back_when_revoking_other_sessions_fails(): void
    {
        $usuario = User::create([
            'name' => 'Usuario rollback clave',
            'email' => 'rollback-clave@camdix.test',
            'password' => 'ClaveOriginal123',
        ]);
        $tokenActual = $usuario->createToken('actual');
        $otraSesion = $usuario->createToken('otra');

        DB::unprepared("CREATE TRIGGER bloquear_borrado_sesiones BEFORE DELETE ON personal_access_tokens BEGIN SELECT RAISE(ABORT, 'fallo de revocacion simulado'); END");

        try {
            $this->withToken($tokenActual->plainTextToken)
                ->putJson('/api/auth/password', [
                    'contrasena_actual' => 'ClaveOriginal123',
                    'contrasena_nueva' => 'OtraClaveSegura2026!',
                    'contrasena_nueva_confirmation' => 'OtraClaveSegura2026!',
                ])
                ->assertServerError();
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS bloquear_borrado_sesiones');
        }

        $usuario->refresh();
        $this->assertTrue(Hash::check('ClaveOriginal123', $usuario->password));
        $this->assertFalse(Hash::check('OtraClaveSegura2026!', $usuario->password));
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenActual->accessToken->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $otraSesion->accessToken->getKey()]);
    }
}
