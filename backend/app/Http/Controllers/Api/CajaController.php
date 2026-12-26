<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Caja;
use App\Models\Empresa;
use App\Models\SesionCaja;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CajaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('caja.ver');
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'activo' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $consulta = $this->empresaActual($request)->cajas()->orderBy('nombre')->orderBy('id');

        if (isset($filtros['buscar'])) {
            $termino = $filtros['buscar'];
            $consulta->where(fn ($query) => $query->where('codigo', 'like', '%'.$termino.'%')->orWhere('nombre', 'like', '%'.$termino.'%'));
        }

        if (array_key_exists('activo', $filtros)) {
            $consulta->where('activo', $filtros['activo']);
        }

        return response()->json(['cajas' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('caja.configurar');
        $empresa = $this->empresaActual($request);
        $datos = $request->validate($this->reglas($empresa));

        try {
            $caja = $empresa->cajas()->create($datos + ['activo' => true]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El código ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Caja registrada.', 'caja' => $caja], 201);
    }

    public function show(Request $request, string $caja): JsonResponse
    {
        $this->authorize('caja.ver');

        return response()->json(['caja' => $this->empresaActual($request)->cajas()->whereKey($caja)->firstOrFail()]);
    }

    public function update(Request $request, string $caja): JsonResponse
    {
        $this->authorize('caja.configurar');
        $empresa = $this->empresaActual($request);
        $actual = $empresa->cajas()->whereKey($caja)->firstOrFail();
        $datos = $request->validate($this->reglas($empresa, $actual));

        try {
            $actual = DB::transaction(function () use ($empresa, $caja, $datos): Caja {
                // Session opening locks the company and then the cash register.
                // Keep the same order so deactivation cannot race with opening.
                $empresaBloqueada = Empresa::query()->whereKey($empresa->getKey())->lockForUpdate()->firstOrFail();
                $cajaBloqueada = $empresaBloqueada->cajas()->whereKey($caja)->lockForUpdate()->firstOrFail();

                if (($datos['activo'] ?? true) === false
                    && $cajaBloqueada->activo
                    && $empresaBloqueada->sesionesCaja()
                        ->where('caja_id', $cajaBloqueada->getKey())
                        ->where('estado', SesionCaja::ESTADO_ABIERTA)
                        ->exists()) {
                    abort(409, 'Cierra la sesión de caja antes de desactivar esta caja.');
                }

                $cajaBloqueada->fill($datos)->save();

                return $cajaBloqueada->refresh();
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El código ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Caja actualizada.', 'caja' => $actual->refresh()]);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    /** @return array<string, array<int, mixed>> */
    private function reglas(Empresa $empresa, ?Caja $actual = null): array
    {
        $unico = Rule::unique('cajas', 'codigo')->where('empresa_id', $empresa->getKey());
        if ($actual !== null) {
            $unico->ignore($actual->getKey());
        }

        return [
            'empresa_id' => ['prohibited'],
            'codigo' => [$actual === null ? 'required' : 'sometimes', 'string', 'max:30', $unico],
            'nombre' => [$actual === null ? 'required' : 'sometimes', 'string', 'max:120'],
            'moneda' => [$actual === null ? 'required' : 'sometimes', 'string', Rule::in(['PEN', 'USD'])],
            'activo' => ['sometimes', 'boolean'],
        ];
    }
}
