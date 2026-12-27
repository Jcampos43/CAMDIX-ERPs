<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Almacen;
use App\Models\Empresa;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AlmacenController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('inventario.almacenes.ver');
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'activo' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $this->empresaDelContexto($request)->almacenes()
            ->with('sucursal:id,empresa_id,codigo,nombre')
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

        return response()->json(['almacenes' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('inventario.almacenes.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $datos = $request->validate($this->reglas($empresa));
        $datos['activo'] ??= true;

        try {
            $almacen = DB::transaction(fn (): Almacen => $empresa->almacenes()->create($datos));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El código ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Almacén registrado correctamente.', 'almacen' => $almacen], 201);
    }

    public function show(Request $request, string $almacen): JsonResponse
    {
        $this->authorize('inventario.almacenes.ver');

        return response()->json(['almacen' => $this->almacenDeEmpresa($request, $almacen)->load('sucursal')]);
    }

    public function update(Request $request, string $almacen): JsonResponse
    {
        $this->authorize('inventario.almacenes.gestionar');
        $empresa = $this->empresaDelContexto($request);
        $actual = $empresa->almacenes()->whereKey($almacen)->firstOrFail();
        $datos = $request->validate($this->reglas($empresa, $actual));

        try {
            $registro = DB::transaction(function () use ($empresa, $almacen, $datos): Almacen {
                $empresaBloqueada = $this->bloquearEmpresa($empresa);
                $registro = $empresaBloqueada->almacenes()->whereKey($almacen)->lockForUpdate()->firstOrFail();

                if ($registro->activo && array_key_exists('activo', $datos) && ! $datos['activo']) {
                    $this->validarAlmacenSinStockNiAjustesPendientes($empresaBloqueada, $registro);
                }

                $registro->fill($datos);
                $registro->save();

                return $registro;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El código ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Almacén actualizado correctamente.', 'almacen' => $registro]);
    }

    public function destroy(Request $request, string $almacen): JsonResponse
    {
        $this->authorize('inventario.almacenes.gestionar');
        $empresa = $this->empresaDelContexto($request);

        DB::transaction(function () use ($empresa, $almacen): void {
            $empresaBloqueada = $this->bloquearEmpresa($empresa);
            $registro = $empresaBloqueada->almacenes()->whereKey($almacen)->lockForUpdate()->firstOrFail();
            $this->validarAlmacenSinStockNiAjustesPendientes($empresaBloqueada, $registro);
            $registro->delete();
        });

        return response()->json(['message' => 'Almacén eliminado lógicamente.']);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function almacenDeEmpresa(Request $request, string $id): Almacen
    {
        return $this->empresaDelContexto($request)->almacenes()->whereKey($id)->firstOrFail();
    }

    private function bloquearEmpresa(Empresa $empresa): Empresa
    {
        $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
        abort_unless($empresaBloqueada->activo, 409, 'La empresa activa no admite cambios de inventario.');

        return $empresaBloqueada;
    }

    private function validarAlmacenSinStockNiAjustesPendientes(Empresa $empresa, Almacen $almacen): void
    {
        $tieneSaldo = $empresa->existenciasAlmacen()
            ->where('almacen_id', $almacen->getKey())
            ->where('cantidad', '>', 0)
            ->exists();
        $tieneAjustesPendientes = $empresa->ajustesInventario()
            ->where('almacen_id', $almacen->getKey())
            ->where('estado', 'pendiente')
            ->exists();
        $tieneTrasladosPendientes = Schema::hasTable('traslados_inventario')
            && $empresa->trasladosInventario()
                ->whereIn('estado', ['en_transito', 'recibido_parcial'])
                ->where(function ($consulta) use ($almacen): void {
                    $consulta->where('almacen_origen_id', $almacen->getKey())
                        ->orWhere('almacen_destino_id', $almacen->getKey());
                })
                ->exists();

        if ($tieneSaldo || $tieneAjustesPendientes || $tieneTrasladosPendientes) {
            abort(409, 'No se puede desactivar ni retirar un almacén con existencias, conteos o traslados pendientes.');
        }
    }

    /** @return array<string, array<int, mixed>> */
    private function reglas(Empresa $empresa, ?Almacen $actual = null): array
    {
        $codigoUnico = Rule::unique('almacenes', 'codigo')->where('empresa_id', $empresa->getKey());

        if ($actual !== null) {
            $codigoUnico->ignore($actual->getKey());
        }

        return [
            'empresa_id' => ['prohibited'],
            'sucursal_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('sucursales', 'id')
                    ->where('empresa_id', $empresa->getKey())
                    ->where('activo', true)
                    ->whereNull('deleted_at'),
            ],
            'codigo' => [$actual ? 'sometimes' : 'required', 'required', 'string', 'max:30', $codigoUnico],
            'nombre' => [$actual ? 'sometimes' : 'required', 'required', 'string', 'max:150'],
            'direccion' => ['sometimes', 'nullable', 'string', 'max:255'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }
}
