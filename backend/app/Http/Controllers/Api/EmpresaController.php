<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\ProvisionarAdministradorInicialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EmpresaController extends Controller
{
    /**
     * Listar las empresas activas a las que pertenece el usuario.
     */
    public function index(Request $request): JsonResponse
    {
        $empresas = $request->user()
            ->empresas()
            ->wherePivot('activo', true)
            ->where('empresas.activo', true)
            ->orderBy('empresas.razon_social')
            ->get();

        return response()->json([
            'empresas' => $empresas,
        ]);
    }

    /**
     * Registrar una empresa y asociarla al usuario autenticado.
     */
    public function store(
        Request $request,
        ProvisionarAdministradorInicialService $provisionarAdministrador
    ): JsonResponse {
        $datosValidados = $request->validate([
            'razon_social' => ['required', 'string', 'max:200'],
            'nombre_comercial' => ['sometimes', 'nullable', 'string', 'max:200'],
            'tipo_documento' => ['sometimes', 'string', 'size:2'],
            'numero_documento' => [
                'required',
                'string',
                'max:20',
                Rule::unique('empresas', 'numero_documento'),
            ],
            'correo' => ['sometimes', 'nullable', 'email', 'max:255'],
            'telefono' => ['sometimes', 'nullable', 'string', 'max:30'],
            'direccion' => ['sometimes', 'nullable', 'string', 'max:255'],
            'codigo_pais' => ['sometimes', 'string', 'size:2'],
            'codigo_moneda' => ['sometimes', 'string', 'size:3'],
            'zona_horaria' => ['sometimes', 'string', 'timezone', 'max:60'],
        ]);

        $empresa = DB::transaction(function () use ($request, $datosValidados, $provisionarAdministrador): Empresa {
            $empresa = Empresa::create([
                ...$datosValidados,
                'activo' => true,
            ]);

            $request->user()->empresas()->attach($empresa->getKey(), [
                'rol' => 'administrador',
                'activo' => true,
            ]);

            $provisionarAdministrador->ejecutar($empresa, $request->user());

            return $empresa;
        });

        return response()->json([
            'message' => 'Empresa registrada correctamente.',
            'empresa' => $empresa,
        ], 201);
    }
}
