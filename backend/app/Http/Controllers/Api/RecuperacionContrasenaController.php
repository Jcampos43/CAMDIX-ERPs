<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class RecuperacionContrasenaController extends Controller
{
    /**
     * Enviar una solicitud de restablecimiento sin revelar si el correo existe.
     */
    public function solicitar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        Password::broker('users')->sendResetLink([
            'email' => trim($datos['email']),
        ]);

        return response()->json([
            'message' => 'Si existe una cuenta con ese correo, recibirá instrucciones para restablecer la contraseña.',
        ], 202);
    }

    /**
     * Consumir el token de un solo uso y revocar las sesiones API previas atomically.
     */
    public function restablecer(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        $estado = DB::transaction(fn (): string => Password::broker('users')->reset(
            [
                'token' => $datos['token'],
                'email' => trim($datos['email']),
                'password' => $datos['password'],
            ],
            function (User $usuario, string $contrasena): void {
                $usuarioBloqueado = User::query()->lockForUpdate()->findOrFail($usuario->getKey());
                $usuarioBloqueado->forceFill([
                    'password' => $contrasena,
                    'remember_token' => Str::random(60),
                ])->save();
                $usuarioBloqueado->tokens()->delete();
                event(new PasswordReset($usuarioBloqueado));
            }
        ));

        if ($estado !== Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'El enlace no es válido o ya venció. Solicita uno nuevo.',
            ], 422);
        }

        return response()->json([
            'message' => 'La contraseña se restableció. Inicia sesión con la nueva contraseña.',
        ]);
    }
}
