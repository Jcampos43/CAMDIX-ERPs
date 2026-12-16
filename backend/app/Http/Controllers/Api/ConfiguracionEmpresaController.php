<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\EmpresaConfiguracion;
use App\Models\User;
use App\Services\AutorizacionRolesService;
use App\Services\CalculoTotalesVentaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;

class ConfiguracionEmpresaController extends Controller
{
    /** Consultar los datos generales de la empresa activa. */
    public function empresa(Request $request): JsonResponse
    {
        $this->authorize('empresas.ver');
        $empresa = $this->empresaDelContexto($request);

        return response()->json([
            'empresa' => $empresa->only([
                'id',
                'razon_social',
                'nombre_comercial',
                'tipo_documento',
                'numero_documento',
                'correo',
                'telefono',
                'direccion',
                'codigo_pais',
                'codigo_moneda',
                'zona_horaria',
            ]),
        ]);
    }

    /** Actualizar datos generales sin permitir cambiar el ámbito ni el estado de la empresa. */
    public function actualizarEmpresa(Request $request, AutorizacionRolesService $autorizacionRoles): JsonResponse
    {
        $this->authorize('empresas.editar');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $datos = $request->validate([
            'empresa_id' => ['missing'],
            'activo' => ['missing'],
            'deleted_at' => ['missing'],
            'razon_social' => ['sometimes', 'required', 'string', 'max:200'],
            'nombre_comercial' => ['sometimes', 'nullable', 'string', 'max:200'],
            'tipo_documento' => ['sometimes', 'required', 'string', 'size:2'],
            'numero_documento' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('empresas', 'numero_documento')->ignore($empresa->getKey()),
            ],
            'correo' => ['sometimes', 'nullable', 'email', 'max:255'],
            'telefono' => ['sometimes', 'nullable', 'string', 'max:30'],
            'direccion' => ['sometimes', 'nullable', 'string', 'max:255'],
            'codigo_pais' => ['sometimes', 'required', 'string', 'size:2'],
            'codigo_moneda' => ['sometimes', 'required', 'string', 'size:3'],
            'zona_horaria' => ['sometimes', 'required', 'string', 'timezone', 'max:60'],
        ]);

        if ($datos === []) {
            throw ValidationException::withMessages([
                'empresa' => 'Debe enviar al menos un dato de la empresa para actualizar.',
            ]);
        }

        $empresaActualizada = DB::transaction(function () use (
            $empresa,
            $actor,
            $datos,
            $autorizacionRoles,
        ): Empresa {
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $autorizacionRoles->verificarPermisoActivo($actor, $empresaBloqueada, 'empresas.editar');
            $empresaBloqueada->fill($datos);
            $empresaBloqueada->save();

            return $empresaBloqueada;
        });

