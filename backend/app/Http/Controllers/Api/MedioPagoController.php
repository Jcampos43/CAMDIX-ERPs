<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\MedioPago;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MedioPagoController extends Controller
{
    private const TIPOS = ['efectivo', 'transferencia', 'tarjeta', 'cheque', 'billetera_digital', 'otro'];

    public function index(Request $request): JsonResponse
    {
        $this->autorizarConsulta($request);
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'activo' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $consulta = $this->empresaActual($request)->mediosPago()->orderBy('nombre')->orderBy('id');

        if (isset($filtros['buscar'])) {
            $termino = $filtros['buscar'];
            $consulta->where(fn ($query) => $query->where('codigo', 'like', '%'.$termino.'%')
                ->orWhere('nombre', 'like', '%'.$termino.'%')->orWhere('tipo', 'like', '%'.$termino.'%'));
        }

        if (array_key_exists('activo', $filtros)) {
            $consulta->where('activo', $filtros['activo']);
        }

        return response()->json(['medios_pago' => $consulta->paginate($filtros['por_pagina'] ?? 20)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('caja.configurar');
        $empresa = $this->empresaActual($request);
        $datos = $request->validate($this->reglas($empresa));

        try {
            $medio = $empresa->mediosPago()->create($datos + ['activo' => true]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El código ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Medio de pago registrado.', 'medio_pago' => $medio], 201);
    }

    public function show(Request $request, string $medioPago): JsonResponse
    {
        $this->autorizarConsulta($request);

        return response()->json(['medio_pago' => $this->empresaActual($request)->mediosPago()->whereKey($medioPago)->firstOrFail()]);
    }

    public function update(Request $request, string $medioPago): JsonResponse
    {
        $this->authorize('caja.configurar');
        $empresa = $this->empresaActual($request);
        $actual = $empresa->mediosPago()->whereKey($medioPago)->firstOrFail();
        $datos = $request->validate($this->reglas($empresa, $actual));

        try {
            $actual->fill($datos)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'El código ya está registrado en esta empresa.']);
        }

        return response()->json(['message' => 'Medio de pago actualizado.', 'medio_pago' => $actual->refresh()]);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function autorizarConsulta(Request $request): void
    {
        abort_unless($request->user()->can('caja.ver') || $request->user()->can('bancos.ver'), 403);
    }

    /** @return array<string, array<int, mixed>> */
    private function reglas(Empresa $empresa, ?MedioPago $actual = null): array
    {
        $unico = Rule::unique('medios_pago', 'codigo')->where('empresa_id', $empresa->getKey());
        if ($actual !== null) {
            $unico->ignore($actual->getKey());
        }

        return [
            'empresa_id' => ['prohibited'],
            'codigo' => [$actual === null ? 'required' : 'sometimes', 'string', 'max:30', $unico],
            'nombre' => [$actual === null ? 'required' : 'sometimes', 'string', 'max:100'],
            'tipo' => [$actual === null ? 'required' : 'sometimes', 'string', Rule::in(self::TIPOS)],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }
}
