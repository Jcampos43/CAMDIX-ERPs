<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RecuperacionContrasenaTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_uses_generic_response_and_test_mailer_without_sending_to_unknown_address(): void
    {
        Notification::fake();
        config(['app.frontend_url' => 'http://localhost:5173']);

        $usuario = User::create([
            'name' => 'Usuario recuperable',
            'email' => 'recuperable@camdix.test',
            'password' => 'ClaveAnterior-2026',
        ]);

        $existente = $this->postJson('/api/auth/forgot-password', [
            'email' => $usuario->email,
        ])->assertAccepted();

        $inexistente = $this->postJson('/api/auth/forgot-password', [
            'email' => 'inexistente@camdix.test',
        ])->assertAccepted();

        $this->assertSame($existente->json('message'), $inexistente->json('message'));
        Notification::assertSentTo($usuario, ResetPassword::class);
        Notification::assertCount(1);

        $notificacion = null;
        Notification::assertSentTo($usuario, ResetPassword::class, function (ResetPassword $enviada) use (&$notificacion): bool {
            $notificacion = $enviada;

            return true;
        });

        $correo = $notificacion->toMail($usuario);
        $this->assertStringContainsString('http://localhost:5173/?accion=restablecer-contrasena', $correo->actionUrl);
        $this->assertStringContainsString('email=recuperable%40camdix.test', $correo->actionUrl);
    }

    public function test_valid_token_resets_password_and_revokes_all_existing_api_tokens_once(): void
    {
        Notification::fake();
        $usuario = User::create([
            'name' => 'Usuario de prueba',
            'email' => 'reset@camdix.test',
            'password' => 'ClaveAnterior-2026',
        ]);
        $usuario->createToken('navegador-1');
        $usuario->createToken('navegador-2');

        $this->postJson('/api/auth/forgot-password', ['email' => $usuario->email])->assertAccepted();

        $notificacion = null;
        Notification::assertSentTo($usuario, ResetPassword::class, function (ResetPassword $enviada) use (&$notificacion): bool {
            $notificacion = $enviada;

            return true;
        });

        $this->postJson('/api/auth/reset-password', [
            'token' => $notificacion->token,
            'email' => $usuario->email,
            'password' => 'NuevaClaveSegura-2026',
            'password_confirmation' => 'NuevaClaveSegura-2026',
        ])->assertOk();

        $this->assertTrue(Hash::check('NuevaClaveSegura-2026', $usuario->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_expired_or_invalid_token_does_not_change_password_or_revoke_sessions(): void
    {
        $usuario = User::create([
            'name' => 'Usuario de prueba',
            'email' => 'reset-invalido@camdix.test',
            'password' => 'ClaveAnterior-2026',
        ]);
        $usuario->createToken('navegador');

        $this->postJson('/api/auth/reset-password', [
            'token' => 'token-invalido',
            'email' => $usuario->email,
            'password' => 'NuevaClaveSegura-2026',
            'password_confirmation' => 'NuevaClaveSegura-2026',
        ])->assertUnprocessable()->assertJsonPath('message', 'El enlace no es válido o ya venció. Solicita uno nuevo.');

        $this->assertTrue(Hash::check('ClaveAnterior-2026', $usuario->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_reset_validation_requires_a_strong_confirmed_password(): void
    {
        $this->postJson('/api/auth/reset-password', [
            'token' => 'cualquiera',
            'email' => 'usuario@camdix.test',
            'password' => 'corta',
            'password_confirmation' => 'distinta',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);
    }
}
