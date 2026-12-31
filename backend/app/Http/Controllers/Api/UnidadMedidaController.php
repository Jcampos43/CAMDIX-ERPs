<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\UnidadMedida;
use App\Services\CatalogoUnidadesSunatService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UnidadMedidaController extends Controller
{
    public function index(Request $request, CatalogoUnidadesSunatService $catalogoSunat): JsonResponse
    {
        $this->authorize('productos.ver');
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'activo' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $empresa = $this->empresaDelContexto($request);
        $catalogoSunat->asegurarParaEmpresa($empresa);

        $consulta = $empresa->unidadesMedida()
            ->withCount(['productos' => fn ($consulta) => $consulta->withTrashed()])
            ->orderBy('descripcion')
            ->orderBy('id');

        if (isset($filtros['buscar'])) {
            $termino = $filtros['buscar'];
            $consulta->where(function ($consulta) use ($termino): void {
                $consulta->where('codigo', 'like', '%'.$termino.'%')
                    ->orWhere('codigo_sunat', 'like', '%'.$termino.'%')
                    ->orWhere('descripcion', 'like', '%'.$termino.'%')
                    ->orWhere('simbolo', 'like', '%'.$termino.'%');
            });
        }

        if (array_key_exists('activo', $filtros)) {
            $consulta->where('activo', $filtros['activo']);
        }

        return response()->json(['unidades_medida' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('productos.crear');
        $empresa = $this->empresaDelContexto($request);
        $this->normalizarCodigoSunat($request);
        $datos = $request->validate($this->reglas($empresa));
        $datos['activo'] ??= true;

        try {
            $unidad = DB::transaction(fn (): UnidadMedida => $empresa->unidadesMedida()->create($datos));
        } catch (UniqueConstraintViolationException) {
            $campo = $request->filled('codigo_sunat') ? 'codigo_sunat' : 'codigo';
            throw ValidationException::withMessages([$campo => 'El código ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Unidad de medida registrada correctamente.', 'unidad_medida' => $unidad], 201);
    }

    public function show(Request $request, string $unidad): JsonResponse
    {
        $this->authorize('productos.ver');
        $registro = $this->unidadDeEmpresa($request, $unidad)
            ->loadCount(['productos' => fn ($consulta) => $consulta->withTrashed()]);

        return response()->json(['unidad_medida' => $registro]);
    }

    public function update(Request $request, string $unidad): JsonResponse
    {
        $this->authorize('productos.editar');
        $empresa = $this->empresaDelContexto($request);
        $actual = $empresa->unidadesMedida()->whereKey($unidad)->firstOrFail();
        $this->normalizarCodigoSunat($request);
        $datos = $request->validate($this->reglas($empresa, $actual));

        try {
            $registro = DB::transaction(function () use ($empresa, $unidad, $datos): UnidadMedida {
                $registro = $empresa->unidadesMedida()->whereKey($unidad)->lockForUpdate()->firstOrFail();
                $registro->fill($datos);
                $registro->save();

                return $registro;
            });
        } catch (UniqueConstraintViolationException) {
            $campo = $request->filled('codigo_sunat') ? 'codigo_sunat' : 'codigo';
            throw ValidationException::withMessages([$campo => 'El código ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Unidad de medida actualizada correctamente.', 'unidad_medida' => $registro]);
    }

    public function destroy(Request $request, string $unidad): JsonResponse
    {
        $this->authorize('productos.eliminar');
        $empresa = $this->empresaDelContexto($request);
        $eliminada = DB::transaction(function () use ($empresa, $unidad): bool {
            $registro = $empresa->unidadesMedida()->whereKey($unidad)->lockForUpdate()->firstOrFail();

            if ($registro->productos()->withTrashed()->exists()) {
                return false;
            }

            return (bool) $registro->delete();
        });

        if (! $eliminada) {
            return response()->json([
                'message' => 'No se puede eliminar una unidad que esté asociada a productos.',
                'code' => 'unidad_medida_en_uso',
            ], 409);
        }

        return response()->json(['message' => 'Unidad de medida eliminada correctamente.']);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function unidadDeEmpresa(Request $request, string $id): UnidadMedida
    {
        return $this->empresaDelContexto($request)->unidadesMedida()->whereKey($id)->firstOrFail();
    }

    private function normalizarCodigoSunat(Request $request): void
    {
        $codigo = $request->input('codigo_sunat');

        if (is_string($codigo)) {
            $request->merge(['codigo_sunat' => strtoupper($codigo)]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    private function reglas(Empresa $empresa, ?UnidadMedida $actual = null): array
    {
        $codigoUnico = Rule::unique('unidades_medida', 'codigo')->where('empresa_id', $empresa->getKey());
        $codigoSunatUnico = Rule::unique('unidades_medida', 'codigo_sunat')->where('empresa_id', $empresa->getKey());

        if ($actual !== null) {
            $codigoUnico->ignore($actual->getKey());
            $codigoSunatUnico->ignore($actual->getKey());
        }

        return [
            'empresa_id' => ['prohibited'],
            'codigo' => [$actual ? 'sometimes' : 'required', 'required', 'string', 'max:30', $codigoUnico],
            'codigo_sunat' => ['sometimes', 'nullable', 'string', 'regex:/\A[A-Z0-9]{1,3}\z/', $codigoSunatUnico],
            'descripcion' => [$actual ? 'sometimes' : 'required', 'required', 'string', 'max:120'],
            'simbolo' => [$actual ? 'sometimes' : 'required', 'required', 'string', 'max:20'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }
}
