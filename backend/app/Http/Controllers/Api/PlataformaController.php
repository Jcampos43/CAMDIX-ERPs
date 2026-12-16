<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdministradorPlataforma;
use App\Models\AuditoriaPlataforma;
use App\Models\Empresa;
use App\Services\VerificadorCredencialesService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class PlataformaController extends Controller
{
    public function login(Request $request, VerificadorCredencialesService $verificador): JsonResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $correo = mb_strtolower(trim($datos['email']));
        $claveLimiteCorreo = 'plataforma-login:'.hash('sha256', $correo);

        if (RateLimiter::tooManyAttempts($claveLimiteCorreo, 10)) {
            return response()->json([
                'message' => 'Demasiados intentos de inicio de sesión. Intenta nuevamente en un minuto.',
            ], 429)->header('Retry-After', (string) RateLimiter::availableIn($claveLimiteCorreo));
        }

        $hashFicticio = $verificador->crearHashFicticio();

        ['operador' => $operador, 'token' => $token] = DB::transaction(function () use ($correo, $datos, $claveLimiteCorreo, $verificador, $hashFicticio): array {
            $operador = AdministradorPlataforma::query()
                ->where('email', $correo)
                ->lockForUpdate()
                ->first();
            $credencialesValidas = $verificador->esValida($operador?->password, $datos['password'], $hashFicticio);

            if ($operador === null || ! $operador->activo || ! $credencialesValidas) {
                RateLimiter::hit($claveLimiteCorreo, 60);

                throw ValidationException::withMessages([
                    'email' => ['Las credenciales proporcionadas son incorrectas.'],
                ]);
            }

            $token = $operador->createToken(
                'plataforma:'.($datos['device_name'] ?? 'portal'),
                ['*'],
                now()->addHours(8),
            );

            return ['operador' => $operador, 'token' => $token->plainTextToken];
        });

        return response()->json([
            'message' => 'Inicio de sesión de plataforma correcto.',
            'administrador' => $this->datosOperador($operador),
            'token' => $token,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['message' => 'Sesión de plataforma cerrada.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['administrador' => $this->datosOperador($request->user())]);
    }

    public function sesiones(Request $request): JsonResponse
    {
        $tokenActual = $request->user()->currentAccessToken();
        $paginador = $request->user()->tokens()
            ->whereNull('empresa_id')
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25, ['id', 'name', 'created_at', 'last_used_at', 'expires_at']);

        $paginador->through(fn (PersonalAccessToken $token): array => [
            'id' => (int) $token->getKey(),
            'name' => $token->name,
            'created_at' => $token->created_at,
            'last_used_at' => $token->last_used_at,
            'expires_at' => $token->expires_at,
            'actual' => $tokenActual instanceof PersonalAccessToken && $tokenActual->is($token),
        ]);

        return response()->json(['sesiones' => $paginador]);
    }

    public function revocarSesion(Request $request, int $sesion): JsonResponse
    {
        $token = $request->user()->tokens()
            ->whereNull('empresa_id')
            ->whereKey($sesion)
            ->firstOrFail();

        $token->delete();

        return response()->json(['message' => 'Sesión de plataforma revocada.']);
    }

    public function revocarOtrasSesiones(Request $request): JsonResponse
    {
        $tokenActual = $request->user()->currentAccessToken();
        abort_unless($tokenActual instanceof PersonalAccessToken, 401, 'Se requiere un token API de plataforma.');

        $sesionesRevocadas = $request->user()->tokens()
            ->whereNull('empresa_id')
            ->where('id', '!=', $tokenActual->getKey())
            ->delete();

        return response()->json([
            'message' => $sesionesRevocadas > 0
                ? 'Se revocaron las otras sesiones de plataforma.'
                : 'No había otras sesiones de plataforma para revocar.',
            'sesiones_revocadas' => $sesionesRevocadas,
        ]);
    }

    public function empresas(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'activo' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:10,100'],
        ]);

        $consulta = Empresa::query()
            ->select(['id', 'razon_social', 'nombre_comercial', 'tipo_documento', 'numero_documento', 'activo', 'created_at'])
            ->withCount([
                'empresaUsuarios as usuarios_activos_count' => fn ($query) => $query->where('activo', true),
                'sucursales',
            ])
            ->when(isset($filtros['buscar']), function ($query) use ($filtros): void {
                $busqueda = '%'.$filtros['buscar'].'%';
                $query->where(function ($subconsulta) use ($busqueda): void {
                    $subconsulta->where('razon_social', 'like', $busqueda)
                        ->orWhere('nombre_comercial', 'like', $busqueda)
                        ->orWhere('numero_documento', 'like', $busqueda);
                });
            })
            ->when(array_key_exists('activo', $filtros), fn ($query) => $query->where('activo', (bool) $filtros['activo']))
            ->orderBy('razon_social')
            ->orderBy('id');

        return response()->json([
            'empresas' => $consulta->paginate($filtros['por_pagina'] ?? 25),
        ]);
    }

    public function auditorias(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'empresa_id' => ['sometimes', 'integer', 'exists:empresas,id'],
            'accion' => ['sometimes', 'string', 'max:60'],
            'desde' => ['sometimes', 'date_format:Y-m-d'],
            'hasta' => ['sometimes', 'date_format:Y-m-d'],
            'por_pagina' => ['sometimes', 'integer', 'between:10,100'],
        ]);

        if (isset($filtros['desde'], $filtros['hasta']) && $filtros['hasta'] < $filtros['desde']) {
            throw ValidationException::withMessages([
                'hasta' => ['La fecha final no puede ser anterior a la fecha inicial.'],
            ]);
        }

        // La auditoría es global, no tiene una zona horaria empresarial; sus filtros se expresan en UTC.
        $inicioUtc = isset($filtros['desde']) ? $filtros['desde'].' 00:00:00' : null;
        $finExclusivoUtc = isset($filtros['hasta'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filtros['hasta'], 'UTC')->addDay()->format('Y-m-d H:i:s')
            : null;

        $consulta = AuditoriaPlataforma::query()
            ->with([
                'administrador:id,name,email',
                'empresa:id,razon_social,nombre_comercial',
            ])
            ->when(isset($filtros['empresa_id']), fn ($query) => $query->where('empresa_id', $filtros['empresa_id']))
            ->when(isset($filtros['accion']), fn ($query) => $query->where('accion', $filtros['accion']))
            ->when($inicioUtc !== null, fn ($query) => $query->where('created_at', '>=', $inicioUtc))
            ->when($finExclusivoUtc !== null, fn ($query) => $query->where('created_at', '<', $finExclusivoUtc))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return response()->json([
            'auditorias' => $consulta->paginate($filtros['por_pagina'] ?? 25),
        ]);
    }

    public function actualizarEstado(Request $request, Empresa $empresa): JsonResponse
    {
        $datos = $request->validate([
            'activo' => ['required', 'boolean'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $empresaActualizada = DB::transaction(function () use ($request, $empresa, $datos): Empresa {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $estadoNuevo = (bool) $datos['activo'];
            $estadoAnterior = (bool) $empresaBloqueada->activo;

            if ($estadoAnterior === $estadoNuevo) {
                return $empresaBloqueada;
            }

            $empresaBloqueada->forceFill(['activo' => $estadoNuevo])->save();

            AuditoriaPlataforma::query()->create([
                'administrador_plataforma_id' => $request->user()->getKey(),
                'empresa_id' => $empresaBloqueada->getKey(),
                'accion' => $estadoNuevo ? 'activar_empresa' : 'desactivar_empresa',
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => $estadoNuevo,
                'motivo' => $datos['motivo'],
            ]);

            return $empresaBloqueada->refresh();
        });

        return response()->json([
            'message' => $empresaActualizada->activo ? 'Empresa activada.' : 'Empresa desactivada.',
            'empresa' => [
                'id' => $empresaActualizada->getKey(),
                'razon_social' => $empresaActualizada->razon_social,
                'activo' => (bool) $empresaActualizada->activo,
            ],
        ]);
    }

    /** @return array{id: int, name: string, email: string} */
    private function datosOperador(AdministradorPlataforma $operador): array
    {
        return [
            'id' => (int) $operador->getKey(),
            'name' => $operador->name,
            'email' => $operador->email,
        ];
    }
}
