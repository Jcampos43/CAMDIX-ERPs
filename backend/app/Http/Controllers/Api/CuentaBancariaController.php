<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CuentaBancaria;
use App\Models\Empresa;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CuentaBancariaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('bancos.ver');
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'activo' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $consulta = $this->empresaActual($request)->cuentasBancarias()->orderBy('nombre')->orderBy('id');

        if (isset($filtros['buscar'])) {
            $termino = $filtros['buscar'];
            $consulta->where(fn ($query) => $query->where('codigo', 'like', '%'.$termino.'%')
                ->orWhere('nombre', 'like', '%'.$termino.'%')->orWhere('entidad_financiera', 'like', '%'.$termino.'%'));
        }

        if (array_key_exists('activo', $filtros)) {
            $consulta->where('activo', $filtros['activo']);
        }

        return response()->json(['cuentas_bancarias' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('bancos.configurar');
        $empresa = $this->empresaActual($request);
        $datos = $request->validate($this->reglas($empresa));

        try {
            $cuenta = $empresa->cuentasBancarias()->create($datos + ['activo' => true]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El código ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Cuenta bancaria registrada.', 'cuenta_bancaria' => $cuenta], 201);
    }

    public function show(Request $request, string $cuentaBancaria): JsonResponse
    {
        $this->authorize('bancos.ver');

        return response()->json(['cuenta_bancaria' => $this->empresaActual($request)->cuentasBancarias()->whereKey($cuentaBancaria)->firstOrFail()]);
    }

    public function update(Request $request, string $cuentaBancaria): JsonResponse
    {
        $this->authorize('bancos.configurar');
        $empresa = $this->empresaActual($request);
        $actual = $empresa->cuentasBancarias()->whereKey($cuentaBancaria)->firstOrFail();
        $datos = $request->validate($this->reglas($empresa, $actual));

        try {
            $actual->fill($datos)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El código ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Cuenta bancaria actualizada.', 'cuenta_bancaria' => $actual->refresh()]);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    /** @return array<string, array<int, mixed>> */
    private function reglas(Empresa $empresa, ?CuentaBancaria $actual = null): array
    {
        $unico = Rule::unique('cuentas_bancarias', 'codigo')->where('empresa_id', $empresa->getKey());
        if ($actual !== null) {
            $unico->ignore($actual->getKey());
        }

        return [
            'empresa_id' => ['prohibited'],
            'codigo' => [$actual === null ? 'required' : 'sometimes', 'string', 'max:30', $unico],
            'nombre' => [$actual === null ? 'required' : 'sometimes', 'string', 'max:120'],
            'entidad_financiera' => [$actual === null ? 'required' : 'sometimes', 'string', 'max:120'],
            'moneda' => [$actual === null ? 'required' : 'sometimes', 'string', Rule::in(['PEN', 'USD'])],
            'ultimos_cuatro' => ['sometimes', 'nullable', 'string', 'regex:/^\d{4}$/'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }
}
