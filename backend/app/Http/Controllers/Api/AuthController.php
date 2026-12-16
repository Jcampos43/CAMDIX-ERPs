<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmpresaActivaService;
use App\Services\VerificadorCredencialesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * Registrar un nuevo usuario.
     */
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);

        $token = $user->createToken(
            $validated['device_name'] ?? 'camdix-api'
        )->plainTextToken;

        return response()->json([
            'message' => 'Usuario registrado correctamente.',
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    /**
     * Iniciar sesión.
     */
    public function login(Request $request, VerificadorCredencialesService $verificador)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $claveLimiteCorreo = 'auth-login:'.hash('sha256', mb_strtolower(trim($validated['email'])));

        if (RateLimiter::tooManyAttempts($claveLimiteCorreo, 10)) {
            return response()->json([
                'message' => 'Demasiados intentos de inicio de sesión. Intenta nuevamente en un minuto.',
            ], 429)->header('Retry-After', (string) RateLimiter::availableIn($claveLimiteCorreo));
        }

        $hashFicticio = $verificador->crearHashFicticio();
        $user = User::where('email', $validated['email'])->first();

        if (! $verificador->esValida($user?->password, $validated['password'], $hashFicticio)) {
            RateLimiter::hit($claveLimiteCorreo, 60);

            throw ValidationException::withMessages([
                'email' => ['Las credenciales proporcionadas son incorrectas.'],
            ]);
        }

        $token = $user->createToken(
            $validated['device_name'] ?? 'camdix-api'
        )->plainTextToken;

        return response()->json([
            'message' => 'Inicio de sesión correcto.',
            'user' => $user,
            'token' => $token,
        ]);
    }

    /**
     * Cerrar sesión y revocar el token actual.
     */
    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();

        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return response()->json([
            'message' => 'Sesión cerrada correctamente.',
        ]);
    }

    /**
     * Obtener los datos del usuario autenticado.
     */
    public function me(Request $request)
    {
        return response()->json([
            'user' => $request->user(),
        ]);
    }

    /**
     * Consultar las sesiones API vigentes del usuario autenticado.
     */
    public function sesiones(Request $request, EmpresaActivaService $empresaActiva): JsonResponse
    {
        $tokenActual = $this->tokenPersistenteActual($request, $empresaActiva);

        if (! $tokenActual) {
            return response()->json([
                'message' => 'Esta operación requiere un token API persistente.',
            ], 409);
        }

        $filtros = $request->validate([
            'por_pagina' => ['sometimes', 'integer', 'between:10,100'],
        ]);

        $sesiones = $request->user()->tokens()
            ->where(function ($consulta): void {
                $consulta->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filtros['por_pagina'] ?? 25, ['id', 'name', 'created_at', 'last_used_at', 'expires_at']);

        $sesiones->through(fn (PersonalAccessToken $token): array => [
            'id' => (int) $token->getKey(),
            'name' => $token->name,
            'created_at' => $token->created_at,
            'last_used_at' => $token->last_used_at,
            'expires_at' => $token->expires_at,
            'actual' => $tokenActual->is($token),
        ]);

        return response()->json(['sesiones' => $sesiones]);
    }

    /**
     * Revocar una sesión perteneciente al usuario autenticado.
     */
    public function revocarSesion(Request $request, int $sesion, EmpresaActivaService $empresaActiva): JsonResponse
    {
        $tokenActual = $this->tokenPersistenteActual($request, $empresaActiva);

        if (! $tokenActual) {
            return response()->json([
                'message' => 'Esta operación requiere un token API persistente.',
            ], 409);
        }

        $token = $request->user()->tokens()->whereKey($sesion)->firstOrFail();

        if ($tokenActual->is($token)) {
            return response()->json([
                'message' => 'La sesión actual se cierra mediante el endpoint de cierre de sesión.',
            ], 409);
        }

        $token->delete();

        return response()->json(['message' => 'Sesión revocada correctamente.']);
    }

    /**
     * Revocar todas las sesiones API del usuario excepto la solicitud actual.
     */
    public function revocarOtrasSesiones(Request $request, EmpresaActivaService $empresaActiva): JsonResponse
    {
        $tokenActual = $this->tokenPersistenteActual($request, $empresaActiva);

        if (! $tokenActual) {
            return response()->json([
                'message' => 'Esta operación requiere un token API persistente.',
            ], 409);
        }

        $sesionesRevocadas = $request->user()->tokens()
            ->where('id', '!=', $tokenActual->getKey())
            ->delete();

        return response()->json([
            'message' => $sesionesRevocadas > 0
                ? 'Se revocaron las otras sesiones.'
                : 'No había otras sesiones para revocar.',
            'sesiones_revocadas' => $sesionesRevocadas,
        ]);
    }

    /**
     * Cambiar la clave de la cuenta y revocar las demas sesiones en una transaccion.
     */
    public function actualizarContrasena(Request $request, EmpresaActivaService $empresaActiva): JsonResponse
    {
        $tokenActual = $this->tokenPersistenteActual($request, $empresaActiva);

        if (! $tokenActual) {
            return response()->json([
                'message' => 'Esta operación requiere un token API persistente.',
            ], 409);
        }

        $datos = $request->validate([
            'contrasena_actual' => ['required', 'string'],
            'contrasena_nueva' => ['required', 'string', 'min:12', 'max:255', 'different:contrasena_actual', 'confirmed'],
        ]);

        $usuarioId = $request->user()->getKey();

        $sesionesRevocadas = DB::transaction(function () use ($datos, $usuarioId, $tokenActual): int {
            $usuario = User::query()->lockForUpdate()->findOrFail($usuarioId);

            if (! Hash::check($datos['contrasena_actual'], $usuario->password)) {
                throw ValidationException::withMessages([
                    'contrasena_actual' => ['La contraseña actual es incorrecta.'],
                ]);
            }

            $usuario->password = $datos['contrasena_nueva'];
            $usuario->save();

            return $usuario->tokens()
                ->where('id', '!=', $tokenActual->getKey())
                ->delete();
        });

        return response()->json([
            'message' => 'La contraseña se actualizó y las otras sesiones fueron revocadas.',
            'sesiones_revocadas' => $sesionesRevocadas,
        ]);
    }

    private function tokenPersistenteActual(Request $request, EmpresaActivaService $empresaActiva): ?PersonalAccessToken
    {
        $usuario = $request->user();

        if (! $usuario instanceof User) {
            return null;
        }

        return $empresaActiva->tokenPersistente($usuario);
    }
}
