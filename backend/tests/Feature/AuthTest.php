<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'email' => 'usuario@camdix.com',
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
            'email' => 'usuario@camdix.com',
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
            'email' => 'usuario@camdix.com',
            'password' => 'Camdix12345',
        ]);

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Otro usuario',
            'email' => 'usuario@camdix.com',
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
            'email' => 'usuario@camdix.com',
            'password' => 'Camdix12345',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'usuario@camdix.com',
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
            'email' => 'usuario@camdix.com',
            'password' => 'Camdix12345',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'usuario@camdix.com',
            'password' => 'Incorrecta123',
        ]);

        $response->assertStatus(422);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * Consultar los datos del usuario autenticado.
     */
    public function test_user_can_access_me_with_valid_token(): void
    {
        $user = User::create([
            'name' => 'Usuario CAMDIX',
            'email' => 'usuario@camdix.com',
            'password' => 'Camdix12345',
        ]);

        $token = $user->createToken('test-device')->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/api/auth/me');

        $response->assertOk()
            ->assertJsonPath('user.email', 'usuario@camdix.com');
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
            'email' => 'usuario@camdix.com',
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
}
