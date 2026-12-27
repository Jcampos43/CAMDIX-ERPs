<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Almacen;
use App\Models\Empresa;
use App\Models\Sucursal;
use App\Services\ActivosFijosService;
use App\Support\CsvSeguro;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivoFijoController extends Controller
{
    public function __construct(private readonly ActivosFijosService $activos) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('activos_fijos.ver');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'], 'buscar' => ['sometimes', 'string', 'max:120'],
            'estado' => ['sometimes', 'string', Rule::in(['activo', 'dado_baja'])],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json(['activos_fijos' => $this->activos->listar($this->empresaActual($request), $datos)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('activos_fijos.crear');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'codigo' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
            'nombre' => ['required', 'string', 'max:180'], 'descripcion' => ['sometimes', 'nullable', 'string', 'max:500'],
            'categoria' => ['required', 'string', 'max:100'], 'fecha_adquisicion' => ['required', 'date_format:Y-m-d'],
            'moneda' => ['required', 'string', Rule::in(['PEN', 'USD'])],
            'valor_adquisicion' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'sucursal_id' => ['sometimes', 'nullable', 'integer', 'min:1', Rule::exists('sucursales', 'id')->where(fn ($query) => $query->where('empresa_id', $this->empresaActual($request)->getKey())->where('activo', true))],
            'almacen_id' => ['sometimes', 'nullable', 'integer', 'min:1', Rule::exists('almacenes', 'id')->where(fn ($query) => $query->where('empresa_id', $this->empresaActual($request)->getKey())->where('activo', true))],
            'metodo_depreciacion' => ['required', 'string', Rule::in(['lineal', 'saldo_decreciente', 'sin_depreciacion'])],
            'vida_util_meses' => ['required', 'integer', 'between:0,600'],
            'tasa_periodica_porcentaje' => ['exclude_unless:metodo_depreciacion,saldo_decreciente', 'required', 'numeric', 'gt:0', 'lte:100', 'decimal:0,2'],
            'valor_residual' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'inicio_periodo' => ['required', 'string', Rule::in(['mes_adquisicion', 'mes_siguiente'])],
        ]);

        $activo = $this->activos->crear($this->empresaActual($request), $request->user(), $datos);

        return response()->json(['message' => 'Activo registrado. La depreciación solo está disponible como simulación.', 'activo_fijo' => $this->activos->detalle($this->empresaActual($request), (int) $activo->getKey())], 201);
    }

    public function show(Request $request, string $activo): JsonResponse
    {
        $this->authorize('activos_fijos.ver');
        $request->validate(['empresa_id' => ['prohibited']]);

        return response()->json(['activo_fijo' => $this->activos->detalle($this->empresaActual($request), (int) $activo)]);
    }

    public function ubicaciones(Request $request): JsonResponse
    {
        $this->authorize('activos_fijos.ver');
        $request->validate(['empresa_id' => ['prohibited']]);
        $empresa = $this->empresaActual($request);

        return response()->json([
            'sucursales' => Sucursal::query()->where('empresa_id', $empresa->getKey())->where('activo', true)
                ->orderBy('nombre')->get(['id', 'codigo', 'nombre']),
            'almacenes' => Almacen::query()->where('empresa_id', $empresa->getKey())->where('activo', true)
                ->orderBy('nombre')->get(['id', 'codigo', 'nombre']),
        ]);
    }

    public function simularPortafolioDepreciacion(Request $request): JsonResponse
    {
        $this->authorize('activos_fijos.simular_depreciacion');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'fecha_corte' => ['required', 'date_format:Y-m-d'],
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return response()->json([
            'simulaciones' => $this->activos->simularDepreciacionPortafolio(
                $this->empresaActual($request),
                $datos['fecha_corte'],
                (int) ($datos['por_pagina'] ?? 25),
            ),
            'alcance' => 'Escenario matemático preliminar por activo y moneda. Usa la última versión vigente y no acumula depreciación de versiones anteriores. No genera asientos ni modifica saldos.',
        ]);
    }

    public function exportarPortafolioDepreciacion(Request $request): StreamedResponse
    {
        $this->authorize('activos_fijos.simular_depreciacion');
        $this->authorize('reportes.exportar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'fecha_corte' => ['required', 'date_format:Y-m-d'],
            // This controls the read chunk only; the export always walks every page.
            'por_pagina' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $empresa = $this->empresaActual($request);
        $fechaCorte = $datos['fecha_corte'];
        $porPagina = (int) ($datos['por_pagina'] ?? 100);

        return response()->streamDownload(function () use ($empresa, $fechaCorte, $porPagina): void {
            $salida = fopen('php://output', 'wb');
            if ($salida === false) {
                return;
            }

            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'fecha_corte', 'codigo_activo', 'activo', 'moneda', 'estado_simulacion',
                'politica_version', 'metodo', 'vigente_desde', 'valor_adquisicion_preliminar',
                'base_depreciable_preliminar', 'depreciacion_acumulada_preliminar', 'valor_libros_preliminar', 'oficial',
            ]);

            DB::transaction(function () use ($salida, $empresa, $fechaCorte, $porPagina): void {
                $pagina = 1;
                do {
                    $resultado = $this->activos->simularDepreciacionPortafolio($empresa, $fechaCorte, $porPagina, $pagina);
                    foreach ($resultado->items() as $item) {
                        $simulacion = $item['simulacion'];
                        $politica = $simulacion['politica'] ?? null;
                        fputcsv($salida, [
                            $fechaCorte,
                            CsvSeguro::texto($item['activo']['codigo']),
                            CsvSeguro::texto($item['activo']['nombre']),
                            CsvSeguro::texto($item['activo']['moneda']),
                            $simulacion === null ? 'sin_politica_vigente' : 'simulacion_preliminar',
                            $politica['version'] ?? '',
                            CsvSeguro::texto($politica['metodo'] ?? ''),
                            CsvSeguro::texto($politica['vigente_desde'] ?? ''),
                            $simulacion['valor_adquisicion'] ?? '',
                            $simulacion['base_depreciable_preliminar'] ?? '',
                            $simulacion['depreciacion_acumulada_preliminar'] ?? '',
                            $simulacion['valor_libros_preliminar'] ?? '',
                            'no',
                        ]);
                    }
                    $ultimaPagina = max(1, $resultado->lastPage());
                    $pagina++;
                } while ($pagina <= $ultimaPagina);
            });

            fclose($salida);
        }, 'simulacion_depreciacion_activos_'.$fechaCorte.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function update(Request $request, string $activo): JsonResponse
    {
        $this->authorize('activos_fijos.editar');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'codigo' => ['prohibited'], 'fecha_adquisicion' => ['prohibited'], 'moneda' => ['prohibited'],
            'valor_adquisicion' => ['prohibited'], 'estado' => ['prohibited'], 'sucursal_id' => ['prohibited'], 'almacen_id' => ['prohibited'],
            'nombre' => ['required', 'string', 'max:180'], 'descripcion' => ['sometimes', 'nullable', 'string', 'max:500'],
            'categoria' => ['required', 'string', 'max:100'],
        ]);

        $empresa = $this->empresaActual($request);
        $this->activos->actualizar($empresa, (int) $activo, $datos);

        return response()->json(['activo_fijo' => $this->activos->detalle($empresa, (int) $activo)]);
    }

    public function transferir(Request $request, string $activo): JsonResponse
    {
        $this->authorize('activos_fijos.transferir');
        $empresa = $this->empresaActual($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'sucursal_destino_id' => ['sometimes', 'nullable', 'integer', 'min:1', Rule::exists('sucursales', 'id')->where(fn ($query) => $query->where('empresa_id', $empresa->getKey())->where('activo', true))],
            'almacen_destino_id' => ['sometimes', 'nullable', 'integer', 'min:1', Rule::exists('almacenes', 'id')->where(fn ($query) => $query->where('empresa_id', $empresa->getKey())->where('activo', true))],
            'fecha' => ['required', 'date_format:Y-m-d'], 'motivo' => ['required', 'string', 'min:5', 'max:500'],
            'clave_idempotencia' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $resultado = $this->activos->transferir($empresa, $request->user(), (int) $activo, $datos);

        return response()->json($resultado, $resultado['repetido'] ? 200 : 201);
    }

    public function darBaja(Request $request, string $activo): JsonResponse
    {
        $this->authorize('activos_fijos.dar_baja');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'], 'fecha' => ['required', 'date_format:Y-m-d'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
            'clave_idempotencia' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $resultado = $this->activos->darBaja($this->empresaActual($request), $request->user(), (int) $activo, $datos);

        return response()->json($resultado, $resultado['repetido'] ? 200 : 201);
    }

    public function revertirBaja(Request $request, string $activo): JsonResponse
    {
        $this->authorize('activos_fijos.dar_baja');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'], 'fecha' => ['required', 'date_format:Y-m-d'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
            'clave_idempotencia' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $resultado = $this->activos->revertirBaja($this->empresaActual($request), $request->user(), (int) $activo, $datos);

        return response()->json($resultado, $resultado['repetido'] ? 200 : 201);
    }

    public function crearPoliticaDepreciacion(Request $request, string $activo): JsonResponse
    {
        $this->authorize('activos_fijos.gestionar_depreciacion');
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'metodo_depreciacion' => ['required', 'string', Rule::in(['lineal', 'saldo_decreciente', 'sin_depreciacion'])],
            'vida_util_meses' => ['required', 'integer', 'between:0,600'],
            'tasa_periodica_porcentaje' => ['exclude_unless:metodo_depreciacion,saldo_decreciente', 'required', 'numeric', 'gt:0', 'lte:100', 'decimal:0,2'],
            'valor_residual' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'inicio_periodo' => ['required', 'string', Rule::in(['mes_adquisicion', 'mes_siguiente'])],
            'vigente_desde' => ['required', 'date_format:Y-m-d'],
        ]);
        $politica = $this->activos->crearVersionDepreciacion($this->empresaActual($request), $request->user(), (int) $activo, $datos);

        return response()->json(['politica_depreciacion' => $politica], 201);
    }

    public function simularDepreciacion(Request $request, string $activo): JsonResponse
    {
        $this->authorize('activos_fijos.simular_depreciacion');
        $empresa = $this->empresaActual($request);
        $datos = $request->validate([
            'empresa_id' => ['prohibited'],
            'politica_id' => ['required', 'integer', 'min:1', Rule::exists('politicas_depreciacion_activos', 'id')->where(fn ($query) => $query->where('empresa_id', $empresa->getKey())->where('activo_fijo_id', (int) $activo))],
            'fecha_corte' => ['required', 'date_format:Y-m-d'],
        ]);

        return response()->json(['simulacion' => $this->activos->simularDepreciacion($empresa, (int) $activo, (int) $datos['politica_id'], $datos['fecha_corte'])]);
    }

    private function empresaActual(Request $request): Empresa
    {
        $empresa = $request->attributes->get('empresa_actual');
        abort_unless($empresa instanceof Empresa, 409, 'Selecciona una empresa activa para continuar.');

        return $empresa;
    }
}
