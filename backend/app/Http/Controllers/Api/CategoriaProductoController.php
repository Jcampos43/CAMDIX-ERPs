<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CategoriaProducto;
use App\Models\Empresa;
use App\Services\CatalogoCategoriasInicialesService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoriaProductoController extends Controller
{
    public function index(Request $request, CatalogoCategoriasInicialesService $catalogoInicial): JsonResponse
    {
        $this->authorize('productos.ver');
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'activo' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $empresa = $this->empresaDelContexto($request);
        $catalogoInicial->asegurarParaEmpresa($empresa);

        $consulta = $empresa->categoriasProductos()
            ->with('categoriaPadre')
            ->withCount(['productos' => fn ($consulta) => $consulta->withTrashed()])
            ->orderBy('nombre')
            ->orderBy('id');

        if (isset($filtros['buscar'])) {
            $termino = $filtros['buscar'];
            $consulta->where(function ($consulta) use ($termino): void {
                $consulta->where('codigo', 'like', '%'.$termino.'%')
                    ->orWhere('nombre', 'like', '%'.$termino.'%');
            });
        }

        if (array_key_exists('activo', $filtros)) {
            $consulta->where('activo', $filtros['activo']);
        }

        return response()->json(['categorias' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('productos.crear');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate($this->reglas($empresa));
        $this->validarJerarquia($empresa, $datos['categoria_padre_id'] ?? null);
        $datos['activo'] ??= true;

        try {
            $categoria = DB::transaction(fn (): CategoriaProducto => $empresa->categoriasProductos()->create($datos));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El código ya existe en esta empresa.']);
        }

        return response()->json(['message' => 'Categoría registrada correctamente.', 'categoria' => $categoria], 201);
    }

    public function show(Request $request, string $categoria): JsonResponse
    {
        $this->authorize('productos.ver');
        $registro = $this->categoriaDeEmpresa($request, $categoria)
            ->load('categoriaPadre')
            ->loadCount(['productos' => fn ($consulta) => $consulta->withTrashed()]);

        return response()->json(['categoria' => $registro]);
    }

    public function update(Request $request, string $categoria): JsonResponse
    {
        $this->authorize('productos.editar');
        $empresa = $this->empresaDelContexto($request);
        $actual = $empresa->categoriasProductos()->whereKey($categoria)->firstOrFail();
        $datos = $request->validate($this->reglas($empresa, $actual));
        $this->validarJerarquia($empresa, $datos['categoria_padre_id'] ?? $actual->categoria_padre_id, $actual);

        try {
            $registro = DB::transaction(function () use ($empresa, $categoria, $datos): CategoriaProducto {
                $registro = $empresa->categoriasProductos()->whereKey($categoria)->lockForUpdate()->firstOrFail();
                $registro->fill($datos);
                $registro->save();

                return $registro;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El código ya existe en esta empresa.']);
        }

        return response()->json(['message' => 'Categoría actualizada correctamente.', 'categoria' => $registro]);
    }

    public function destroy(Request $request, string $categoria): JsonResponse
    {
        $this->authorize('productos.eliminar');
        $empresa = $this->empresaDelContexto($request);
        $eliminada = DB::transaction(function () use ($empresa, $categoria): bool {
            $registro = $empresa->categoriasProductos()->whereKey($categoria)->lockForUpdate()->firstOrFail();

            if ($registro->productos()->withTrashed()->exists() || $registro->subcategorias()->exists()) {
                return false;
            }

            return (bool) $registro->delete();
        });

        if (! $eliminada) {
            return response()->json([
                'message' => 'No se puede eliminar una categoría que tenga productos o subcategorías.',
                'code' => 'categoria_en_uso',
            ], 409);
        }

        return response()->json(['message' => 'Categoría eliminada correctamente.']);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function categoriaDeEmpresa(Request $request, string $id): CategoriaProducto
    {
        return $this->empresaDelContexto($request)->categoriasProductos()->whereKey($id)->firstOrFail();
    }

    /** @return array<string, array<int, mixed>> */
    private function reglas(Empresa $empresa, ?CategoriaProducto $actual = null): array
    {
        $codigoUnico = Rule::unique('categorias_productos', 'codigo')->where('empresa_id', $empresa->getKey());

        if ($actual !== null) {
            $codigoUnico->ignore($actual->getKey());
        }

        return [
            'empresa_id' => ['prohibited'],
            'codigo' => [$actual ? 'sometimes' : 'required', 'required', 'string', 'max:30', $codigoUnico],
            'nombre' => [$actual ? 'sometimes' : 'required', 'required', 'string', 'max:150'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'categoria_padre_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('categorias_productos', 'id')
                    ->where('empresa_id', $empresa->getKey())
                    ->where('activo', true),
            ],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    private function validarJerarquia(Empresa $empresa, mixed $padreId, ?CategoriaProducto $actual = null): void
    {
        if ($padreId === null) {
            return;
        }

        $padre = $empresa->categoriasProductos()->whereKey($padreId)->firstOrFail();

        while ($padre !== null) {
            if ($actual !== null && $padre->is($actual)) {
                throw ValidationException::withMessages([
                    'categoria_padre_id' => 'La categoría no puede depender de sí misma ni de una subcategoría propia.',
                ]);
            }

            $padreId = $padre->categoria_padre_id;
            $padre = $padreId === null
                ? null
                : $empresa->categoriasProductos()->whereKey($padreId)->firstOrFail();
        }
    }
}
