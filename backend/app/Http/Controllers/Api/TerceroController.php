<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ConsultaRucSunatNoDisponibleException;
use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\Tercero;
use App\Services\ConsultarRucSunatService;
use App\Services\PadronReducidoRucService;
use App\Support\CsvSeguro;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TerceroController extends Controller
{
    public function consultarRuc(Request $request, ConsultarRucSunatService $consulta, PadronReducidoRucService $padron): JsonResponse
    {
        $this->empresaDelContexto($request);
        abort_unless(
            $request->user()?->can('terceros.crear') || $request->user()?->can('terceros.editar'),
            403,
            'No tienes permiso para completar datos de terceros.'
        );

        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'numero_documento' => ['required', 'string', 'regex:/^\\d{11}$/D'],
        ]);

        try {
            $resultado = $consulta->consultar($datos['numero_documento']);
        } catch (ConsultaRucSunatNoDisponibleException) {
            return response()->json([
                'code' => 'consulta_ruc_no_disponible',
                'message' => 'No se pudo consultar SUNAT. Prueba de nuevo más tarde o completa los datos manualmente.',
            ], 503);
        }

        if ($resultado === null) {
            return response()->json([
                'code' => 'ruc_no_encontrado',
                'message' => 'SUNAT no encontró datos para ese RUC.',
            ], 404);
        }

        $domicilio = $padron->buscar($datos['numero_documento']);
        $resultado['direccion'] = $domicilio['encontrado'] ? $domicilio['direccion_fiscal'] : null;
        $resultado['ubigeo_padron'] = $domicilio['encontrado'] ? $domicilio['ubigeo'] : null;
        $resultado['fecha_corte_padron'] = $domicilio['disponible'] ? $domicilio['fecha_corte'] : null;
        $resultado['fuente_direccion'] = $domicilio['encontrado'] ? 'Padrón reducido RUC de SUNAT' : null;

        return response()->json(['consulta' => $resultado]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('terceros.ver');

        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'tipo' => ['sometimes', Rule::in(['cliente', 'proveedor'])],
            'activo' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $consulta = $this->consultaFiltrada($this->empresaDelContexto($request), $filtros)
            ->orderBy('razon_social')
            ->orderBy('id');

        return response()->json([
            'terceros' => $consulta->paginate($filtros['por_pagina'] ?? 20),
        ]);
    }

    public function exportar(Request $request): StreamedResponse
    {
        $this->authorize('terceros.ver');
        $this->authorize('reportes.exportar');
        $request->headers->set('Accept', 'application/json');
        $filtros = $request->validate([
            'empresa_id' => ['prohibited'],
            'buscar' => ['sometimes', 'string', 'max:100'],
            'tipo' => ['sometimes', Rule::in(['cliente', 'proveedor'])],
            'activo' => ['sometimes', 'boolean'],
        ]);
        $consulta = $this->consultaFiltrada($this->empresaDelContexto($request), $filtros);

        return response()->streamDownload(static function () use ($consulta): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'tercero_id', 'tipo_documento', 'numero_documento', 'razon_social', 'nombre_comercial',
                'correo', 'telefono', 'direccion', 'es_cliente', 'es_proveedor', 'activo',
            ]);

            foreach ($consulta->select([
                'id', 'tipo_documento', 'numero_documento', 'razon_social', 'nombre_comercial',
                'correo', 'telefono', 'direccion', 'es_cliente', 'es_proveedor', 'activo',
            ])->lazyById(250) as $tercero) {
                fputcsv($salida, [
                    $tercero->id,
                    CsvSeguro::texto($tercero->tipo_documento ?? ''),
                    CsvSeguro::texto($tercero->numero_documento ?? ''),
                    CsvSeguro::texto($tercero->razon_social),
                    CsvSeguro::texto($tercero->nombre_comercial ?? ''),
                    CsvSeguro::texto($tercero->correo ?? ''),
                    CsvSeguro::texto($tercero->telefono ?? ''),
                    CsvSeguro::texto($tercero->direccion ?? ''),
                    $tercero->es_cliente ? 'si' : 'no',
                    $tercero->es_proveedor ? 'si' : 'no',
                    $tercero->activo ? 'activo' : 'inactivo',
                ]);
            }

            fclose($salida);
        }, 'terceros.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('terceros.crear');
        $empresa = $this->empresaDelContexto($request);
        $datos = $this->validarDatos($request, $empresa);
        $datos['es_cliente'] ??= false;
        $datos['es_proveedor'] ??= false;
        $datos['activo'] ??= true;

        try {
            $tercero = DB::transaction(fn (): Tercero => $empresa->terceros()->create($datos));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'numero_documento' => 'El documento ya está registrado en esta empresa.',
            ]);
        }

        return response()->json([
            'message' => 'Tercero registrado correctamente.',
            'tercero' => $tercero,
        ], 201);
    }

    public function show(Request $request, string $tercero): JsonResponse
    {
        $this->authorize('terceros.ver');
        $registro = $this->terceroDeEmpresa($request, $tercero);

        return response()->json(['tercero' => $registro]);
    }

    public function update(Request $request, string $tercero): JsonResponse
    {
        $this->authorize('terceros.editar');
        $empresa = $this->empresaDelContexto($request);
        $registro = $empresa->terceros()->whereKey($tercero)->firstOrFail();
        $datos = $this->validarDatos($request, $empresa, $registro);

        try {
            $registro = DB::transaction(function () use ($empresa, $tercero, $datos): Tercero {
                $registroBloqueado = $empresa->terceros()
                    ->whereKey($tercero)
                    ->lockForUpdate()
                    ->firstOrFail();
                $registroBloqueado->fill($datos);
                $registroBloqueado->save();

                return $registroBloqueado;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'numero_documento' => 'El documento ya está registrado en esta empresa.',
            ]);
        }

        return response()->json([
            'message' => 'Tercero actualizado correctamente.',
            'tercero' => $registro,
        ]);
    }

    public function destroy(Request $request, string $tercero): JsonResponse
    {
        $this->authorize('terceros.eliminar');
        $empresa = $this->empresaDelContexto($request);

        DB::transaction(function () use ($empresa, $tercero): void {
            $registro = $empresa->terceros()
                ->whereKey($tercero)
                ->lockForUpdate()
                ->firstOrFail();
            $registro->delete();
        });

        return response()->json(['message' => 'Tercero eliminado lógicamente.']);
    }

    private function empresaDelContexto(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'No hay contexto empresarial válido.');

        return $empresa;
    }

    private function terceroDeEmpresa(Request $request, string $id): Tercero
    {
        return $this->empresaDelContexto($request)->terceros()->whereKey($id)->firstOrFail();
    }

    /** @param array<string, mixed> $filtros */
    private function consultaFiltrada(Empresa $empresa, array $filtros): HasMany
    {
        $consulta = $empresa->terceros();

        if (isset($filtros['buscar'])) {
            $termino = $filtros['buscar'];
            $consulta->where(function ($consulta) use ($termino): void {
                $consulta->where('razon_social', 'like', '%'.$termino.'%')
                    ->orWhere('nombre_comercial', 'like', '%'.$termino.'%')
                    ->orWhere('numero_documento', 'like', '%'.$termino.'%');
            });
        }

        if (($filtros['tipo'] ?? null) === 'cliente') {
            $consulta->where('es_cliente', true);
        } elseif (($filtros['tipo'] ?? null) === 'proveedor') {
            $consulta->where('es_proveedor', true);
        }

        if (array_key_exists('activo', $filtros)) {
            $consulta->where('activo', $filtros['activo']);
        }

        return $consulta;
    }

    /** @return array<string, mixed> */
    private function validarDatos(Request $request, Empresa $empresa, ?Tercero $tercero = null): array
    {
        $documentoUnico = Rule::unique('terceros', 'numero_documento')
            ->where('empresa_id', $empresa->getKey())
            ->where('tipo_documento', $request->input('tipo_documento', $tercero?->tipo_documento));

        if ($tercero !== null) {
            $documentoUnico->ignore($tercero->getKey());
        }

        $reglas = [
            'empresa_id' => ['prohibited'],
            'tipo_documento' => ['sometimes', 'nullable', 'string', 'max:2'],
            'numero_documento' => ['sometimes', 'nullable', 'string', 'max:20'],
            'razon_social' => [$tercero === null ? 'required' : 'sometimes', 'required', 'string', 'max:200'],
            'nombre_comercial' => ['sometimes', 'nullable', 'string', 'max:200'],
            'correo' => ['sometimes', 'nullable', 'email', 'max:255'],
            'telefono' => ['sometimes', 'nullable', 'string', 'max:30'],
            'direccion' => ['sometimes', 'nullable', 'string', 'max:255'],
            'es_cliente' => ['sometimes', 'boolean'],
            'es_proveedor' => ['sometimes', 'boolean'],
            'activo' => ['sometimes', 'boolean'],
        ];

        if ($request->filled('numero_documento')) {
            $reglas['numero_documento'][] = $documentoUnico;
        }

        $datos = $request->validate($reglas);
        $tipoDocumento = array_key_exists('tipo_documento', $datos)
            ? $datos['tipo_documento']
            : $tercero?->tipo_documento;
        $numeroDocumento = array_key_exists('numero_documento', $datos)
            ? $datos['numero_documento']
            : $tercero?->numero_documento;

        if (($tipoDocumento === null) !== ($numeroDocumento === null)) {
            throw ValidationException::withMessages([
                'numero_documento' => 'El tipo y el número de documento deben enviarse juntos.',
            ]);
        }

        $esCliente = $datos['es_cliente'] ?? $tercero?->es_cliente ?? false;
        $esProveedor = $datos['es_proveedor'] ?? $tercero?->es_proveedor ?? false;

        if (! $esCliente && ! $esProveedor) {
            throw ValidationException::withMessages([
                'es_cliente' => 'El tercero debe estar registrado como cliente, proveedor o ambos.',
            ]);
        }

        return $datos;
    }
}