        return response()->json([
            'message' => 'Datos de la empresa actualizados correctamente.',
            'empresa' => $empresaActualizada->only([
                'id',
                'razon_social',
                'nombre_comercial',
                'tipo_documento',
                'numero_documento',
                'correo',
                'telefono',
                'direccion',
                'codigo_pais',
                'codigo_moneda',
                'zona_horaria',
            ]),
        ]);
    }

    /** Listar parámetros de la empresa activa. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('configuracion.ver');
        $empresa = $this->empresaDelContexto($request);

        return response()->json([
            'configuraciones' => $empresa->configuraciones()
                ->orderBy('clave')
                ->get(['id', 'clave', 'valor', 'tipo', 'created_at', 'updated_at']),
        ]);
    }

    /** Consultar un parámetro dentro de la empresa activa. */
    public function show(Request $request, string $clave): JsonResponse
    {
        $this->authorize('configuracion.ver');
        $empresa = $this->empresaDelContexto($request);
        $this->validarClave($clave);
        $configuracion = $empresa->configuraciones()->where('clave', $clave)->firstOrFail();

        return response()->json(['configuracion' => $configuracion]);
    }

    public function afectacionesTributarias(Request $request, CalculoTotalesVentaService $calculoTotales): JsonResponse
    {
        $this->authorize('configuracion.ver');
        $empresa = $this->empresaDelContexto($request);

        return response()->json(['afectaciones' => $calculoTotales->catalogo($empresa)]);
    }

    public function actualizarAfectacionesTributarias(
        Request $request,
        CalculoTotalesVentaService $calculoTotales,
        AutorizacionRolesService $autorizacionRoles,
    ): JsonResponse {
        $this->authorize('configuracion.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'afectaciones' => ['required', 'array', 'min:1', 'max:100'],
        ]);
        $afectaciones = $calculoTotales->validarConfiguracion($datos['afectaciones']);
        $valor = json_encode((object) $afectaciones, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        DB::transaction(function () use ($empresa, $actor, $autorizacionRoles, $valor): void {
            $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
            $autorizacionRoles->verificarPermisoActivo($actor, $empresaBloqueada, 'configuracion.gestionar');
            $empresaBloqueada->configuraciones()->updateOrCreate(
                ['clave' => CalculoTotalesVentaService::CLAVE_CONFIGURACION],
                ['valor' => $valor, 'tipo' => 'json'],
            );
        });

        return response()->json(['message' => 'Afectaciones tributarias actualizadas.', 'afectaciones' => $afectaciones]);
    }

    /** Crear o reemplazar un parámetro dentro de la empresa activa. */
    public function store(
        Request $request,
        string $clave,
        AutorizacionRolesService $autorizacionRoles,
    ): JsonResponse {
        $this->authorize('configuracion.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $this->validarClave($clave);

        if ($clave === CalculoTotalesVentaService::CLAVE_CONFIGURACION) {
            throw ValidationException::withMessages(['clave' => 'Use el endpoint de afectaciones tributarias para mantener su validación.']);
        }

        $datos = $request->validate([
            'empresa_id' => ['missing'],
            'valor' => ['required'],
            'tipo' => ['required', 'string', Rule::in(['texto', 'numero', 'booleano', 'json'])],
        ]);
        $valor = $this->normalizarValor($datos['valor'], $datos['tipo']);

        $configuracion = DB::transaction(function () use (
            $empresa,
            $actor,
            $clave,
            $valor,
            $datos,
            $autorizacionRoles,
        ): EmpresaConfiguracion {
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $autorizacionRoles->verificarPermisoActivo($actor, $empresaBloqueada, 'configuracion.gestionar');

            return $empresaBloqueada->configuraciones()->updateOrCreate(
                ['clave' => $clave],
                ['valor' => $valor, 'tipo' => $datos['tipo']],
            );
        });

        return response()->json([
            'message' => 'Configuración guardada correctamente.',
            'configuracion' => $configuracion,
        ]);
    }

    /** Eliminar únicamente un parámetro de la empresa activa. */
    public function destroy(
        Request $request,
        string $clave,
        AutorizacionRolesService $autorizacionRoles,
    ): JsonResponse {
        $this->authorize('configuracion.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $this->validarClave($clave);

        if ($clave === CalculoTotalesVentaService::CLAVE_CONFIGURACION) {
            throw ValidationException::withMessages(['clave' => 'La configuración tributaria se modifica mediante su endpoint especializado.']);
        }

        DB::transaction(function () use ($empresa, $actor, $clave, $autorizacionRoles): void {
            $empresaBloqueada = Empresa::query()
                ->whereKey($empresa->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $autorizacionRoles->verificarPermisoActivo($actor, $empresaBloqueada, 'configuracion.gestionar');
            $configuracion = $empresaBloqueada->configuraciones()
                ->where('clave', $clave)
                ->lockForUpdate()
                ->firstOrFail();
            $configuracion->delete();
        });

        return response()->json(['message' => 'Configuración eliminada correctamente.']);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');

        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function validarClave(string $clave): void
    {
        if (
            preg_match('/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/', $clave) !== 1
            || strlen($clave) > 100
            || preg_match('/(?:password|contrasena|token|secret|secreto|credential|credencial|api_key|clave_api)/i', $clave) === 1
        ) {
            throw ValidationException::withMessages([
                'clave' => 'La clave debe ser un identificador snake_case y no puede representar credenciales.',
            ]);
        }
    }

    private function normalizarValor(mixed $valor, string $tipo): string
    {
        try {
            $normalizado = match ($tipo) {
                'texto' => is_string($valor)
                    ? $valor
                    : throw new JsonException('El valor de tipo texto debe ser una cadena.'),
                'numero' => is_numeric($valor) && ! is_bool($valor)
                    ? (string) $valor
                    : throw new JsonException('El valor debe ser numérico.'),
                'booleano' => $this->normalizarBooleano($valor),
                'json' => $this->normalizarJson($valor),
            };
        } catch (JsonException $exception) {
            throw ValidationException::withMessages(['valor' => $exception->getMessage()]);
        }

        if (strlen($normalizado) > 10000) {
            throw ValidationException::withMessages(['valor' => 'El valor no puede superar 10000 bytes.']);
        }

        return $normalizado;
    }

    private function normalizarBooleano(mixed $valor): string
    {
        if (is_bool($valor)) {
            return $valor ? 'true' : 'false';
        }

        if (in_array($valor, ['true', '1', 1], true)) {
            return 'true';
        }

        if (in_array($valor, ['false', '0', 0], true)) {
            return 'false';
        }

        throw new JsonException('El valor debe ser true o false.');
    }

    private function normalizarJson(mixed $valor): string
    {
        if (is_string($valor)) {
            json_decode($valor, true, 512, JSON_THROW_ON_ERROR);

            return $valor;
        }

        return json_encode($valor, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
