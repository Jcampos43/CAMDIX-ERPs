<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\ListaPrecio;
use App\Services\ListaPrecioService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ListaPrecioController extends Controller
{
    public function __construct(private readonly ListaPrecioService $listas) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('productos.ver');
        $empresa = $this->empresaDelContexto($request);
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'moneda' => ['sometimes', Rule::in(['PEN', 'USD'])],
            'activo' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $empresa->listasPrecios()->withCount('detalles')->orderBy('nombre')->orderBy('id');

        if (isset($filtros['buscar'])) {
            $consulta->where(fn ($q) => $q->where('codigo', 'like', '%'.$filtros['buscar'].'%')
                ->orWhere('nombre', 'like', '%'.$filtros['buscar'].'%'));
        }
        foreach (['moneda', 'activo'] as $filtro) {
            if (array_key_exists($filtro, $filtros)) {
                $consulta->where($filtro, $filtros[$filtro]);
            }
        }

        return response()->json(['listas_precios' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('productos.gestionar_precios');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate($this->reglas($empresa, null, $request->input('vigente_desde')));
        $datos['activo'] ??= true;

        try {
            $lista = $this->listas->crear($empresa, $request->user(), $datos);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El código ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Lista de precios creada.', 'lista_precio' => $lista], 201);
    }

    public function show(Request $request, string $lista): JsonResponse
    {
        $this->authorize('productos.ver');

        return response()->json(['lista_precio' => $this->listaDeEmpresa($request, $lista)->load('detalles.producto')]);
    }

    public function update(Request $request, string $lista): JsonResponse
    {
        $this->authorize('productos.gestionar_precios');
        $empresa = $this->empresaDelContexto($request);
        $actual = $empresa->listasPrecios()->whereKey($lista)->firstOrFail();
        $datos = $request->validate($this->reglas(
            $empresa,
            $actual,
            $request->input('vigente_desde', $actual->vigente_desde->format('Y-m-d'))
        ));

        try {
            $resultado = $this->listas->actualizar($empresa, $request->user(), (int) $lista, $datos);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El código ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Lista de precios actualizada.', 'lista_precio' => $resultado]);
    }

    public function destroy(Request $request, string $lista): JsonResponse
    {
        $this->authorize('productos.gestionar_precios');
        $this->listas->eliminar($this->empresaDelContexto($request), $request->user(), (int) $lista);

        return response()->json(['message' => 'Lista de precios archivada.']);
    }

    private function listaDeEmpresa(Request $request, string $id): ListaPrecio
    {
        return $this->empresaDelContexto($request)->listasPrecios()->whereKey($id)->firstOrFail();
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    /** @return array<string, array<int, mixed>> */
    private function reglas(Empresa $empresa, ?ListaPrecio $actual = null, ?string $vigenteDesde = null): array
    {
        $codigo = Rule::unique('listas_precios', 'codigo')->where('empresa_id', $empresa->getKey());
        if ($actual !== null) {
            $codigo->ignore($actual->getKey());
        }

        return [
            'empresa_id' => ['prohibited'],
            'codigo' => [$actual === null ? 'required' : 'sometimes', 'string', 'max:30', $codigo],
            'nombre' => [$actual === null ? 'required' : 'sometimes', 'string', 'max:150'],
            'moneda' => [$actual === null ? 'required' : 'sometimes', Rule::in(['PEN', 'USD'])],
            'vigente_desde' => [$actual === null ? 'required' : 'sometimes', 'date_format:Y-m-d'],
            'vigente_hasta' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.($vigenteDesde ?? 'vigente_desde')],
            'activo' => ['sometimes', 'boolean'],
            'detalles' => [$actual === null ? 'required' : 'sometimes', 'array', 'min:1', 'max:500'],
            'detalles.*.producto_id' => ['required_with:detalles', 'integer', 'min:1', 'distinct', Rule::exists('productos', 'id')
                ->where('empresa_id', $empresa->getKey())->where('activo', true)->whereNull('deleted_at')],
            'detalles.*.precio_unitario' => ['required_with:detalles', 'string', 'regex:/^\d{1,13}(?:\.\d{1,2})?$/'],
            'detalles.*.empresa_id' => ['prohibited'],
        ];
    }
}
