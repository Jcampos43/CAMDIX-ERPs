<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\Sucursal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SucursalController extends Controller
{
    /**
     * Listar sucursales de la empresa activa.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('sucursales.ver');
        $empresa = $this->empresaDelContexto($request);

        return response()->json([
            'sucursales' => $empresa->sucursales()
                ->orderBy('nombre')
                ->orderBy('id')
                ->get(),
        ]);
    }

    /**
     * Crear una sucursal dentro de la empresa activa.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('sucursales.crear');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate($this->reglasValidacion($empresa));
        $datos['es_principal'] = (bool) ($datos['es_principal'] ?? false);
        $datos['activo'] = (bool) ($datos['activo'] ?? true);

        $sucursal = DB::transaction(function () use ($empresa, $datos): Sucursal {
            if ($datos['es_principal']) {
                $this->bloquearEmpresaActiva($empresa);

                $empresa->sucursales()
                    ->where('es_principal', true)
                    ->update(['es_principal' => false]);
            }

            return $empresa->sucursales()->create($datos);
        });

        return response()->json([
            'message' => 'Sucursal registrada correctamente.',
            'sucursal' => $sucursal,
        ], 201);
    }

    /**
     * Consultar una sucursal perteneciente a la empresa activa.
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $this->authorize('sucursales.ver');
        $empresa = $this->empresaDelContexto($request);
        $sucursal = $empresa->sucursales()->whereKey($id)->firstOrFail();

        return response()->json([
            'sucursal' => $sucursal,
        ]);
    }

    /**
     * Actualizar una sucursal de la empresa activa.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $this->authorize('sucursales.editar');
        $empresa = $this->empresaDelContexto($request);
        $sucursalActual = $empresa->sucursales()->whereKey($id)->firstOrFail();
        $datos = $request->validate($this->reglasValidacion($empresa, $sucursalActual));

        $sucursal = DB::transaction(function () use ($empresa, $id, $datos): Sucursal {
            if ((bool) ($datos['es_principal'] ?? false)) {
                $this->bloquearEmpresaActiva($empresa);

                $empresa->sucursales()
                    ->where('es_principal', true)
                    ->where('sucursales.id', '<>', $id)
                    ->update(['es_principal' => false]);
            }

            $sucursal = $empresa->sucursales()
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $sucursal->fill($datos);
            $sucursal->save();

            return $sucursal;
        });

        return response()->json([
            'message' => 'Sucursal actualizada correctamente.',
            'sucursal' => $sucursal,
        ]);
    }

    /**
     * Eliminar logicamente una sucursal de la empresa activa.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->authorize('sucursales.eliminar');
        $empresa = $this->empresaDelContexto($request);
        $sucursal = $empresa->sucursales()->whereKey($id)->firstOrFail();
        $sucursal->delete();

        return response()->json([
            'message' => 'Sucursal eliminada correctamente.',
        ]);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');

        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial valido.');

        return $empresa;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function reglasValidacion(Empresa $empresa, ?Sucursal $sucursal = null): array
    {
        $codigoUnico = Rule::unique('sucursales', 'codigo')
            ->where('empresa_id', $empresa->getKey());

        if ($sucursal) {
            $codigoUnico->ignore($sucursal->getKey());
        }

        $codigo = $sucursal
            ? ['sometimes', 'required', 'string', 'max:20', $codigoUnico]
            : ['required', 'string', 'max:20', $codigoUnico];
        $nombre = $sucursal
            ? ['sometimes', 'required', 'string', 'max:150']
            : ['required', 'string', 'max:150'];

        return [
            'empresa_id' => ['prohibited'],
            'codigo' => $codigo,
            'nombre' => $nombre,
            'direccion' => ['sometimes', 'nullable', 'string', 'max:255'],
            'telefono' => ['sometimes', 'nullable', 'string', 'max:30'],
            'correo' => ['sometimes', 'nullable', 'email', 'max:255'],
            'es_principal' => ['sometimes', 'boolean'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    private function bloquearEmpresaActiva(Empresa $empresa): void
    {
        $empresa->newQuery()
            ->whereKey($empresa->getKey())
            ->where('activo', true)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
